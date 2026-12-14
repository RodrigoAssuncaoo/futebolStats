# FutebolStats 22/23 — Sistema de Gestão de Base de Dados & Painel Admin

Aplicação web em **PHP puro** e **MySQL/MariaDB (PDO)** desenvolvida no âmbito das unidades curriculares de **Bases de Dados** e **Programação para a Web**, integrando o dataset *2022–2023 Football Player Stats* (5 principais ligas europeias) com consulta pública, autenticação segura e um painel de administração com **CRUD completo** sobre todas as tabelas.

---

## Autores

| Nome | Número de Aluno | Utilizador GitHub |
| :--- | :--- | :--- |
| Rodrigo Dias | *(preencher número)* | `@(preencher-github)` |

---

## Ideia do protótipo

O protótipo resolve a necessidade de consultar e gerir de forma estruturada uma base de dados relacional normalizada de estatísticas de futebol da época **2022–2023** (Premier League, La Liga, Serie A, Bundesliga e Ligue 1 — 2.538 jogadores, 98 equipas e 2.689 participações).

- **Público-alvo:** utilizadores que pretendam pesquisar/filtrar jogadores e estatísticas, e administradores responsáveis pela manutenção dos dados.
- **Funcionalidades principais:**
  - **Site público:** resumo de métricas da base de dados, pesquisa e filtros (nome, equipa, nação, competição, posição, ordenação) com paginação e ficha detalhada de cada jogador.
  - **Autenticação completa (Nível 1):** registo com confirmação de email por token de uso único, login clássico com `password_hash()`/`password_verify()`, recuperação de palavra-passe com token válido até 30 minutos, `session_regenerate_id(true)`, logout seguro e limite de tentativas por email e por IP.
  - **Painel de Administração (`/admin/`):** dashboard com estatísticas globais, top marcadores, distribuição por competição, registo de tentativas de login e **CRUD completo** para `Competicao`, `Nacao`, `Posicao`, `Equipa`, `Jogador`, `Participacao` + `Estatistica` (em transação PDO) e `Utilizador`.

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
  - **Tokens de uso único:** guardados em `TokenAutenticacao` com hash SHA-256 (`verificacao_email`: 24h; `recuperacao_password`: 30 minutos no máximo).
  - **Rate limiting:** tentativas falhadas de login e pedidos de recuperação registados na tabela `TentativaLogin` por **email** e por **IP** (bloqueio temporário de 15 minutos após excesso de tentativas).
  - **Credenciais fora do repositório:** o ficheiro `config.php` está listado no `.gitignore`; o repositório inclui apenas [`config.example.php`](config.example.php).
  - **Envio de email isolado:** centralizado na função `enviarMail()` em `includes/mail.php`, com suporte para SMTP SSL/STARTTLS (compatível com `smtp.hostinger.com:465`), deteção automática de PHPMailer se instalado, `mail()` e modo `log` local (`storage/mail.log`).
  - **Transações PDO:** criação e atualização simultânea de `Participacao` e da sua relação 1:0..1 `Estatistica` garantidas atomicamente com `beginTransaction()` / `commit()` / `rollBack()`.

### Estrutura de pastas e ficheiros

```text
projeto_final/
├── .github/workflows/deploy.yml   # Deploy automático por FTP para a Hostinger
├── .gitignore                     # Exclui config.php e logs locais
├── config.example.php             # Modelo de configuração (BD, URL, SMTP)
├── index.php                      # Página pública com pesquisa, filtros e paginação
├── jogador.php                    # Ficha pública detalhada do jogador
├── login.php                      # Autenticação com CSRF + rate limiting
├── registo.php                    # Registo + envio de token de confirmação por email
├── confirmar_email.php            # Validação de token de confirmação de email
├── recuperar_password.php         # Pedido de recuperação (token 30 min)
├── redefinir_password.php         # Redefinição da palavra-passe via token
├── logout.php                     # Encerramento de sessão via POST + CSRF
├── admin/
│   ├── index.php                  # Dashboard admin (KPIs, top marcadores, tentativas)
│   ├── competicoes.php            # CRUD de Competicao
│   ├── nacoes.php                 # CRUD de Nacao
│   ├── posicoes.php               # CRUD de Posicao
│   ├── equipas.php                # CRUD de Equipa
│   ├── jogadores.php              # CRUD de Jogador
│   ├── participacoes.php          # CRUD de Participacao + Estatistica (1:0..1)
│   └── utilizadores.php           # Gestão de contas e perfis (admin/utilizador)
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
│   ├── database.sql               # DDL completo (BD futebol + auth + contas demo)
│   └── seed_dados.sql             # População completa gerada a partir do CSV
└── docs/img/                      # Capturas de ecrã do protótipo
```

---

## Fluxo de pedidos e respostas HTTP

| Funcionalidade | Pedido HTTP | Processamento no Servidor (PHP + PDO) | Resposta Devolvida |
| :--- | :--- | :--- | :--- |
| Pesquisa pública | `GET /index.php?q=...&competicao=...&page=...` | Prepared statement com `JOIN` entre `Participacao`, `Jogador`, `Equipa`, `Competicao` e `Estatistica`, com `LIMIT`/`OFFSET` | `200 OK` (HTML com tabela paginada) |
| Registo de conta | `POST /registo.php` (`csrf_token`, `nome`, `email`, `password`) | Valida CSRF e campos, verifica unicidade, cria utilizador com `password_hash()`, gera token SHA-256 e chama `enviarMail()` | `302 Found` &rarr; `/login.php` (com mensagem flash) |
| Confirmação de email | `GET /confirmar_email.php?token=...` | Valida hash do token (não usado e não expirado), ativa `email_verificado = 1` e marca `usado_em = NOW()` | `302 Found` &rarr; `/login.php` |
| Login | `POST /login.php` (`csrf_token`, `email`, `password`) | Valida CSRF, verifica rate limit em `TentativaLogin`, confirma `password_verify()`, chama `session_regenerate_id(true)` | `302 Found` &rarr; `/admin/index.php` (admin) ou `/index.php` |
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
    PHP->>DB: INSERT/UPDATE Participacao (prepared statement)
    PHP->>DB: INSERT/UPDATE/DELETE Estatistica (relação 1:0..1)
    DB-->>PHP: COMMIT OK
    PHP-->>Browser: 302 Redirect -> /admin/participacoes.php + Flash
    Browser->>PHP: GET /admin/participacoes.php
    PHP->>DB: SELECT paginado com JOINs
    DB-->>PHP: Registos atualizados
    PHP-->>Browser: 200 OK (HTML escapado com htmlspecialchars)
```

---

## Modelo da base de dados

```mermaid
erDiagram
    Competicao ||--o{ Equipa : "tem"
    Equipa ||--o{ Participacao : "regista"
    Jogador ||--o{ Participacao : "participa"
    Nacao ||--o{ Jogador : "nacionalidade"
    Posicao ||--o{ Jogador : "posicao_principal"
    Posicao ||--o{ Jogador : "posicao_secundaria"
    Participacao ||--o| Estatistica : "tem (1:0..1)"
    Utilizador ||--o{ TokenAutenticacao : "gera"

    Competicao {
        int id_competicao PK
        varchar nome UK
        varchar pais
    }
    Nacao {
        int id_nacao PK
        char codigo UK
    }
    Posicao {
        int id_posicao PK
        char codigo UK
        varchar descricao
    }
    Equipa {
        int id_equipa PK
        varchar nome
        int id_competicao FK
    }
    Jogador {
        int id_jogador PK
        varchar nome
        smallint ano_nascimento
        int id_nacao FK
        int id_posicao_principal FK
        int id_posicao_secundaria FK
    }
    Participacao {
        int id_participacao PK
        int id_jogador FK
        int id_equipa FK
        tinyint idade
        smallint jogos
        smallint titularidades
        int minutos
        decimal jogos_90
    }
    Estatistica {
        int id_participacao PK,FK
        smallint golos
        decimal remates_p90
        decimal remates_alvo_p90
        decimal assistencias_p90
        decimal passes_cmp_p90
        decimal passes_pct
        decimal desarmes_p90
        decimal intercecoes_p90
        decimal amarelos_p90
        decimal vermelhos_p90
    }
    Utilizador {
        int id_utilizador PK
        varchar nome
        varchar email UK
        varchar password_hash
        enum role
        tinyint email_verificado
        tinyint ativo
        datetime criado_em
        datetime ultimo_login
    }
    TokenAutenticacao {
        int id_token PK
        int id_utilizador FK
        enum tipo
        char token_hash UK
        datetime expira_em
        datetime usado_em
    }
    TentativaLogin {
        int id_tentativa PK
        enum acao
        varchar email
        varchar ip
        tinyint sucesso
        datetime criado_em
    }
```

### Descrição das tabelas

- **`Competicao`**: ligas europeias (ex: Premier League, La Liga, Serie A, Bundesliga, Ligue 1) e respetivo país.
- **`Nacao`**: códigos FIFA de 3 letras (ex: `POR`, `BRA`, `FRA`).
- **`Posicao`**: posições em campo (`GK`, `DF`, `MF`, `FW`) e descrição.
- **`Equipa`**: clubes participantes, associados a uma `Competicao`.
- **`Jogador`**: dados biográficos do jogador (`nome`, `ano_nascimento`, nação opcional, posição principal e posição secundária opcional).
- **`Participacao`**: relação N:M entre `Jogador` e `Equipa` na época 2022–2023 (permite registar jogadores que mudaram de clube durante a época) com idade, jogos, titularidades e minutos.
- **`Estatistica`**: relação **1:0..1** com `Participacao` (`id_participacao` é simultaneamente PK e FK) com métricas de golos, remates, assistências, passes, desarmes, interceções e cartões por 90 minutos.
- **`Utilizador`**: contas da aplicação, respetiva password em hash e perfil (`utilizador` ou `admin`).
- **`TokenAutenticacao`**: tokens de uso único (hash SHA-256) para confirmação de email e recuperação de palavra-passe.
- **`TentativaLogin`**: registo de tentativas de login e pedidos de recuperação por email e IP para controlo de rate limiting.

---

## Ecrãs

*(Adicionar capturas de ecrã em `docs/img/` após arrancar o servidor local ou publicar na Hostinger)*

- `docs/img/home.png` — Página pública com pesquisa, filtros e tabela paginada.
- `docs/img/admin_dashboard.png` — Dashboard do painel de administração.
- `docs/img/admin_crud.png` — Gestão CRUD de Jogadores / Participações & Estatísticas.

---

## Instalação local

1. **Criar a base de dados no MySQL / MariaDB** (ex: via phpMyAdmin ou terminal):
   ```sql
   CREATE DATABASE futebol CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. **Importar a estrutura e os dados do CSV** (por esta ordem):
   ```bash
   mysql -u root -p futebol < sql/database.sql
   mysql -u root -p futebol < sql/seed_dados.sql
   ```
   *(No phpMyAdmin da Hostinger: selecionar a base de dados atribuída pelo professor e importar primeiro `sql/database.sql` e depois `sql/seed_dados.sql`.)*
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

Contas já criadas e verificadas por `sql/database.sql` para teste imediato:

| Perfil | Email | Palavra-passe | Acesso |
| :--- | :--- | :--- | :--- |
| **Administrador** | `admin@futebolstats.pt` | `Admin123!` | Site público + Painel Admin (`/admin/`) |
| **Utilizador** | `user@futebolstats.pt` | `User123!` | Site público (sem acesso ao `/admin/`) |
