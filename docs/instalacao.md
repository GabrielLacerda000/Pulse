# Instalação em um servidor

Uma instalação por cliente: um Pulse, um Pulse WPP e um número de WhatsApp.

## Parte 1: Pulse

### 1. Requisitos

- PHP 8.3 ou mais (o CI usa 8.5), com SQLite
- Composer 2 e Node.js 22 ou mais
- Servidor web com HTTPS, apontando para a pasta `public/`
- Um provedor de e-mail com SMTP

### 2. Código e banco

```bash
git clone https://github.com/GabrielLacerda000/Pulse.git
cd Pulse
composer install --no-dev --optimize-autoloader
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
```

### 3. `.env`

```dotenv
APP_NAME=Pulse
APP_ENV=production
APP_DEBUG=false

# O endereço exato que as pessoas digitam, com HTTPS.
# O link de "esqueci a senha" e as passkeys dependem dele.
APP_URL=https://crm.exemplo.com.br
SESSION_SECURE_COOKIE=true

# Só quando um proxy cuida do HTTPS na frente do app (ver "Proxy" abaixo)
TRUSTED_PROXIES=

LOG_STACK=daily
LOG_FORMAT=json
LOG_LEVEL=info
TELESCOPE_ENABLED=false

# Sem isso, "esqueci a senha" não envia nada.
# MAIL_SCHEME: null na porta 587 (STARTTLS), smtps na porta 465.
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp.exemplo.com.br
MAIL_PORT=587
MAIL_USERNAME=usuario
MAIL_PASSWORD=senha
MAIL_FROM_ADDRESS=nao-responda@exemplo.com.br
MAIL_FROM_NAME="${APP_NAME}"

# Gateway (ver Parte 2)
PULSE_WPP_BASE_URL=http://127.0.0.1:3000
PULSE_WPP_API_KEY=chave-longa-e-aleatoria
PULSE_WEBHOOK_SECRET=outro-segredo-longo-e-aleatorio
PULSE_WPP_OWNER_ID=1
```

Para gerar a chave e o segredo, rode `openssl rand -hex 32` uma vez para cada.

Depois:

```bash
php artisan migrate --force
npm ci && npm run build
php artisan optimize
```

O usuário do servidor web precisa escrever em `storage/`, `bootstrap/cache/` e `database/`.

### 4. Processos que precisam ficar rodando

Sem eles as campanhas e os follow-ups não saem.

- Fila, mantida por um gerenciador de processos (Supervisor ou systemd):

  ```bash
  php artisan queue:work --tries=1
  ```

- Agendador, no cron, a cada minuto:

  ```cron
  * * * * * cd /caminho/do/Pulse && php artisan schedule:run >> /dev/null 2>&1
  ```

### 5. Conta do cliente

O cadastro público está fechado.

```bash
php artisan user:create
```

O comando pergunta nome, e-mail e senha. Em produção a senha precisa ter 12 caracteres ou mais, com maiúsculas, minúsculas, números e símbolos, e não pode constar em vazamentos conhecidos.

Coloque em `PULSE_WPP_OWNER_ID` o ID que o comando mostrar (`1` numa instalação nova) e, se mudou, rode `php artisan optimize` e `php artisan queue:restart`.

Não rode `php artisan db:seed`: ele cria uma conta de teste com senha conhecida.

### 6. Conferir

1. Em `/login`, use **Esqueci minha senha**. O e-mail deve chegar, com o link apontando para o `APP_URL`.
2. `/register` deve responder "não encontrado".
3. Em **WhatsApp**, leia o QR Code com o celular do cliente.
4. Mande uma mensagem de outro número e veja se ela aparece em **Conversas**.
5. Recomendado: ative a verificação em duas etapas em **Configurações → Segurança**.

### Cuidados

- **Proxy:** se o HTTPS terminar num proxy na frente do app (Coolify, Traefik, Caddy, Cloudflare, balanceador de carga), preencha `TRUSTED_PROXIES` com o endereço ou a rede do proxy, separados por vírgula. Sem isso o app acha que está em HTTP e a tela pode abrir em branco. No Coolify, use `TRUSTED_PROXIES=*` e não publique a porta do container: com `*`, quem alcançar o app sem passar pelo proxy consegue forjar o IP e o endereço. Se o próprio Nginx ou Apache do servidor cuida do HTTPS e roda o PHP, deixe vazio.
- **Coolify:** este guia é para um servidor comum. No Coolify ainda é preciso definir volumes persistentes (banco, `storage/`, `sessions/` e `data/`), a fila e o agendador, e o `PULSE_WPP_BASE_URL` passa a usar o nome do serviço na rede interna, não `127.0.0.1`.
- **Telescope (debug):** vem desligado (`TELESCOPE_ENABLED=false`) e, desligado, não grava nada. Ele guarda requisições, queries e jobs no banco da aplicação, inclusive o conteúdo das mensagens, que o ADR 0005 mantém fora dos logs. Para investigar um problema:
  1. Coloque `TELESCOPE_ENABLED=true` no `.env`.
  2. Rode `php artisan optimize` e `php artisan queue:restart`. Sem isso o `.env` em cache e o worker da fila continuam com o valor antigo.
  3. Fora do ambiente local o painel `/telescope` fica bloqueado para todos. Para abrir, ponha seu e-mail na lista do gate `viewTelescope` em `app/Providers/TelescopeServiceProvider.php`. Nesse ambiente ele só grava exceções, requisições e jobs que falharam e tarefas agendadas.
  4. Quando terminar, volte para `false` e repita o passo 2.

  As entradas com mais de 48 horas são apagadas todo dia pelo agendador (`telescope:prune`), então o agendador do passo 4 precisa estar rodando.
- **Backup:** guarde `database/database.sqlite` e o `APP_KEY`. Sem a chave, os dados criptografados (como a chave do provedor de IA) não podem ser lidos.
- **Atualização:** depois de atualizar o código, repita os comandos do passo 3 e rode `php artisan queue:restart`.

## Parte 2: Pulse WPP no mesmo servidor

```dotenv
APP_PORT=3000
# Só o Pulse, na mesma máquina, acessa o gateway
APP_HOST=127.0.0.1
WHATSAPP_PROVIDER=baileys
WHATSAPP_SESSION_PATH=./sessions
LOG_LEVEL=info

# Mesmos valores do .env do Pulse
PULSE_WPP_API_KEY=chave-longa-e-aleatoria
PULSE_WEBHOOK_SECRET=outro-segredo-longo-e-aleatorio

# APP_URL do Pulse + /webhooks/pulse-wpp
PULSE_WEBHOOK_URL=https://crm.exemplo.com.br/webhooks/pulse-wpp
```

- Instale com `bun install` e mantenha `bun run src/index.ts` rodando por um gerenciador de processos, a partir da pasta do projeto.
- `sessions/` (sessão do WhatsApp) e `data/` (mensagens ainda não entregues) precisam sobreviver a atualizações e reinícios.
- A URL do webhook deve ser a final, em `https`: um redirecionamento conta como falha.
- Enquanto a conta do `PULSE_WPP_OWNER_ID` não existir, o Pulse recusa o webhook. As mensagens ficam guardadas no gateway e são entregues depois.

## Parte 3: recado para a conversa do Pulse WPP

Copie o bloco abaixo.

```text
Contexto: o Pulse (C:\Users\GABRIEL\Documents\projetos\Pulse) mudou a
autenticação para instalar um Pulse + um Pulse WPP por cliente. As mudanças
estão no branch fix/whatsapp-owner-lock, ainda sem merge.

O que mudou no Pulse:
- Só o usuário de PULSE_WPP_OWNER_ID vê o QR, conecta, desconecta e envia.
  Sem essa variável, fora do ambiente local ninguém usa a conexão.
- O cadastro público (/register) foi fechado. Contas são criadas com
  `php artisan user:create`.
- O link de redefinição de senha agora sai sempre do APP_URL.
- Guia de instalação dos dois serviços: docs/instalacao.md no repositório
  do Pulse.

O que NÃO mudou: o contrato entre os dois. Mesmas rotas, mesmo Bearer
(PULSE_WPP_API_KEY), mesmo formato e assinatura do webhook
(X-Pulse-Signature com PULSE_WEBHOOK_SECRET). Nenhuma mudança de código é
obrigatória no Pulse WPP.

O que atualizar no Pulse WPP:
1. Documentar a instalação em servidor (README ou docs): APP_HOST=127.0.0.1
   quando o Pulse está na mesma máquina, WHATSAPP_PROVIDER=baileys,
   gerenciador de processos, persistência de sessions/ e data/,
   PULSE_WEBHOOK_URL=<APP_URL do Pulse>/webhooks/pulse-wpp em https e sem
   redirecionamento, e os dois segredos iguais aos do Pulse.
2. Deixar claro no .env.example que APP_HOST=0.0.0.0 expõe o gateway para a
   rede: quem tiver a chave envia mensagens sem passar pelos limites, pelo
   opt-out e pela trava de dono do Pulse.
3. Opcional: em src/http/auth.ts a chave é comparada com !==. Trocar por
   comparação de tempo constante.

Não fazer agora: a API oficial da Meta. Está em avaliação no Pulse e não há
decisão sobre onde ela vai entrar.
```
