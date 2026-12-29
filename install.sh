#!/usr/bin/env bash
# Provyra ISP - instalador. Uso:
#   curl -fsSL https://raw.githubusercontent.com/luciano18181998/Provyra-ISP/main/install.sh | sudo bash
set -euo pipefail

REPO="${PROVYRA_REPO:-https://github.com/luciano18181998/Provyra-ISP.git}"
APP_DIR="/var/www/provyra"
MENU_GLOBAL="/usr/local/bin/provyra"

# Tudo dentro de uma função: com "curl | bash" o script só começa depois de baixado inteiro.
principal() {
    if [ "$(id -u)" -ne 0 ]; then
        echo "Execute como root ou usando sudo."
        exit 1
    fi

    echo "=========================================="
    echo "         Provyra ISP - Instalador"
    echo "=========================================="
    echo

    cd /
    local novo=0

    if [ -f "$APP_DIR/.env" ]; then
        # Sistema já em uso: não mexe nos arquivos. Quem atualiza (com backup) é a opção 2 do menu.
        echo "O Provyra ISP já está nesta máquina. Abrindo o menu (para atualizar, use a opção 2)."
    else
        novo=1
        echo "Preparando o servidor..."
        export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
        apt-get -o DPkg::Lock::Timeout=300 update -qq
        apt-get -o DPkg::Lock::Timeout=300 install -y -qq git curl ca-certificates sudo >/dev/null

        if ! git config --global --get-all safe.directory 2>/dev/null | grep -qx "$APP_DIR"; then
            git config --global --add safe.directory "$APP_DIR"
        fi

        mkdir -p /var/www
        if [ -d "$APP_DIR/.git" ]; then
            git -C "$APP_DIR" pull --ff-only origin main || echo "Aviso: não consegui baixar a versão mais nova; vou usar a que já está aqui."
        elif [ -e "$APP_DIR" ]; then
            echo "ERRO: a pasta $APP_DIR já existe e não é do Provyra ISP."
            echo "Renomeie essa pasta e rode de novo."
            exit 1
        else
            echo "Baixando o Provyra ISP..."
            git clone -q "$REPO" "$APP_DIR"
        fi
    fi

    if [ ! -f "$APP_DIR/menu.sh" ]; then
        echo "ERRO: $APP_DIR/menu.sh não foi encontrado."
        exit 1
    fi

    install -m 755 "$APP_DIR/menu.sh" "$MENU_GLOBAL"

    local acao=""
    [ "$novo" -eq 1 ] && acao="instalar"

    # Com "curl | bash" o teclado não está na entrada padrão: pega do terminal.
    if [ -t 0 ] || [ "${PROVYRA_AUTO:-0}" = "1" ]; then
        exec "$MENU_GLOBAL" $acao
    elif (exec </dev/tty) 2>/dev/null; then
        exec "$MENU_GLOBAL" $acao </dev/tty
    fi

    echo "Pronto. Agora rode:  sudo provyra $acao"
}

principal "$@"
