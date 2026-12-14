# FutebolStats 22/23 — Sistema de Gestão de Base de Dados & Painel Admin

FutebolStats — Projeto de BD II e Programação para a Web em PHP e MySQL com dados das 5 principais ligas europeias (2022-2023, Kaggle). Ferramenta de scouting com pesquisa filtrada (liga, posição, idade, nacionalidade, minutos), rankings, comparação de jogadores e painel admin CRUD, alojada na Hostinger do professor Antonio Roberto.

Aplicação web em **PHP puro** e **MySQL/MariaDB (PDO)** desenvolvida no âmbito das unidades curriculares de **Bases de Dados** e **Programação para a Web**, integrando o dataset *2022–2023 Football Player Stats* (5 principais ligas europeias) com consulta pública, autenticação segura e um painel de administração com **CRUD completo** sobre todas as tabelas.

---

## Autores

| Nome | Número de Aluno | Utilizador GitHub |
| :--- | :--- | :--- |
| Bernardo Cruz | 250000847 | `@(preencher-github)` |
| Rodrigo Assunção | 250001471 | `@(preencher-github)` |

---

## Ideia do protótipo

O protótipo resolve a necessidade de consultar e gerir de forma estruturada uma base de dados relacional normalizada de estatísticas de futebol da época **2022–2023** (Premier League, La Liga, Serie A, Bundesliga e Ligue 1 — 2.538 jogadores, 98 equipas e 2.689 participações).

- **Público-alvo:** utilizadores que pretendam pesquisar/filtrar jogadores e estatísticas, e administradores responsáveis pela manutenção dos dados.
- **Funcionalidades principais:**
  - **Site público:** resumo de métricas da base de dados, pesquisa e filtros de scouting (nome, equipa, nação, competição, posição, idade mínima/máxima, minutos mínimos, ordenação) com paginação, ficha detalhada de cada jogador, **Rankings** por competição (melhores marcadores e jovens com mais minutos) e **Comparação** de dois jogadores lado a lado.
  - **Autenticação completa (Nível 1):** registo com confirmação de email por token de uso único, login clássico com `password_hash()`/`password_verify()`, recuperação de palavra-passe com token válido até 30 minutos, `session_regenerate_id(true)`, logout seguro e limite de tentativas por email e por IP.
  - **Painel de Administração (`/admin/`):** dashboard com estatísticas globais, top marcadores, distribuição por competição, registo de tentativas de login e **CRUD completo** para `competition`, `nation`, `position`, `team`, `player`, `participation` + `statistics` (em transação PDO) e `app_user`.

---

## Endereço público

- **Subdomínio Hostinger:** `https://(colocar-subdominio-do-grupo)` *(atualizar após configurar o deploy)*

---

## Aspetos técnicos

- **Tecnologias:** PHP 8+ (sem frameworks), MySQL/MariaDB com **PDO**, HTML5, CSS3 e JavaScript vanilla.
- **Segurança implementada:**
  - Todas as consultas SQL executadas com **prepared statements nativos** (`PDO::ATTR_EMULATE_PREPARES => false`).
  - **Token CSRF** obrigatório e verificado com `hash_equals()` em todos os formulários POST que alteram estado (incluindo login, registo, logout e operações CRUD).
  - **Proteção XSS:** toda a saída dinâmica HTML escapada com `htmlspecialchars()` através da função `e()`.
  - **Passwords seguras:** armazenadas com `password_hash(..., PASSWORD_DEFAULT)` e validadas com `password_verify()`.
  - **Tokens de uso único:** guardados em `auth_token` com hash SHA-256 (`email_verification`: 24h; `password_reset`: 30 minutos no máximo).
  - **Rate limiting:** tentativas falhadas de login e pedidos de recuperação registados na tabela `login_attempt` por **email** e por **IP** (bloqueio temporário de 15 minutos após excesso de tentativas).
  - **Credenciais fora do repositório:** o ficheiro `config.php` está listado no `.gitignore`; o repositório inclui apenas [`config.example.php`](config.example.php).
  - **Envio de email isolado:** centralizado na função `enviarMail()` em `includes/mail.php`, com suporte para SMTP SSL/STARTTLS (compatível com `smtp.hostinger.com:465`), deteção automática de PHPMailer se instalado, `mail()` e modo `log` local (`storage/mail.log`).
  - **Transações PDO:** criação e atualização simultânea de `participation` e da sua relação 1:0..1 `statistics` garantidas atomicamente com `beginTransaction()` / `commit()` / `rollBack()`.

### Estrutura de pastas e ficheiros

```text
projeto_final/
├── .github/workflows/deploy.yml   # Deploy automático por FTP para a Hostinger
├── .gitignore                     # Exclui config.php e logs locais
├── config.example.php             # Modelo de configuração (BD, URL, SMTP)
├── index.php                      # Página pública com pesquisa, filtros e paginação
├── jogador.php                    # Ficha pública detalhada do jogador (+ botão Comparar)
├── rankings.php                   # Melhores marcadores e jovens com mais minutos por competição
├── comparar.php                   # Comparação de dois jogadores (procedure sp_compare_players)
├── login.php                      # Autenticação com CSRF + rate limiting
├── registo.php                    # Registo + envio de token de confirmação por email
├── confirmar_email.php            # Validação de token de confirmação de email
├── recuperar_password.php         # Pedido de recuperação (token 30 min)
├── redefinir_password.php         # Redefinição da palavra-passe via token
├── logout.php                     # Encerramento de sessão via POST + CSRF
├── admin/
│   ├── index.php                  # Dashboard admin (KPIs, top marcadores, tentativas)
│   ├── competicoes.php            # CRUD de competition
│   ├── nacoes.php                 # CRUD de nation
│   ├── posicoes.php               # CRUD de position
│   ├── equipas.php                # CRUD de team
│   ├── jogadores.php              # CRUD de player
│   ├── participacoes.php          # CRUD de participation + statistics (1:0..1)
│   └── utilizadores.php           # Gestão de contas e perfis (admin/user)
├── includes/
│   ├── bootstrap.php              # Inicialização, cabeçalhos HTTP e sessão segura
│   ├── db.php                     # Ligação PDO singleton
│   ├── helpers.php                # Escape XSS, CSRF, flash, paginação, erros BD
│   ├── auth.php                   # Sessão, controlo de acesso, rate limit, tokens
│   ├── mail.php                   # Função enviarMail() (SMTP / PHPMailer / mail / log)
│   ├── layout_public.php          # Cabeçalho e rodapé do site público
│   └── layout_admin.php           # Sidebar, topbar e rodapé do painel admin
├── assets/
│   ├── css/style.css              # Folha de estilos responsiva
│   └── js/app.js                  # Confirmações de eliminação e menu mobile
├── sql/
│   ├── 01_create_database.sql     # Tabelas, função, triggers, views, procedures e contas demo (BD football_db)
│   └── 02_insert_data.sql         # População completa gerada a partir do CSV
└── docs/img/                      # Capturas de ecrã do protótipo
```

---

## Fluxo de pedidos e respostas HTTP

| Funcionalidade | Pedido HTTP | Processamento no Servidor (PHP + PDO) | Resposta Devolvida |
| :--- | :--- | :--- | :--- |
| Pesquisa pública | `GET /index.php?q=...&competicao=...&idade_max=...&minutos_min=...&page=...` | Prepared statement sobre a view `vw_player_overview`, com `LIMIT`/`OFFSET` | `200 OK` (HTML com tabela paginada) |
| Rankings | `GET /rankings.php?competicao=...` | `CALL sp_top_scorers_by_competition(...)` + `SELECT` na view `vw_young_players` | `200 OK` |
| Comparação | `GET /comparar.php?a=...&b=...` | `CALL sp_compare_players(a, b)` (sobre a view `vw_player_totals`) | `200 OK` |
| Registo de conta | `POST /registo.php` (`csrf_token`, `nome`, `email`, `password`) | Valida CSRF e campos, verifica unicidade, cria utilizador com `password_hash()`, gera token SHA-256 e chama `enviarMail()` | `302 Found` &rarr; `/login.php` (com mensagem flash) |
| Confirmação de email | `GET /confirmar_email.php?token=...` | Valida hash do token (não usado e não expirado), ativa `email_verified = 1` e marca `used_at = NOW()` | `302 Found` &rarr; `/login.php` |
| Login | `POST /login.php` (`csrf_token`, `email`, `password`) | Valida CSRF, verifica rate limit em `login_attempt`, confirma `password_verify()`, chama `session_regenerate_id(true)` | `302 Found` &rarr; `/admin/index.php` (admin) ou `/index.php` |
| CRUD no Painel Admin | `POST /admin/<entidade>.php` (`csrf_token`, `action=create\|update\|delete`, dados) | Verifica `require_admin()` e CSRF, valida dados, executa `INSERT`/`UPDATE`/`DELETE` via PDO (com transação em `participacoes.php`) | `302 Found` (padrão PRG — Post/Redirect/Get) com flash |

```mermaid
sequenceDiagram
    actor Admin
    participant Browser
    participant PHP as Servidor PHP (admin/participacoes.php)
    participant DB as MySQL (PDO)

    Admin->>Browser: Preenche formulário Participação + Estatística
    Browser->>PHP: POST /admin/participacoes.php (csrf_token + dados)
    PHP->>PHP: require_admin() & require_csrf()
    PHP->>DB: BEGIN TRANSACTION
    PHP->>DB: INSERT/UPDATE participation (prepared statement)
    PHP->>DB: INSERT ... ON DUPLICATE KEY UPDATE / DELETE statistics (relação 1:0..1)
    DB-->>PHP: COMMIT OK
    PHP-->>Browser: 302 Redirect -> /admin/participacoes.php + Flash
    Browser->>PHP: GET /admin/participacoes.php
    PHP->>DB: SELECT paginado com JOINs
    DB-->>PHP: Registos atualizados
    PHP-->>Browser: 200 OK (HTML escapado com htmlspecialchars)
```

---

## Modelo da base de dados

Base de dados **`football_db`** (nomes de tabelas e colunas em inglês). Convenção: chave primária = `id_<tabela>`, chave estrangeira = `<tabela>_id`.

```mermaid
erDiagram
    competition ||--o{ team : "has"
    team ||--o{ participation : "registers"
    player ||--o{ participation : "plays"
    nation |o--o{ player : "nationality"
    position ||--o{ player : "main_position"
    position |o--o{ player : "secondary_position"
    participation ||--o| statistics : "has (1:0..1)"
    app_user ||--o{ auth_token : "generates"

    competition {
        int id_competition PK
        varchar name UK
        varchar country
    }
    nation {
        int id_nation PK
        char code UK
    }
    position {
        int id_position PK
        char code UK
        varchar description
    }
    team {
        int id_team PK
        varchar name UK
        int competition_id FK
    }
    player {
        int id_player PK
        varchar name
        smallint birth_year
        int nation_id FK
        int main_position_id FK
        int secondary_position_id FK
    }
    participation {
        int id_participation PK
        int player_id FK
        int team_id FK
        tinyint age
        smallint matches_played
        smallint starts
        int minutes
        decimal nineties
    }
    statistics {
        int id_statistics PK
        int participation_id FK,UK
        smallint goals
        decimal shots_p90
        decimal shots_on_target_p90
        decimal assists_p90
        decimal passes_completed_p90
        decimal pass_completion_pct
        decimal tackles_p90
        decimal interceptions_p90
        decimal yellow_cards_p90
        decimal red_cards_p90
    }
    app_user {
        int id_app_user PK
        varchar name
        varchar email UK
        varchar password_hash
        enum role
        tinyint email_verified
        tinyint active
        datetime created_at
        datetime last_login
    }
    auth_token {
        int id_auth_token PK
        int app_user_id FK
        enum type
        char token_hash UK
        datetime expires_at
        datetime used_at
        datetime created_at
    }
    login_attempt {
        int id_login_attempt PK
        enum action
        varchar email
        varchar ip
        tinyint success
        datetime created_at
    }
```

### Descrição das tabelas

- **`competition`**: ligas europeias (Premier League, La Liga, Serie A, Bundesliga, Ligue 1) e respetivo país.
- **`nation`**: códigos FIFA de 3 letras (ex: `POR`, `BRA`, `FRA`).
- **`position`**: posições em campo (`GK`, `DF`, `MF`, `FW`) e descrição. Nas queries aparece sempre entre acentos graves (`` `position` ``), porque `POSITION` é uma função do MySQL.
- **`team`**: clubes participantes, associados a uma `competition`.
- **`player`**: dados do jogador (`name`, `birth_year`, nação opcional, posição principal e secundária opcional). `UNIQUE (name, birth_year)`; `birth_year` entre 1970 e 2010.
- **`participation`**: relação N:M entre `player` e `team` na época 2022–2023 (permite jogadores que mudaram de clube) com idade, jogos, titularidades e minutos. `UNIQUE (player_id, team_id)`; `age` entre 14 e 50, `minutes >= 0`, `starts <= matches_played`. A coluna `nineties` é calculada pelos triggers.
- **`statistics`**: relação **1:0..1** com `participation` (PK própria `id_statistics` + `participation_id` UNIQUE) com golos e métricas por 90 minutos. `goals >= 0`; `pass_completion_pct` entre 0 e 100.
- **`app_user`**: contas da aplicação, password em hash e perfil (`user` ou `admin`).
- **`auth_token`**: tokens de uso único (hash SHA-256) do tipo `email_verification` ou `password_reset`.
- **`login_attempt`**: tentativas de login (`login`) e pedidos de recuperação (`password_reset`) por email e IP, para o rate limiting.

**Regras de eliminação:** eliminar um jogador ou uma equipa que tenha participações é bloqueado (`ON DELETE RESTRICT`, erro 1451, que a aplicação mostra como mensagem amigável). Primeiro é preciso eliminar as participações. Eliminar uma participação apaga as suas estatísticas (`ON DELETE CASCADE`). Eliminar uma nação deixa os jogadores sem nação (`ON DELETE SET NULL`).

### Outros objetos da base de dados

| Tipo | Nome | Para que serve |
| :--- | :--- | :--- |
| Função | `fn_per90(value, minutes)` | Converte um total num valor por 90 minutos |
| Trigger | `trg_participation_bi` / `trg_participation_bu` | Calculam `nineties = ROUND(minutes / 90, 1)` antes de cada `INSERT` / `UPDATE` |
| View | `vw_player_overview` | Uma linha por jogador e equipa com toda a informação (usada na pesquisa pública) |
| View | `vw_player_totals` | Uma linha por jogador com a época completa (soma as equipas) |
| View | `vw_top_scorers` | Melhores marcadores com ranking por competição (dashboard do admin) |
| View | `vw_young_players` | Jogadores até 21 anos (página de rankings) |
| Procedure | `sp_search_players(...)` | Pesquisa com filtros (`NULL` = sem filtro) |
| Procedure | `sp_top_scorers_by_competition(id, limite)` | Top N de marcadores de uma competição (página de rankings) |
| Procedure | `sp_compare_players(a, b)` | Comparação de dois jogadores; faz `SIGNAL` "Jogador inexistente." se um id não existir |

---

## Ecrãs

*(Adicionar capturas de ecrã em `docs/img/` após arrancar o servidor local ou publicar na Hostinger)*

- `docs/img/home.png` — Página pública com pesquisa, filtros e tabela paginada.
- `docs/img/admin_dashboard.png` — Dashboard do painel de administração.
- `docs/img/admin_crud.png` — Gestão CRUD de Jogadores / Participações & Estatísticas.

---

## Instalação local

1. **Correr os dois scripts por esta ordem** (phpMyAdmin → Importar, ou terminal). O primeiro já cria a base de dados `football_db`:
   ```bash
   mysql -u root -p < sql/01_create_database.sql
   mysql -u root -p < sql/02_insert_data.sql
   ```
   *(No phpMyAdmin da Hostinger: comentar as linhas `CREATE DATABASE` / `USE` dos scripts, selecionar a base de dados atribuída e importar primeiro `01_create_database.sql` e depois `02_insert_data.sql`.)*
2. Em `config.php`, `DB_NAME` deve ser `'football_db'` (ou o nome da BD atribuída na Hostinger).
3. **Configurar credenciais locais:**
   ```bash
   cp config.example.php config.php
   ```
   Editar `config.php` com as credenciais da base de dados local. Em desenvolvimento local, `MAIL_DRIVER = 'log'` grava os emails em `storage/mail.log` e apresenta o link de confirmação/recuperação no ecrã quando `APP_DEBUG = true`. Em produção (Hostinger), definir `APP_DEBUG = false`, `MAIL_DRIVER = 'smtp'` e preencher as credenciais `smtp.hostinger.com` (porta `465`, `ssl`).
4. **Arrancar o servidor PHP local:**
   ```bash
   php -S localhost:8000
   ```
   Abrir `http://localhost:8000` no browser.

---

## Credenciais de teste

Contas já criadas e verificadas por `sql/01_create_database.sql` para teste imediato:

| Perfil | Email | Palavra-passe | Acesso |
| :--- | :--- | :--- | :--- |
| **Administrador** | `admin@futebolstats.pt` | `Admin123!` | Site público + Painel Admin (`/admin/`) |
| **Utilizador** | `user@futebolstats.pt` | `User123!` | Site público (sem acesso ao `/admin/`) |
