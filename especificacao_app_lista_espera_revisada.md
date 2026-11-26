# Especificação de build — App Lista de Espera

Documento de referência único para implementação do app que substitui a planilha de lista de espera. O banco de dados já será criado separadamente (script SQL fornecido à parte); as credenciais do Supabase já estarão configuradas em `.env`/Vite. Este documento cobre modelo de dados, regras de negócio, arquitetura e telas.

## 1. Visão geral

App interno para gestão da fila de espera de um serviço. Uma equipe (login único compartilhado) cadastra pessoas interessadas, faz o acompanhamento de contato/agendamento até a pessoa comparecer (e ser efetivamente cadastrada no serviço) ou desistir.

## 2. Stack técnica

- React 19 + Vite
- React Router DOM v7
- Supabase (`@supabase/supabase-js`) como backend/banco
- TanStack Query (`@tanstack/react-query`) para data-fetching, cache e invalidação automática
- Tailwind CSS v3
- Lucide React para ícones
- Deploy: Vercel

## 3. Estilo visual

Aplicar a skill **visual-clean-warm** (anexada ao projeto) em todos os componentes: fundo global `#F6F5F2`, cards/tabelas/sidebar em branco com bordas `#E8E5DE`, tipografia com títulos `18px/700` e dados `13px/500-700`, botões primário/secundário/perigo/tracejado conforme definido na skill, modais com overlay escuro + blur leve, transições `.15s` em elementos interativos. Não usar cores fora da paleta de status definida na skill (Sky, Emerald, Rose, Amber, Violet) para os badges.

Como o projeto usa Tailwind, adicionar essas cores ao `tailwind.config.js` como cores customizadas (ex: `bg-app`, `border-soft`, `ink`, `ink-muted`, `status-sky-bg`, `status-sky-text`, etc.) em vez de inline styles, mantendo os mesmos valores hexadecimais da skill.

**Mapeamento sugerido de status → paleta da skill** (ajustar se algo não combinar visualmente):
- Aguardando → Sky
- Em contato → Amber
- Agendado → Emerald
- Não atendeu/respondeu → Rose
- Pessoa não compareceu → Red
- Agendamento cancelado → Violet
- Não tem mais interesse → Slate
- Cadastrado → Green
- Agendado → Emerald
- Não atendeu/respondeu → Rose
- Pessoa não compareceu → Rose
- Agendamento cancelado → Violet
- Não tem mais interesse → Rose
- Cadastrado → Emerald

## 4. Banco de dados (referência — já será criado via script SQL à parte)

Tabelas principais:

- **status**(id, descricao, exclui_registro, ordem) — 8 registros fixos, ver lista abaixo.
- **bairros**(id, nome)
- **periodos**(id, descricao) — Matutino, Vespertino, Dia todo, Variado
- **atividades**(id, descricao)
- **pessoas**(id, nome, data_nascimento, bairro_id, periodo_id, status_id, cad_unico, criado_em, atualizado_em)
- **contatos**(id, pessoa_id, numero, whatsapp, nome_contato, parentesco) — uma pessoa pode ter vários
- **pessoa_atividade**(pessoa_id, atividade_id) — M:N
- **historico_status**(id, pessoa_id, status_id, data_hora, observacao) — preenchido automaticamente por trigger a cada mudança de status; **somente leitura pelo front-end**, nunca escrever direto nela
- **agendamentos**(id, pessoa_id, dia_hora *nullable*, resultado, observacao, criado_em)

### Status (tabela `status`, ordem de exibição sugerida)

| descricao | exclui_registro |
|---|---|
| Aguardando | false |
| Em contato | false |
| Agendado | false |
| Não atendeu/respondeu | false |
| Pessoa não compareceu | false |
| Agendamento cancelado | false |
| Não tem mais interesse | **true** |
| Cadastrado | **true** |

### `agendamentos.resultado` (CHECK constraint)

Valores possíveis: `em_contato` (default, sem `dia_hora` ainda) | `agendado` (com `dia_hora`) | `compareceu` | `faltou` | `cancelado`.

### Automatizações já feitas pelo banco (não reimplementar no front)

- Ao criar ou atualizar um registro em `agendamentos`, uma trigger sincroniza automaticamente `pessoas.status_id`:
  - `resultado = 'em_contato'` → status "Em contato"
  - `resultado = 'agendado'` → status "Agendado"
  - `resultado = 'cancelado'` → status "Agendamento cancelado"
  - `resultado = 'faltou'` → status "Pessoa não compareceu"
  - `resultado = 'compareceu'` **não** muda o status automaticamente — essa transição para "Cadastrado" é manual (ver regra de exclusão abaixo).
- Toda mudança de `pessoas.status_id` é automaticamente logada em `historico_status`.
- `pessoas.atualizado_em` é atualizado automaticamente a cada UPDATE.
- Existe índice único garantindo no máximo um agendamento "em aberto" (`em_contato` ou `agendado`) por pessoa — um `INSERT` que violar isso vai falhar; tratar esse erro no front (não deveria acontecer se a UI seguir o fluxo).

### Regra de exclusão de registro

Quando o usuário muda o status de uma pessoa para um status com `exclui_registro = true` ("Cadastrado" ou "Não tem mais interesse"), o app deve:
1. Mostrar um diálogo de confirmação: *"A mudança para o status [X] vai excluir o registro, deseja prosseguir?"*
2. Se confirmado, fazer `DELETE` na tabela `pessoas` (o `ON DELETE CASCADE` cuida do resto — contatos, agendamentos e histórico somem junto; isso é intencional e definitivo).
3. Se cancelado, nada muda.

## 5. Autenticação

- Supabase Auth, e-mail/senha única compartilhada pela equipe (sem diferenciação de permissão).
- RLS habilitado em todas as tabelas com policy simples: acesso liberado apenas para `authenticated`.
- Rota `/login` protege todo o restante do app (redireciona se não houver sessão).

## 6. Rotas (React Router v7)

```
/login
/                      → Lista principal
/pessoas/novo          → Cadastro
/pessoas/:id           → Ficha da pessoa
/pessoas/:id/agendar   → Tela de agendamento/contato
/agenda                → Agenda
```

## 7. Estrutura de pastas sugerida

```
src/
  main.jsx
  App.jsx
  lib/
    supabaseClient.js
  pages/
    Login.jsx
    ListaPrincipal.jsx
    Cadastro.jsx
    FichaPessoa.jsx
    Agendamento.jsx
    Agenda.jsx
  components/
    PessoaListItem.jsx
    FiltrosLista.jsx
    StatusBadge.jsx
    ConfirmDialog.jsx
    ...
  hooks/
    usePessoas.js
    useAgendamentos.js
    useAuth.js
  contexts/
    AuthContext.jsx
```

## 8. Telas

### 8.1 Login
Formulário simples de e-mail/senha via Supabase Auth. Sem cadastro de conta pelo próprio app (conta única já criada previamente).

### 8.2 Lista principal (`/`)
Tela inicial do app.

- **Cabeçalho**: título + botão "Cadastrar novo" (leva a `/pessoas/novo`) + botão "Agendar próximo" (busca a pessoa com status "Aguardando" há mais tempo na fila — `ORDER BY criado_em ASC LIMIT 1` — e leva direto para `/pessoas/:id/agendar`).
- **Filtros**: status, bairro, período, atividade. Combináveis entre si.
- **Contador**: número de resultados, atualiza junto com os filtros (via TanStack Query, refetch automático ao mudar filtro).
- **Lista**: linhas clicáveis (nome, bairro, período, badge de status colorido) — clicar abre `/pessoas/:id`. Sem botões de ação dentro da linha.

### 8.3 Cadastro (`/pessoas/novo`)
Formulário de nova pessoa: nome, data de nascimento, bairro (select, com opção de cadastrar bairro novo se não existir), telefone(s) (pode adicionar mais de um contato), período (opcional), cad_único (checkbox), atividades de interesse (multi-select, opcional). Ao salvar, `INSERT` em `pessoas` (status inicial "Aguardando" é o `DEFAULT` da coluna) + `INSERT` em `contatos` e `pessoa_atividade`. Redireciona para a Lista principal.

### 8.4 Ficha da pessoa (`/pessoas/:id`)
Tela de detalhe.

- Dados cadastrais, contatos, atividades de interesse.
- **Histórico de status**: linha do tempo lendo de `historico_status`, mais recente primeiro.
- **Agendamentos**: lista de todos os registros de `agendamentos` dessa pessoa (histórico completo, incluindo cancelados).
- **Barra de ações**, contextual ao status atual:
  - A partir de "Aguardando": botão "Agendar" → leva a `/pessoas/:id/agendar`.
  - A partir de "Em contato" ou "Agendado": botão "Agendar"/"Reagendar" (mesma tela de agendamento) e botão "Não tem mais interesse".
  - A partir de "Agendado": também botões "Compareceu" e "Faltou" (atualizam `resultado` do agendamento ativo para `compareceu`/`faltou`).
  - Botão "Não tem mais interesse" disponível a partir de qualquer status ativo — aciona a regra de exclusão (seção 4).
  - Se `resultado = 'compareceu'` foi marcado: botão "Confirmar cadastro" que muda `status_id` para "Cadastrado" e aciona a regra de exclusão.

### 8.5 Agendamento/contato (`/pessoas/:id/agendar`)
Mostra nome da pessoa interessada, todos os contatos cadastrados (número, se é WhatsApp, nome de quem atende/parentesco quando aplicável).

- Campos: data/hora (opcional — se deixado em branco, salva como "em contato"), observação.
- Botão "Salvar": `INSERT` em `agendamentos` com `resultado = 'em_contato'` (se sem data/hora) ou `'agendado'` (se com data/hora). A trigger do banco já atualiza o status da pessoa.
- Depois de salvar, volta para a Lista principal.
- Se já existe um agendamento em aberto para essa pessoa (`em_contato`/`agendado`) e o usuário está preenchendo a data/hora que faltava, fazer `UPDATE` nesse registro em vez de `INSERT` novo.

### 8.6 Agenda (`/agenda`)

- A Agenda também permite ações rápidas: ao clicar em um registro, abrir um modal (overlay escuro + blur conforme a skill) contendo os dados da pessoa, observações e ações contextuais (reagendar, marcar compareceu, faltou, cancelar agendamento ou editar contato, conforme o estado atual). Sempre que possível o fluxo deve ser concluído nesse modal, evitando navegar até a ficha da pessoa. Disponibilizar um link "Abrir ficha completa" apenas quando necessário.
- Filtros rápidos em badges: **Todos** | **Hoje** (padrão) | **Essa semana**.
- Seção "Em contato, sem data marcada" (registros com `dia_hora IS NULL` e `resultado = 'em_contato'`) — separada visualmente (divisor) da lista de agendamentos com data.
- Lista de agendamentos com data, ordenados por `dia_hora`.
- Clicar em qualquer item leva à Ficha da pessoa correspondente.

## 9. Decisões já fechadas (não reabrir sem necessidade)

- Exclusão de registro é definitiva (hard delete), não é soft delete/arquivamento.
- Bairro é lista fixa (tabela `bairros`), não texto livre.
- Campo `cad_unico` foi mantido.
- Cancelamento de agendamento **não** volta a pessoa para "Aguardando" — vai para "Agendamento cancelado", e um reagendamento cria um novo registro em `agendamentos` (preservando o cancelado no histórico).
- Sem diferenciação de permissão entre usuários; login único compartilhado.
