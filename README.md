# Lista de Espera

Sistema web para gerenciar uma fila de espera de atendimentos: cadastro de pessoas,
contatos, atividades de interesse, registro de contatos/agendamentos, agenda e
histórico de status.

Feito em **PHP 8** com **Slim 4** (rotas), **Twig** (templates) e **Supabase**
(PostgreSQL + autenticação) como banco de dados.

## Tecnologias

| Camada         | Ferramenta                                                    |
|----------------|---------------------------------------------------------------|
| Linguagem      | PHP 8.1+                                                      |
| Framework      | [Slim 4](https://www.slimframework.com/) + [Twig](https://twig.symfony.com/) |
| Banco de dados | [Supabase](https://supabase.com/) (PostgreSQL), acessado pela API REST |
| HTTP           | Guzzle                                                        |
| Visual         | Tailwind CSS (via CDN) + ícones Lucide                        |
| Interações     | JavaScript puro (`public/assets/app.js`)                      |

## Estrutura

```
lista_espera/
├── config/
│   ├── bootstrap.php      # carrega .env, sessão, Twig e tratamento de erros
│   └── routes.php         # todas as rotas do sistema
├── public/                # única pasta exposta ao navegador
│   ├── index.php          # ponto de entrada
│   └── assets/            # app.js, app.css, tailwind.config.js
├── src/
│   ├── Controllers/       # uma classe por tela
│   ├── Middleware/        # login obrigatório e proteção CSRF
│   ├── Supabase/          # cliente da API do Supabase (Auth + REST)
│   └── Support/           # datas, avisos (flash), extensão do Twig
├── templates/             # telas em Twig
├── banco_de_dados.sql     # script de criação do banco (tabelas, triggers, dados iniciais)
└── .env.example           # modelo de configuração
```

### Como funciona o acesso ao banco

`src/Supabase/SupabaseClient.php` faz login no **Supabase Auth** e guarda o token
do usuário na sessão PHP. As consultas são feitas pela API REST do Supabase
(PostgREST) com o `QueryBuilder`, que tem uma sintaxe parecida com a do
`supabase-js`:

```php
$pessoas = $supabase->from('pessoas')
    ->select('id, nome, bairros(nome), status(descricao)')
    ->eq('status_id', 1)
    ->order('criado_em')
    ->get();
```

As regras de negócio que ficam no banco (triggers do `banco_de_dados.sql`)
continuam valendo. Por exemplo, o histórico de status é gravado sozinho e o
status da pessoa muda conforme o resultado do agendamento.

## Como rodar

### 1. Banco de dados (Supabase)

1. Crie um projeto em <https://supabase.com>.
2. Abra **SQL Editor**, cole todo o conteúdo de `banco_de_dados.sql` e execute.
3. Em **Authentication → Users → Add user**, crie o usuário que vai entrar no sistema.
4. Em **Project Settings → API Keys**, copie a *Project URL* e a chave **publishable**
   (`sb_publishable_...`). Em projetos antigos, use a chave *anon public*.

### 2. Configuração

```bash
composer install
cp .env.example .env     # no Windows: copy .env.example .env
```

Preencha `SUPABASE_URL` e `SUPABASE_KEY` no `.env`.

### 3. Executar

**Opção A: XAMPP.** Com o projeto em `C:\xampp\htdocs\lista_espera`, inicie o
Apache no XAMPP Control Panel e acesse <http://localhost/lista_espera>.
(O `.htaccess` da raiz manda tudo para `public/`, então `.env`, `vendor/` e
`src/` não ficam acessíveis pelo navegador.)

**Opção B: servidor embutido do PHP.**

```bash
php -S localhost:8000 -t public public/index.php
```

Acesse <http://localhost:8000>.

## Telas

| Rota                     | Tela                                                         |
|--------------------------|--------------------------------------------------------------|
| `/login`                 | Login (usuários do Supabase Auth)                            |
| `/`                      | Lista de espera com posição na fila, busca por nome e filtro por status |
| `/pessoas/novo`          | Cadastro de pessoa (bairro, período, atividades, telefones)  |
| `/pessoas/{id}`          | Ficha da pessoa: dados, atividades, agendamentos, histórico, troca de status e exclusão |
| `/pessoas/{id}/editar`   | Edição dos dados da pessoa (mesmo formulário do cadastro)    |
| `/pessoas/{id}/agendar`  | Registrar contato / agendamento                              |
| `/agenda`                | Agendamentos marcados, agrupados por dia                     |
| `/atividades`            | Cadastro dos tipos de atividade                              |

### Posição na fila

A fila segue a ordem de cadastro (`criado_em`). Só contam as pessoas cujo status
**não** encerra o registro (`status.exclui_registro = false`). Quem está como
"Não tem mais interesse" ou "Cadastrado" aparece com "—" e não ocupa posição.
