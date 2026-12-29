#!/usr/bin/env bash
# Provyra ISP - gerenciador.  Uso: sudo provyra  |  sudo provyra instalar
# Instalação sem perguntas: PROVYRA_AUTO=1 com PROVYRA_DOMINIO, PROVYRA_ADMIN_NOME, PROVYRA_ADMIN_EMAIL e PROVYRA_ADMIN_SENHA.

APP_DIR="/var/www/provyra"
BACKUP_DIR="/var/backups/provyra"
MENU_GLOBAL="/usr/local/bin/provyra"
NGINX_SITE="/etc/nginx/sites-available/provyra"
NGINX_LINK="/etc/nginx/sites-enabled/provyra"
CRON_ARQ="/etc/cron.d/provyra"
LOG="/var/log/provyra-instalacao.log"
ACESSOS="/root/provyra-acessos.txt"
AUTO="${PROVYRA_AUTO:-0}"

export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
cd / || exit 1

if [ "$(id -u)" -ne 0 ]; then
    echo "Execute com sudo:  sudo provyra"
    exit 1
fi

# A pasta do sistema é do www-data; sem isto o git (rodando como root) recusa com "dubious ownership".
if command -v git >/dev/null 2>&1 && ! git config --global --get-all safe.directory 2>/dev/null | grep -qx "$APP_DIR"; then
    git config --global --add safe.directory "$APP_DIR" 2>/dev/null || true
fi

# ---------------------------------------------------------------- utilidades

pausar() {
    [ "$AUTO" = "1" ] && return 0
    echo
    read -r -p "Pressione ENTER para continuar..." _ || true
}

cabecalho() {
    [ "$AUTO" = "1" ] || clear 2>/dev/null || true
    echo "=========================================="
    echo "              Provyra ISP"
    echo "=========================================="
    echo
}

# perguntar VARIAVEL "Texto" "padrão"   (no modo automático usa o valor já definido, ou o padrão)
perguntar() {
    local __var="$1" __texto="$2" __padrao="${3:-}" __resp=""
    if [ "$AUTO" = "1" ]; then
        __resp="${!__var:-}"
    elif [ -n "$__padrao" ]; then
        read -r -p "$__texto [$__padrao]: " __resp || true
    else
        read -r -p "$__texto: " __resp || true
    fi
    printf -v "$__var" '%s' "${__resp:-$__padrao}"
}

# passo "Texto" comando...   mostra uma linha por etapa; os detalhes vão para o log
passo() {
    local texto="$1"
    shift
    # conta letras, não bytes: com acento o printf desalinha
    printf '  %s...%*s ' "$texto" "$((50 - ${#texto}))" ""
    echo "=== $(date '+%F %T') $texto" >>"$LOG"
    if "$@" >>"$LOG" 2>&1 </dev/null; then
        echo "OK"
        return 0
    fi
    echo "FALHOU"
    echo "  ---- fim do registro ($LOG):"
    tail -n 12 "$LOG" | sed 's/^/  | /'
    return 1
}

apt_instalar() {
    apt-get -o DPkg::Lock::Timeout=300 install -y "$@"
}

senha_nova() {
    # openssl em vez de "tr | head": não quebra com pipefail
    openssl rand -hex "${1:-16}"
}

# Versão do PHP: a que o site já usa; numa máquina nova, 8.3.
php_versao() {
    local v=""
    [ -f "$NGINX_SITE" ] && v="$(grep -oE 'php[0-9]+\.[0-9]+-fpm' "$NGINX_SITE" | head -n 1 | grep -oE '[0-9]+\.[0-9]+')"
    echo "${v:-8.3}"
}

PHPV="$(php_versao)"
PHP="php$PHPV"

# Sempre como www-data: rodar o artisan como root deixa arquivos que o site não consegue gravar.
artisan() {
    (cd "$APP_DIR" && sudo -u www-data "$PHP" artisan "$@")
}

compor() {
    (cd "$APP_DIR" && sudo -u www-data env COMPOSER_HOME=/tmp/composer-provyra \
        "$PHP" "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction)
}

verificar_projeto() {
    [ -f "$APP_DIR/artisan" ] && return 0
    echo "ERRO: o sistema não foi encontrado em $APP_DIR"
    return 1
}

ler_env() {
    [ -f "$APP_DIR/.env" ] || return 0
    grep -E "^$1=" "$APP_DIR/.env" 2>/dev/null | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'
}

# O valor vai pelo ambiente, para uma senha não aparecer na lista de processos.
definir_env() {
    VALOR="$2" python3 - "$APP_DIR/.env" "$1" <<'PY'
import json, os, pathlib, sys

arquivo, chave, valor = pathlib.Path(sys.argv[1]), sys.argv[2], os.environ["VALOR"]
linhas = arquivo.read_text(encoding="utf-8").splitlines() if arquivo.exists() else []
nova = f"{chave}={json.dumps(valor, ensure_ascii=False)}"
saida, achou = [], False
for linha in linhas:
    if linha.startswith(chave + "="):
        if not achou:
            saida.append(nova)
            achou = True
    else:
        saida.append(linha)
if not achou:
    saida.append(nova)
arquivo.write_text("\n".join(saida) + "\n", encoding="utf-8")
PY
}

normalizar_dominio() {
    local d="$1"
    d="${d#http://}"
    d="${d#https://}"
    d="${d%%/*}"
    echo "${d,,}" | tr -d '[:space:]'
}

corrigir_permissoes() {
    [ -d "$APP_DIR" ] || return 0
    chown -R www-data:www-data "$APP_DIR"
    mkdir -p "$APP_DIR"/storage/{logs,app/public,framework/{cache/data,sessions,views}} "$APP_DIR/bootstrap/cache"
    chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
    chmod -R u+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
    # Senhas, certificados, notas e registros: só o site lê
    [ -f "$APP_DIR/.env" ] && chmod 640 "$APP_DIR/.env"
    chmod 750 "$APP_DIR/storage"
    return 0
}

atualizar_menu_global() {
    [ -f "$APP_DIR/menu.sh" ] || return 0
    install -m 755 "$APP_DIR/menu.sh" "$MENU_GLOBAL.novo" && mv -f "$MENU_GLOBAL.novo" "$MENU_GLOBAL"
}

# Roda um trecho PHP dentro do sistema, como www-data. $1 = código; o resto = nomes de variáveis a repassar.
php_no_sistema() {
    local codigo="$1"
    shift
    local lista
    lista="$(IFS=,; echo "$*")"
    (cd "$APP_DIR" && sudo --preserve-env="${lista:-LANG}" -u www-data "$PHP" -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        '"$codigo")
}

limpar_e_guardar_cache() {
    artisan optimize:clear && artisan config:cache && artisan route:cache && artisan view:cache
}

# ---------------------------------------------------------------- banco

banco_conexao() {
    DB_DATABASE="$(ler_env DB_DATABASE)"
    DB_USERNAME="$(ler_env DB_USERNAME)"
    DB_HOST="$(ler_env DB_HOST)"
    DB_PORT="$(ler_env DB_PORT)"
    DB_HOST="${DB_HOST:-127.0.0.1}"
    DB_PORT="${DB_PORT:-3306}"
    [ -n "$DB_DATABASE" ] && [ -n "$DB_USERNAME" ]
}

# Faz o backup e deixa o caminho em ARQUIVO_BACKUP
fazer_backup() {
    banco_conexao || { echo "Não achei os dados do banco no .env."; return 1; }
    install -d -m 700 "$BACKUP_DIR"
    ARQUIVO_BACKUP="$BACKUP_DIR/${DB_DATABASE}_$(date +%Y%m%d_%H%M%S).sql"
    local dump
    dump="$(command -v mariadb-dump || command -v mysqldump)"
    if (umask 077; MYSQL_PWD="$(ler_env DB_PASSWORD)" "$dump" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" \
        --single-transaction --quick "$DB_DATABASE" >"$ARQUIVO_BACKUP") && tail -n 3 "$ARQUIVO_BACKUP" | grep -q 'Dump completed'; then
        # A chave do .env abre as senhas guardadas no banco: sem ela o backup não serve por inteiro
        install -m 600 "$APP_DIR/.env" "${ARQUIVO_BACKUP%.sql}.env"
        return 0
    fi
    rm -f "$ARQUIVO_BACKUP"
    return 1
}

criar_banco() {
    mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
CREATE USER IF NOT EXISTS '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
}

# Quantos usuários existem no banco do sistema (0 se ainda não há tabela)
usuarios_no_banco() {
    local n
    n="$(mariadb -N -B -e "SELECT COUNT(*) FROM \`$1\`.users" 2>/dev/null)" || n=0
    echo "${n:-0}"
}

# ---------------------------------------------------------------- instalação

preparar_repositorios() {
    apt-get -o DPkg::Lock::Timeout=300 update || return 1
    apt_instalar software-properties-common ca-certificates curl gnupg openssl sudo || return 1
    # O Ubuntu 24.04 já traz o PHP 8.3; os outros precisam do repositório do Ondřej.
    if ! apt-cache show "$PHP-cli" >/dev/null 2>&1; then
        add-apt-repository -y ppa:ondrej/php || return 1
        apt-get -o DPkg::Lock::Timeout=300 update || return 1
    fi
}

instalar_programas() {
    apt_instalar nginx mariadb-server git unzip zip python3 cron snmp iproute2 \
        certbot python3-certbot-nginx \
        "$PHP-cli" "$PHP-fpm" "$PHP-common" "$PHP-mysql" "$PHP-mbstring" "$PHP-xml" "$PHP-curl" \
        "$PHP-zip" "$PHP-bcmath" "$PHP-gd" "$PHP-intl" "$PHP-soap" "$PHP-snmp" "$PHP-opcache" "$PHP-readline" || return 1

    cat >"/etc/php/$PHPV/fpm/conf.d/99-provyra.ini" <<'INI'
; Provyra ISP: fotos, certificados e arquivos do WhatsApp
upload_max_filesize = 100M
post_max_size = 100M
memory_limit = 256M
expose_php = Off
INI
    systemctl enable --now nginx mariadb cron "$PHP-fpm" && systemctl restart "$PHP-fpm"
}

instalar_composer() {
    command -v composer >/dev/null 2>&1 && return 0
    local tmp esperado
    tmp="$(mktemp -d)"
    curl -fsSL https://getcomposer.org/installer -o "$tmp/instalador.php" || return 1
    esperado="$(curl -fsSL https://composer.github.io/installer.sig)" || return 1
    if [ "$(sha384sum "$tmp/instalador.php" | cut -d' ' -f1)" != "$esperado" ]; then
        echo "O instalador do Composer não confere com a assinatura oficial."
        rm -rf "$tmp"
        return 1
    fi
    "$PHP" "$tmp/instalador.php" --install-dir=/usr/local/bin --filename=composer
    local r=$?
    rm -rf "$tmp"
    return $r
}

# Pouca memória derruba o banco no meio da instalação: cria 2 GB de troca se não houver nenhuma.
criar_swap() {
    [ "$(awk '/MemTotal/{print int($2/1024)}' /proc/meminfo)" -ge 7000 ] && return 0
    [ "$(awk '/SwapTotal/{print $2}' /proc/meminfo)" -gt 0 ] && return 0
    [ -e /swapfile ] && return 0
    fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile || { rm -f /swapfile; return 1; }
    grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
}

preparar_env() {
    if [ ! -f "$APP_DIR/.env" ]; then
        cp "$APP_DIR/.env.example" "$APP_DIR/.env" || return 1
    fi
    chown www-data:www-data "$APP_DIR/.env"
    chmod 640 "$APP_DIR/.env"
    definir_env APP_NAME "$NOME_EMPRESA"
    definir_env APP_ENV production
    definir_env APP_DEBUG false
    definir_env APP_URL "http://$DOMINIO"
    definir_env LOG_LEVEL warning
    definir_env DB_CONNECTION mysql
    definir_env DB_HOST 127.0.0.1
    definir_env DB_PORT 3306
    definir_env DB_DATABASE "$DB_NAME"
    definir_env DB_USERNAME "$DB_USER"
    definir_env DB_PASSWORD "$DB_PASS"
    # A chave abre as senhas guardadas no banco: só cria se ainda não existir.
    [ -n "$(ler_env APP_KEY)" ] || artisan key:generate --force
}

# Só cria se não existir; nunca muda o que já está configurado.
criar_configuracao_inicial() {
    export PROVYRA_NOME="${1:-Provyra ISP}" PROVYRA_WHATS="${2:-}" PROVYRA_INSTA="${3:-}"
    php_no_sistema '
        if (Illuminate\Support\Facades\DB::table("configuracoes")->count() === 0) {
            $w = (string) getenv("PROVYRA_WHATS"); $i = (string) getenv("PROVYRA_INSTA");
            Illuminate\Support\Facades\DB::table("configuracoes")->insert([
                "id" => 1, "nome_empresa" => getenv("PROVYRA_NOME"),
                "whatsapp" => $w, "mostrar_whatsapp" => $w !== "" ? 1 : 0,
                "telefone" => "", "mostrar_telefone" => 0, "email" => "", "mostrar_email" => 0,
                "instagram" => $i, "mostrar_instagram" => $i !== "" ? 1 : 0,
                "plano_bloqueio" => 0, "dias_bloqueio" => 0, "mikrotik_id" => null, "interface_rb" => null,
                "created_at" => now(), "updated_at" => now(),
            ]);
        }' PROVYRA_NOME PROVYRA_WHATS PROVYRA_INSTA
}

criar_ou_atualizar_admin() {
    export PROVYRA_A_NOME="$1" PROVYRA_A_EMAIL="$2" PROVYRA_A_SENHA="$3"
    php_no_sistema '
        $t = Illuminate\Support\Facades\DB::table("users");
        $e = getenv("PROVYRA_A_EMAIL");
        $d = ["name" => getenv("PROVYRA_A_NOME"), "nivel" => "Administrador",
              "password" => Illuminate\Support\Facades\Hash::make(getenv("PROVYRA_A_SENHA")), "updated_at" => now()];
        if ((clone $t)->where("email", $e)->exists()) { (clone $t)->where("email", $e)->update($d); }
        else { $t->insert($d + ["email" => $e, "created_at" => now()]); }' \
        PROVYRA_A_NOME PROVYRA_A_EMAIL PROVYRA_A_SENHA
    local r=$?
    unset PROVYRA_A_NOME PROVYRA_A_EMAIL PROVYRA_A_SENHA
    return $r
}

# Um agendador só. Dois rodando juntos repetiriam cobranças e avisos.
configurar_agendador() {
    echo "* * * * * www-data cd $APP_DIR && $PHP artisan schedule:run >> /dev/null 2>&1" >"$CRON_ARQ"
    chmod 644 "$CRON_ARQ"
    if crontab -l 2>/dev/null | grep -qE 'artisan[[:space:]]+schedule:run'; then
        crontab -l 2>/dev/null | grep -vE 'artisan[[:space:]]+schedule:run' | crontab -
    fi
    systemctl enable --now cron
}

configurar_nginx() {
    cat >"$NGINX_SITE" <<EOF_NGINX
server {
    listen 80;
    listen [::]:80;

    server_name $1;
    root $APP_DIR/public;
    index index.php index.html;
    charset utf-8;
    client_max_body_size 100M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/$PHP-fpm.sock;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF_NGINX
    ln -sfn "$NGINX_SITE" "$NGINX_LINK"
    rm -f /etc/nginx/sites-enabled/default
    nginx -t && systemctl reload-or-restart nginx
}

abrir_portas() {
    # Só mexe se o ufw já estiver ligado
    command -v ufw >/dev/null 2>&1 && ufw status | grep -q "Status: active" || return 0
    local p
    for p in "$@"; do ufw allow "$p"; done
}

emitir_ssl() {
    certbot --nginx -d "$1" --non-interactive --agree-tos --redirect -m "$2" || return 1
    definir_env APP_URL "https://$1"
    systemctl enable --now certbot.timer || true
    systemctl reload nginx
    limpar_e_guardar_cache
}

ssl_com_aviso() {
    passo "Cadeado de segurança (HTTPS)" emitir_ssl "$1" "$2" && return 0
    echo
    echo "  O sistema ficou instalado, mas ainda SEM HTTPS."
    echo "  O domínio $1 aponta hoje para: $(getent ahostsv4 "$1" | awk '{print $1; exit}' | grep . || echo 'nenhum lugar')"
    echo "  IP desta máquina: $(hostname -I | awk '{print $1}')"
    echo "  Acerte o domínio, libere as portas 80 e 443 e use a opção 10 do menu."
    return 1
}

anotar_acesso() {
    touch "$ACESSOS" && chmod 600 "$ACESSOS"
    echo "$*" >>"$ACESSOS"
}

instalar() {
    cabecalho
    echo "INSTALAÇÃO AUTOMÁTICA"
    echo

    verificar_projeto || { echo "Rode primeiro o install.sh."; pausar; return 1; }

    . /etc/os-release
    if [ "${ID:-}" != "ubuntu" ] || [ "$(uname -m)" != "x86_64" ]; then
        echo "Este instalador é para Ubuntu Server 22.04 ou 24.04, 64 bits (x86_64)."
        pausar
        return 1
    fi

    DB_NAME="$(ler_env DB_DATABASE)"
    # .env recém-copiado do exemplo não conta
    { [ -z "$DB_NAME" ] || [ "$DB_NAME" = "laravel" ]; } && DB_NAME="provyra"

    if [ "$(usuarios_no_banco "$DB_NAME")" -gt 0 ]; then
        if [ -n "$(ler_env APP_KEY)" ]; then
            echo "O sistema JÁ ESTÁ INSTALADO aqui. Não vou instalar por cima."
            echo "Use: 2 (Atualizar), 6 (Reparar) ou 11 (Complementos)."
        else
            echo "Já existe um banco do Provyra ISP com dados, mas falta o arquivo .env com a chave antiga."
            echo "Copie o .env guardado em $BACKUP_DIR para $APP_DIR/.env e use a opção 6 (Reparar)."
        fi
        pausar
        return 1
    fi

    echo "Responda estas perguntas e pode deixar: o resto é sozinho."
    echo

    DOMINIO="${PROVYRA_DOMINIO:-}"
    NOME_EMPRESA="${PROVYRA_EMPRESA:-}"
    WHATSAPP_EMPRESA="${PROVYRA_WHATSAPP:-}"
    INSTAGRAM_EMPRESA="${PROVYRA_INSTAGRAM:-}"
    ADMIN_NAME="${PROVYRA_ADMIN_NOME:-}"
    ADMIN_EMAIL="${PROVYRA_ADMIN_EMAIL:-}"
    ADMIN_PASS="${PROVYRA_ADMIN_SENHA:-}"
    COMPLETO="${PROVYRA_COMPLETO:-}"

    perguntar DOMINIO "Domínio (ex: sistema.exemplo.com.br)"
    DOMINIO="$(normalizar_dominio "$DOMINIO")"
    if ! [[ "$DOMINIO" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$ ]]; then
        echo "Domínio inválido."
        pausar
        return 1
    fi

    perguntar NOME_EMPRESA "Nome da empresa" "Provyra ISP"
    perguntar WHATSAPP_EMPRESA "WhatsApp da empresa, só números (opcional)"
    perguntar INSTAGRAM_EMPRESA "Instagram da empresa (opcional)"
    perguntar ADMIN_NAME "Seu nome (administrador)"
    perguntar ADMIN_EMAIL "Seu e-mail (para entrar no sistema)"

    if [ "$AUTO" != "1" ]; then
        local repete
        while true; do
            read -r -s -p "Crie uma senha (8 ou mais letras/números): " ADMIN_PASS || return 1
            echo
            [ "${#ADMIN_PASS}" -ge 8 ] || { echo "Muito curta."; continue; }
            read -r -s -p "Repita a senha: " repete || return 1
            echo
            [ "$ADMIN_PASS" = "$repete" ] && break
            echo "As duas não são iguais. Tente de novo."
        done
    fi

    if [ -z "$ADMIN_NAME" ] || [[ "$ADMIN_EMAIL" != *@*.* ]] || [ "${#ADMIN_PASS}" -lt 8 ]; then
        echo "Nome, e-mail válido e senha (8 ou mais) são obrigatórios."
        pausar
        return 1
    fi

    perguntar COMPLETO "Instalar também WhatsApp, TR-069 (GenieACS) e VPN das RBs? (S/n)" "S"

    touch "$LOG" && chmod 600 "$LOG"
    DB_USER="provyra"
    DB_PASS="$(ler_env DB_PASSWORD)"

    echo
    echo "Instalando. Pode levar de 10 a 30 minutos; não feche esta janela."
    echo

    passo "Memória de reserva" criar_swap || true
    passo "Preparando repositórios" preparar_repositorios || { pausar; return 1; }
    passo "Servidor web, banco e PHP $PHPV" instalar_programas || { pausar; return 1; }
    passo "Composer" instalar_composer || { pausar; return 1; }
    [[ "$DB_PASS" =~ ^[A-Za-z0-9]{16,}$ ]] || DB_PASS="$(senha_nova 16)"
    passo "Banco de dados" criar_banco || { pausar; return 1; }
    passo "Permissões" corrigir_permissoes || { pausar; return 1; }
    passo "Bibliotecas do sistema" compor || { pausar; return 1; }
    passo "Configuração" preparar_env || { pausar; return 1; }
    passo "Tabelas do banco" artisan migrate --force || { pausar; return 1; }
    passo "Dados da empresa" criar_configuracao_inicial "$NOME_EMPRESA" "$WHATSAPP_EMPRESA" "$INSTAGRAM_EMPRESA" || { pausar; return 1; }
    passo "Pasta de arquivos públicos" artisan storage:link --force || true
    passo "Endereço do site" configurar_nginx "$DOMINIO" || { pausar; return 1; }
    passo "Organizando o sistema" limpar_e_guardar_cache || { pausar; return 1; }
    passo "Tarefas automáticas" configurar_agendador || { pausar; return 1; }
    abrir_portas 80/tcp 443/tcp >>"$LOG" 2>&1
    # Por último: com o administrador criado, a instalação passa a contar como pronta.
    passo "Seu usuário administrador" criar_ou_atualizar_admin "$ADMIN_NAME" "$ADMIN_EMAIL" "$ADMIN_PASS" || { pausar; return 1; }

    local avisos=0
    if [ "${PROVYRA_SEM_SSL:-0}" != "1" ]; then
        ssl_com_aviso "$DOMINIO" "$ADMIN_EMAIL" || avisos=1
    fi

    if [[ "$COMPLETO" =~ ^[Ss] ]]; then
        . "$APP_DIR/instalador/complementos.sh"
        complementos_todos || avisos=1
    fi

    atualizar_menu_global

    local http
    http="$(curl -sk -o /dev/null -w '%{http_code}' --resolve "$DOMINIO:80:127.0.0.1" --resolve "$DOMINIO:443:127.0.0.1" -L "http://$DOMINIO/login" || true)"

    echo
    echo "=========================================="
    if [ "$http" != "200" ]; then
        echo "Terminou, mas o site respondeu ${http:-nada}. Veja: $APP_DIR/storage/logs"
        avisos=1
    elif [ "$avisos" -eq 1 ]; then
        echo "Sistema instalado, com avisos (veja acima)."
    else
        echo "TUDO PRONTO!"
    fi
    echo "=========================================="
    echo "Entre em:  $(ler_env APP_URL)/login"
    echo "E-mail:    $ADMIN_EMAIL"
    [ -f "$ACESSOS" ] && echo "Outras senhas criadas: $ACESSOS"
    echo "Menu:      sudo provyra"
    echo
    echo "Libere no firewall do provedor da VPS: TCP 80 e 443."
    [[ "$COMPLETO" =~ ^[Ss] ]] && echo "TR-069: TCP 7547.  VPN: UDP 51820, 500 e 4500; TCP 1194 e 4443."
    pausar
    [ "$http" = "200" ]
}

complementos_menu() {
    cabecalho
    verificar_projeto || { pausar; return; }
    [ -f "$APP_DIR/.env" ] || { echo "Instale o sistema primeiro (opção 1)."; pausar; return; }
    . "$APP_DIR/instalador/complementos.sh"
    DOMINIO="$(normalizar_dominio "$(ler_env APP_URL)")"

    echo "COMPLEMENTOS  (o que já existir não é alterado)"
    echo
    echo "1 - WhatsApp por QR Code"
    echo "2 - TR-069 (GenieACS)"
    echo "3 - VPN das RBs"
    echo "4 - Todos"
    echo "0 - Voltar"
    echo
    local op=""
    read -r -p "Opção: " op || return
    touch "$LOG" && chmod 600 "$LOG"
    case "$op" in
        1) complemento_whatsapp ;;
        2) complemento_tr069 ;;
        3) complemento_vpn ;;
        4) complementos_todos ;;
        *) return ;;
    esac
    pausar
}

# ---------------------------------------------------------------- atualizar / reparar

baixar_codigo() {
    git -C "$APP_DIR" reset --hard origin/main
}

atualizar() {
    cabecalho
    echo "ATUALIZAR SISTEMA"
    echo
    verificar_projeto || { pausar; return 1; }
    touch "$LOG" && chmod 600 "$LOG"

    passo "Procurando versão nova" git -C "$APP_DIR" fetch origin main || { pausar; return 1; }

    if [ "$(git -C "$APP_DIR" rev-list --count origin/main..HEAD)" -gt 0 ]; then
        echo
        echo "Esta máquina tem versões que ainda NÃO foram enviadas ao GitHub."
        echo "Atualizar apagaria esse trabalho, então parei. Envie primeiro (git push)."
        pausar
        return 1
    fi

    if [ -n "$(git -C "$APP_DIR" status --porcelain --untracked-files=no)" ]; then
        install -d -m 700 "$BACKUP_DIR"
        local copia="$BACKUP_DIR/mudancas_$(date +%Y%m%d_%H%M%S).patch"
        (umask 077; git -C "$APP_DIR" diff --binary HEAD >"$copia") || { echo "Não consegui guardar as mudanças locais."; pausar; return 1; }
        echo
        echo "Há arquivos mudados direto nesta máquina:"
        git -C "$APP_DIR" status --short --untracked-files=no | head -n 15
        echo "Uma cópia ficou em: $copia"
        local r=""
        read -r -p "Atualizar mesmo assim e perder essas mudanças? Digite SIM: " r || true
        [ "$r" = "SIM" ] || { echo "Cancelado. Nada mudou."; pausar; return 1; }
    fi

    passo "Backup do banco" fazer_backup || { echo "Sem backup eu não atualizo."; pausar; return 1; }
    echo "  Cópia: $ARQUIVO_BACKUP"

    local ok=1
    passo "Site em manutenção" artisan down --retry=60 || true
    { passo "Baixando arquivos novos" baixar_codigo &&
        passo "Permissões" corrigir_permissoes &&
        passo "Bibliotecas do sistema" compor &&
        passo "Limpando cache" artisan optimize:clear &&
        passo "Tabelas do banco" artisan migrate --force &&
        passo "Organizando o sistema" limpar_e_guardar_cache; } || ok=0
    passo "Tarefas automáticas" configurar_agendador || ok=0
    corrigir_permissoes
    systemctl reload "$PHP-fpm" >>"$LOG" 2>&1 || true
    passo "Site no ar de novo" artisan up || ok=0
    atualizar_menu_global

    echo
    if [ "$ok" -eq 1 ]; then
        echo "Atualização concluída."
    else
        echo "A atualização teve erro (veja acima). O backup está em: $ARQUIVO_BACKUP"
    fi
    pausar
    # O próprio menu pode ter mudado: reabre a versão nova
    [ "$AUTO" = "1" ] || exec "$MENU_GLOBAL"
}

reparar() {
    cabecalho
    echo "REPARAR SISTEMA"
    echo
    verificar_projeto || { pausar; return 1; }
    [ -f "$APP_DIR/.env" ] || { echo "Falta o arquivo .env. Use a opção 1 (Instalar)."; pausar; return 1; }
    touch "$LOG" && chmod 600 "$LOG"

    passo "Backup do banco" fazer_backup || echo "  (sem backup: não vou mexer nas tabelas)"
    passo "Permissões" corrigir_permissoes || true
    passo "Bibliotecas do sistema" compor || { pausar; return 1; }
    passo "Limpando cache" artisan optimize:clear || true
    if [ -f "${ARQUIVO_BACKUP:-/nao-existe}" ]; then
        passo "Tabelas do banco" artisan migrate --force || true
        passo "Dados da empresa" criar_configuracao_inicial || true
    fi
    [ -e "$APP_DIR/public/storage" ] || passo "Pasta de arquivos públicos" artisan storage:link || true
    passo "Tarefas automáticas" configurar_agendador || true
    passo "Organizando o sistema" limpar_e_guardar_cache || true
    corrigir_permissoes
    passo "Reiniciando PHP e servidor web" systemctl restart "$PHP-fpm" nginx || true
    atualizar_menu_global
    echo
    echo "Reparo concluído."
    pausar
}

# ---------------------------------------------------------------- demais opções

backup_banco() {
    cabecalho
    echo "BACKUP DO BANCO"
    echo
    verificar_projeto || { pausar; return 1; }
    if fazer_backup; then
        echo "Backup criado: $ARQUIVO_BACKUP"
        echo "A chave do sistema foi junto (arquivo .env). Guarde os dois em lugar seguro."
    else
        echo "Falha ao criar backup."
    fi
    pausar
}

restaurar_banco() {
    cabecalho
    echo "RESTAURAR BANCO"
    echo
    verificar_projeto || { pausar; return 1; }

    local lista=()
    mapfile -t lista < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.sql' -printf '%T@ %p\n' 2>/dev/null | sort -nr | cut -d' ' -f2-)
    if [ "${#lista[@]}" -eq 0 ]; then
        echo "Nenhum backup encontrado em $BACKUP_DIR."
        pausar
        return 1
    fi

    local i
    for i in "${!lista[@]}"; do echo "[$((i + 1))] $(basename "${lista[$i]}")"; done
    echo
    local numero="" confirma=""
    read -r -p "Número do backup: " numero || true
    if ! [[ "$numero" =~ ^[0-9]{1,4}$ ]] || [ "$((10#$numero))" -lt 1 ] || [ "$((10#$numero))" -gt "${#lista[@]}" ]; then
        echo "Opção inválida."
        pausar
        return 1
    fi

    local arquivo="${lista[$((10#$numero - 1))]}"
    echo
    echo "Isto troca TODOS os dados atuais pelos de: $(basename "$arquivo")"
    read -r -p "Digite RESTAURAR para confirmar: " confirma || true
    [ "$confirma" = "RESTAURAR" ] || { echo "Cancelado."; pausar; return 1; }

    fazer_backup || { echo "Não consegui guardar os dados atuais antes. Parei."; pausar; return 1; }
    echo "Os dados atuais ficaram guardados em: $ARQUIVO_BACKUP"

    if MYSQL_PWD="$(ler_env DB_PASSWORD)" "$(command -v mariadb || command -v mysql)" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" <"$arquivo"; then
        artisan migrate --force || true
        limpar_e_guardar_cache >/dev/null || true
        echo "Banco restaurado."
        # As senhas do banco só abrem com a chave (APP_KEY) da época do backup
        local env_antigo="${arquivo%.sql}.env" chave_antiga=""
        [ -f "$env_antigo" ] && chave_antiga="$(grep -m1 '^APP_KEY=' "$env_antigo" | cut -d= -f2- | tr -d "\"'\r")"
        if [ -z "$chave_antiga" ]; then
            echo "ATENÇÃO: não achei o .env deste backup. Se ele veio de outra máquina, as senhas dos MikroTik e PPPoE não vão abrir."
        elif [ "$chave_antiga" != "$(ler_env APP_KEY)" ]; then
            echo "ATENÇÃO: este backup usa outra chave (APP_KEY). Copie a linha APP_KEY de $env_antigo"
            echo "para $APP_DIR/.env e use a opção 6 (Reparar). Sem isso, as senhas dos MikroTik e PPPoE não abrem."
        fi
    else
        echo "Falha ao restaurar o banco."
    fi
    pausar
}

desinstalar() {
    cabecalho
    echo "DESINSTALAR PROVYRA 360"
    echo
    echo "Remove o site desta máquina. Antes eu guardo em $BACKUP_DIR:"
    echo "o banco, o .env e os arquivos enviados (certificados, notas, fotos)."
    echo "O banco, o WhatsApp, o TR-069 e a VPN não são removidos."
    echo
    local confirma="" copia
    read -r -p "Digite REMOVER para confirmar: " confirma || true
    [ "$confirma" = "REMOVER" ] || { echo "Cancelado."; pausar; return; }

    if [ -f "$APP_DIR/.env" ]; then
        fazer_backup || { echo "Não consegui fazer o backup. Nada foi removido."; pausar; return 1; }
        copia="$BACKUP_DIR/arquivos_$(date +%Y%m%d_%H%M%S).tar.gz"
        (umask 077; tar -czf "$copia" -C "$APP_DIR" .env storage/app) || { echo "Não consegui guardar os arquivos. Nada foi removido."; pausar; return 1; }
        echo "Guardado: $ARQUIVO_BACKUP"
        echo "Guardado: $copia"
    fi

    rm -f "$CRON_ARQ" "$NGINX_LINK" "$NGINX_SITE"
    if crontab -l 2>/dev/null | grep -qE 'artisan[[:space:]]+schedule:run'; then
        crontab -l 2>/dev/null | grep -vE 'artisan[[:space:]]+schedule:run' | crontab -
    fi
    # Uma tarefa automática ainda em andamento pode recriar arquivos: insiste algumas vezes
    local i
    for i in 1 2 3 4 5; do
        rm -rf "$APP_DIR" 2>/dev/null
        [ -e "$APP_DIR" ] || break
        sleep 3
    done
    [ -e "$APP_DIR" ] && echo "Atenção: sobraram arquivos em $APP_DIR."
    rm -f "$MENU_GLOBAL"
    nginx -t >/dev/null 2>&1 && systemctl reload nginx
    echo
    echo "Provyra ISP removido."
    exit 0
}

situacao() {
    printf '  %-28s %s\n' "$1" "$(systemctl is-active "$2" 2>/dev/null || true)"
}

status_sistema() {
    cabecalho
    echo "STATUS DO SISTEMA"
    echo
    [ -f "$APP_DIR/artisan" ] && echo "  Sistema: $(git -C "$APP_DIR" log -1 --format=%s 2>/dev/null)"
    echo "  Endereço: $(ler_env APP_URL)"
    echo
    situacao "Servidor web (nginx)" nginx
    situacao "Banco (MariaDB)" mariadb
    situacao "PHP $PHPV" "$PHP-fpm"
    situacao "Tarefas automáticas (cron)" cron
    [ -f "$CRON_ARQ" ] || echo "  ATENÇÃO: agendador não configurado (use a opção 6)."
    if crontab -l 2>/dev/null | grep -qE 'artisan[[:space:]]+schedule:run' && [ -f "$CRON_ARQ" ]; then
        echo "  ATENÇÃO: há DOIS agendadores (use a opção 6)."
    fi
    echo
    echo "Complementos:"
    if command -v docker >/dev/null 2>&1 && [ -f /opt/evolution/docker-compose.yml ]; then
        printf '  %-28s %s\n' "WhatsApp (Evolution)" "$(docker inspect -f '{{.State.Status}}' evolution_api 2>/dev/null || echo parado)"
    else
        echo "  WhatsApp: não instalado"
    fi
    if [ -f /opt/genieacs/genieacs.env ]; then situacao "TR-069 (GenieACS)" genieacs-cwmp; else echo "  TR-069: não instalado"; fi
    if [ -f /etc/wireguard/provyra-base.conf ]; then
        situacao "VPN WireGuard" wg-quick@wg0
        situacao "VPN OpenVPN" openvpn-server@provyra
        situacao "VPN L2TP/SSTP" accel-ppp
    else
        echo "  VPN: não instalada"
    fi
    echo
    echo "Disco:   $(df -h / | awk 'END{print $4" livres de "$2}')"
    echo "Memória: $(free -m | awk '/^Mem/{print $7" MB livres de "$2" MB"}')"
    pausar
}

criar_admin() {
    cabecalho
    echo "CRIAR / ATUALIZAR ADMINISTRADOR"
    echo
    verificar_projeto || { pausar; return 1; }
    local nome="" email="" senha=""
    read -r -p "Nome: " nome || true
    read -r -p "E-mail: " email || true
    read -r -s -p "Senha (8 ou mais): " senha || true
    echo
    if [ -z "$nome" ] || [[ "$email" != *@*.* ]] || [ "${#senha}" -lt 8 ]; then
        echo "Preencha nome, e-mail válido e senha com 8 ou mais."
    elif criar_ou_atualizar_admin "$nome" "$email" "$senha"; then
        echo "Administrador criado/atualizado."
    else
        echo "Falha ao criar administrador."
    fi
    pausar
}

ssl_menu() {
    cabecalho
    echo "SSL / HTTPS"
    echo
    verificar_projeto || { pausar; return 1; }
    local dominio email="" op=""
    dominio="$(normalizar_dominio "$(ler_env APP_URL)")"
    echo "Domínio: $dominio"
    echo
    echo "1 - Ativar HTTPS"
    echo "2 - Renovar agora"
    echo "3 - Testar renovação"
    echo "0 - Voltar"
    echo
    read -r -p "Opção: " op || return
    case "$op" in
        1)
            touch "$LOG" && chmod 600 "$LOG"
            read -r -p "Seu e-mail (avisos do certificado): " email || true
            [ -n "$email" ] && ssl_com_aviso "$dominio" "$email" && echo "Pronto: https://$dominio"
            ;;
        2) certbot renew ;;
        3) certbot renew --dry-run ;;
        *) return ;;
    esac
    pausar
}

# ---------------------------------------------------------------- entrada

case "${1:-}" in
    instalar) instalar; r=$?; [ "$AUTO" = "1" ] && exit $r ;;
    atualizar) atualizar; exit $? ;;
    status) AUTO=1; status_sistema; exit 0 ;;
    backup) AUTO=1; backup_banco; exit 0 ;;
    "") ;;
    *) echo "Uso: sudo provyra [instalar|atualizar|status|backup]"; exit 1 ;;
esac

while true; do
    cabecalho
    echo "1  - Instalar Provyra ISP (tudo automático)"
    echo "2  - Atualizar sistema"
    echo "3  - Baixar/atualizar layout (igual à opção 2)"
    echo "4  - Backup do banco"
    echo "5  - Desinstalar"
    echo "6  - Reparar"
    echo "7  - Status"
    echo "8  - Criar administrador"
    echo "9  - Restaurar banco"
    echo "10 - SSL / HTTPS"
    echo "11 - Complementos (WhatsApp, TR-069, VPN)"
    echo "0  - Sair"
    echo

    # Sem teclado (fim da entrada), sai em vez de repetir para sempre
    read -r -p "Escolha uma opção: " OPCAO || exit 0

    case "$OPCAO" in
        1) instalar ;;
        2 | 3) atualizar ;;
        4) backup_banco ;;
        5) desinstalar ;;
        6) reparar ;;
        7) status_sistema ;;
        8) criar_admin ;;
        9) restaurar_banco ;;
        10) ssl_menu ;;
        11) complementos_menu ;;
        0) echo "Até logo."; exit 0 ;;
        *) echo "Opção inválida."; sleep 1 ;;
    esac
done
