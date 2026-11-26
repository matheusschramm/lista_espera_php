-- =========================================================
-- Lista de Espera - Schema PostgreSQL (versão consolidada)
-- =========================================================
-- Arquivo único: cria toda a estrutura já com os ajustes
-- decididos (status "Em contato" e "Agendamento cancelado",
-- dia_hora opcional em agendamentos, trigger de sincronização
-- de status a partir do agendamento).
-- Rode este script inteiro em um banco novo.
-- =========================================================

BEGIN;

-- =========================================================
-- 1. TABELAS DE APOIO (lookup)
-- =========================================================

CREATE TABLE status (
    id              INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    descricao       VARCHAR(50) NOT NULL UNIQUE,
    exclui_registro BOOLEAN NOT NULL DEFAULT FALSE,
    ordem           INTEGER NOT NULL DEFAULT 0
);

COMMENT ON COLUMN status.exclui_registro IS
    'Se true, mudar uma pessoa para este status dispara confirmação de exclusão no app';

CREATE TABLE bairros (
    id   INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE periodos (
    id        INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    descricao VARCHAR(20) NOT NULL UNIQUE
);

CREATE TABLE atividades (
    id        INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    descricao VARCHAR(100) NOT NULL UNIQUE
);

-- =========================================================
-- 2. PESSOAS e dados relacionados
-- =========================================================

CREATE TABLE pessoas (
    id              INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nome            VARCHAR(150) NOT NULL,
    data_nascimento DATE NOT NULL,
    bairro_id       INTEGER NOT NULL REFERENCES bairros(id),
    periodo_id      INTEGER REFERENCES periodos(id),
    status_id       INTEGER NOT NULL DEFAULT 1 REFERENCES status(id),
    -- status_id default = 1 assume que "Aguardando" é inserido primeiro no seed abaixo
    cad_unico       BOOLEAN NOT NULL DEFAULT FALSE,
    criado_em       TIMESTAMP NOT NULL DEFAULT now(),
    atualizado_em   TIMESTAMP NOT NULL DEFAULT now()
);

CREATE TABLE contatos (
    id           INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    pessoa_id    INTEGER NOT NULL REFERENCES pessoas(id) ON DELETE CASCADE,
    numero       VARCHAR(20) NOT NULL,
    whatsapp     BOOLEAN NOT NULL DEFAULT FALSE,
    nome_contato VARCHAR(150),  -- preenchido só quando quem atende não é a própria pessoa
    parentesco   VARCHAR(50)    -- ex: filho(a), vizinho(a), cuidador(a)
);

CREATE TABLE pessoa_atividade (
    pessoa_id    INTEGER NOT NULL REFERENCES pessoas(id) ON DELETE CASCADE,
    atividade_id INTEGER NOT NULL REFERENCES atividades(id),
    PRIMARY KEY (pessoa_id, atividade_id)
);

CREATE TABLE historico_status (
    id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    pessoa_id  INTEGER NOT NULL REFERENCES pessoas(id) ON DELETE CASCADE,
    status_id  INTEGER NOT NULL REFERENCES status(id),
    data_hora  TIMESTAMP NOT NULL DEFAULT now(),
    observacao TEXT
);

CREATE TABLE agendamentos (
    id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    pessoa_id  INTEGER NOT NULL REFERENCES pessoas(id) ON DELETE CASCADE,
    dia_hora   TIMESTAMP,  -- opcional: nulo enquanto só houve contato, sem dia/hora definidos ainda
    resultado  VARCHAR(20) NOT NULL DEFAULT 'em_contato'
               CHECK (resultado IN ('em_contato', 'agendado', 'compareceu', 'faltou', 'cancelado')),
    observacao TEXT,
    criado_em  TIMESTAMP NOT NULL DEFAULT now()
);

-- =========================================================
-- 3. ÍNDICES
-- =========================================================

CREATE INDEX idx_pessoas_status   ON pessoas(status_id); 
CREATE INDEX idx_pessoas_bairro   ON pessoas(bairro_id);
CREATE INDEX idx_contatos_pessoa  ON contatos(pessoa_id);
CREATE INDEX idx_historico_pessoa ON historico_status(pessoa_id);
CREATE INDEX idx_agendamentos_pessoa   ON agendamentos(pessoa_id);
CREATE INDEX idx_agendamentos_dia_hora ON agendamentos(dia_hora);

-- Garante no máximo um agendamento "em aberto" por pessoa de cada vez.
-- Um cancelamento (resultado = 'cancelado') libera a pessoa para um novo registro.
CREATE UNIQUE INDEX idx_agendamento_ativo_unico
    ON agendamentos (pessoa_id)
    WHERE resultado IN ('em_contato', 'agendado');

-- =========================================================
-- 4. SEED DATA (dados fixos de referência)
-- =========================================================

-- A ordem importa: "Aguardando" precisa ser o primeiro (id = 1),
-- pois é o DEFAULT de pessoas.status_id.
INSERT INTO status (descricao, exclui_registro, ordem) VALUES
    ('Aguardando',              FALSE, 1),
    ('Em contato',              FALSE, 2),
    ('Agendado',                FALSE, 3),
    ('Não atendeu/respondeu',   FALSE, 4),
    ('Pessoa não compareceu',   FALSE, 5),
    ('Agendamento cancelado',   FALSE, 6),
    ('Não tem mais interesse',  TRUE,  7),
    ('Cadastrado',              TRUE,  8);

INSERT INTO periodos (descricao) VALUES
    ('Matutino'),
    ('Vespertino'),
    ('Dia todo'),
    ('Variado');

-- =========================================================
-- 5. TRIGGERS
-- =========================================================

-- 5.1 Atualiza pessoas.atualizado_em a cada UPDATE
CREATE OR REPLACE FUNCTION trg_pessoas_atualizado_em()
RETURNS TRIGGER AS $$
BEGIN
    NEW.atualizado_em := now();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER pessoas_set_atualizado_em
    BEFORE UPDATE ON pessoas
    FOR EACH ROW
    EXECUTE FUNCTION trg_pessoas_atualizado_em();

-- 5.2 Registra automaticamente no historico_status sempre que o
--     status da pessoa mudar (inclusive no cadastro inicial)
CREATE OR REPLACE FUNCTION trg_pessoas_log_status()
RETURNS TRIGGER AS $$
BEGIN
    IF TG_OP = 'INSERT' OR NEW.status_id IS DISTINCT FROM OLD.status_id THEN
        INSERT INTO historico_status (pessoa_id, status_id)
        VALUES (NEW.id, NEW.status_id);
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER pessoas_log_status_insert
    AFTER INSERT ON pessoas
    FOR EACH ROW
    EXECUTE FUNCTION trg_pessoas_log_status();

CREATE TRIGGER pessoas_log_status_update
    AFTER UPDATE ON pessoas
    FOR EACH ROW
    EXECUTE FUNCTION trg_pessoas_log_status();

-- 5.3 Sincroniza o status da pessoa a partir do resultado do agendamento.
--     'compareceu' fica de fora de propósito: a transição para "Cadastrado"
--     é manual, feita pelo app com a confirmação de exclusão do registro.
CREATE OR REPLACE FUNCTION trg_agendamento_sincroniza_status()
RETURNS TRIGGER AS $$
DECLARE
    v_status_descricao VARCHAR;
BEGIN
    v_status_descricao := CASE NEW.resultado
        WHEN 'em_contato' THEN 'Em contato'
        WHEN 'agendado'   THEN 'Agendado'
        WHEN 'cancelado'  THEN 'Agendamento cancelado'
        WHEN 'faltou'     THEN 'Pessoa não compareceu'
        ELSE NULL
    END;

    IF v_status_descricao IS NOT NULL THEN
        UPDATE pessoas
        SET status_id = (SELECT id FROM status WHERE descricao = v_status_descricao)
        WHERE id = NEW.pessoa_id;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER agendamentos_sincroniza_status
    AFTER INSERT OR UPDATE OF resultado ON agendamentos
    FOR EACH ROW
    EXECUTE FUNCTION trg_agendamento_sincroniza_status();

COMMIT;
