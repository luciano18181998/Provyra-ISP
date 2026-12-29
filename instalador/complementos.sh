# Provyra ISP - complementos: WhatsApp (Evolution API), TR-069 (GenieACS) e VPN das RBs.
# Carregado pelo menu.sh. Cada um só instala se ainda não existir; nunca mexe no que já está rodando.

MODELOS="$APP_DIR/instalador"

complementos_todos() {
    local r=0
    complemento_whatsapp || r=1
    complemento_tr069 || r=1
    complemento_vpn || r=1
    return $r
}

esperar_http() { # URL segundos: espera responder qualquer código HTTP
    local fim=$((SECONDS + $2))
    while [ $SECONDS -lt $fim ]; do
        [ "$(curl -s -o /dev/null -m 5 -w '%{http_code}' "$1")" != "000" ] && return 0
        sleep 3
    done
    echo "Sem resposta de $1"
    return 1
}

# ---------------------------------------------------------------- WhatsApp

wa_docker() {
    if ! command -v docker >/dev/null 2>&1; then
        . /etc/os-release
        install -d -m 755 /etc/apt/keyrings
        curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc || return 1
        chmod 644 /etc/apt/keyrings/docker.asc
        echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $VERSION_CODENAME stable" >/etc/apt/sources.list.d/docker.list
        apt-get -o DPkg::Lock::Timeout=300 update || return 1
        apt_instalar docker-ce docker-ce-cli containerd.io docker-compose-plugin || return 1
    fi
    systemctl enable --now docker && docker compose version
}

wa_arquivos() {
    local chave senha
    chave="$(senha_nova 24)"
    senha="$(senha_nova 16)"
    install -d -m 700 /opt/evolution
    install -m 600 "$MODELOS/evolution/docker-compose.yml" /opt/evolution/docker-compose.yml || return 1
    (umask 077; cat >/opt/evolution/.env <<ENV
DOMINIO=$DOMINIO
POSTGRES_USER=evolution
POSTGRES_DB=evolution
POSTGRES_PASSWORD=$senha
AUTHENTICATION_API_KEY=$chave
AUTHENTICATION_EXPOSE_IN_FETCH_INSTANCES=false
SERVER_NAME=evolution
SERVER_TYPE=http
SERVER_PORT=8080
SERVER_URL=http://127.0.0.1:8080
TELEMETRY_ENABLED=false
CORS_ORIGIN=*
LOG_LEVEL=ERROR,WARN,INFO
DEL_INSTANCE=false
LANGUAGE=pt-BR
DATABASE_PROVIDER=postgresql
DATABASE_CONNECTION_URI=postgresql://evolution:$senha@postgres:5432/evolution?schema=public
DATABASE_CONNECTION_CLIENT_NAME=evolution_exchange
DATABASE_SAVE_DATA_INSTANCE=true
DATABASE_SAVE_DATA_NEW_MESSAGE=true
DATABASE_SAVE_MESSAGE_UPDATE=true
DATABASE_SAVE_DATA_CONTACTS=true
DATABASE_SAVE_DATA_CHATS=true
DATABASE_SAVE_DATA_LABELS=true
DATABASE_SAVE_DATA_HISTORIC=false
CACHE_REDIS_ENABLED=false
CACHE_LOCAL_ENABLED=true
RABBITMQ_ENABLED=false
SQS_ENABLED=false
WEBSOCKET_ENABLED=false
WEBHOOK_GLOBAL_ENABLED=false
S3_ENABLED=false
CONFIG_SESSION_PHONE_CLIENT=Provyra-ISP
CONFIG_SESSION_PHONE_NAME=Chrome
QRCODE_LIMIT=30
ENV
    )
}

wa_subir() {
    (cd /opt/evolution && docker compose up -d) && esperar_http http://127.0.0.1:8080/ 180
}

# Só preenche se o WhatsApp ainda estiver desligado e sem endereço. Os envios continuam desligados.
wa_no_site() {
    export PROVYRA_WA_CHAVE
    PROVYRA_WA_CHAVE="$(grep -E '^AUTHENTICATION_API_KEY=' /opt/evolution/.env | cut -d= -f2-)"
    php_no_sistema '
        $c = App\Models\WhatsappConfiguracao::atual();
        if ($c->provedor === "desligado" && !$c->credencial("evolution_url")) {
            $c->update(["provedor" => "qrcode", "credenciais" => array_merge($c->credenciais ?? [], [
                "evolution_url" => "http://127.0.0.1:8080", "evolution_apikey" => getenv("PROVYRA_WA_CHAVE")])]);
        }' PROVYRA_WA_CHAVE
    local r=$?
    unset PROVYRA_WA_CHAVE
    return $r
}

complemento_whatsapp() {
    echo
    echo "WhatsApp por QR Code"
    if [ -f /opt/evolution/.env ] && docker inspect evolution_api >/dev/null 2>&1; then
        echo "  Já está instalado. Não mexi."
        return 0
    fi
    passo "Docker" wa_docker || return 1
    [ -f /opt/evolution/.env ] || passo "Configuração" wa_arquivos || return 1
    passo "Baixando e ligando" wa_subir || return 1
    passo "Ligando ao site" wa_no_site || return 1
    echo "  Falta só ler o QR Code: no site, WhatsApp → Configurar."
}

# ---------------------------------------------------------------- TR-069

tr_programas() {
    . /etc/os-release
    install -d -m 755 /etc/apt/keyrings
    if ! command -v mongod >/dev/null 2>&1; then
        curl -fsSL https://www.mongodb.org/static/pgp/server-8.0.asc -o /etc/apt/keyrings/mongodb-8.0.asc || return 1
        chmod 644 /etc/apt/keyrings/mongodb-8.0.asc
        echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/mongodb-8.0.asc] https://repo.mongodb.org/apt/ubuntu $VERSION_CODENAME/mongodb-org/8.0 multiverse" >/etc/apt/sources.list.d/mongodb-org-8.0.list
    fi
    if ! command -v node >/dev/null 2>&1; then
        curl -fsSL https://deb.nodesource.com/gpgkey/nodesource.gpg.key -o /etc/apt/keyrings/nodesource.asc || return 1
        chmod 644 /etc/apt/keyrings/nodesource.asc
        echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/nodesource.asc] https://deb.nodesource.com/node_24.x nodistro main" >/etc/apt/sources.list.d/nodesource.list
    fi
    apt-get -o DPkg::Lock::Timeout=300 update || return 1
    apt_instalar mongodb-org nodejs || return 1
    # Banco pequeno: limita a memória do Mongo a 256 MB de cache
    if ! grep -q cacheSizeGB /etc/mongod.conf; then
        sed -i 's|^\( *\)dbPath:.*|&\n\1wiredTiger:\n\1  engineConfig:\n\1    cacheSizeGB: 0.25|' /etc/mongod.conf
    fi
    systemctl enable --now mongod
}

tr_genieacs() {
    id genieacs >/dev/null 2>&1 || useradd --system --no-create-home --user-group --shell /usr/sbin/nologin genieacs
    install -d -m 750 -o genieacs -g genieacs /opt/genieacs /opt/genieacs/ext /var/log/genieacs
    (cd /opt/genieacs && npm install --no-audit --no-fund --omit=dev genieacs@1.2.16) || return 1
    chown -R genieacs:genieacs /opt/genieacs

    cat >/etc/logrotate.d/genieacs <<'ROT'
/var/log/genieacs/*.log /var/log/genieacs/*.yaml {
    daily
    rotate 14
    compress
    delaycompress
    missingok
    notifempty
    copytruncate
}
ROT

    # Só a porta das ONTs (7547) fica aberta para fora; o resto atende apenas esta máquina.
    (umask 077; cat >/opt/genieacs/genieacs.env <<ENV
GENIEACS_CWMP_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-cwmp-access.log
GENIEACS_NBI_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-nbi-access.log
GENIEACS_FS_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-fs-access.log
GENIEACS_UI_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-ui-access.log
GENIEACS_DEBUG_FILE=/var/log/genieacs/genieacs-debug.yaml
GENIEACS_EXT_DIR=/opt/genieacs/ext
GENIEACS_MONGODB_CONNECTION_URL=mongodb://127.0.0.1:27017/genieacs
NODE_OPTIONS=--enable-source-maps
GENIEACS_CWMP_INTERFACE=0.0.0.0
GENIEACS_CWMP_PORT=7547
GENIEACS_CWMP_WORKER_PROCESSES=1
GENIEACS_NBI_INTERFACE=127.0.0.1
GENIEACS_NBI_PORT=7557
GENIEACS_NBI_WORKER_PROCESSES=1
GENIEACS_FS_INTERFACE=127.0.0.1
GENIEACS_FS_PORT=7567
GENIEACS_FS_WORKER_PROCESSES=1
GENIEACS_UI_INTERFACE=127.0.0.1
GENIEACS_UI_PORT=3000
GENIEACS_UI_WORKER_PROCESSES=1
GENIEACS_UI_JWT_SECRET=$(senha_nova 32)
ENV
    )
    chown genieacs:genieacs /opt/genieacs/genieacs.env
}

# Senhas e regra de leitura entram ANTES de abrir a porta das ONTs.
tr_regras() {
    local usuario="ont" senha cr_usuario="acs" cr_senha
    senha="$(senha_nova 10)"
    cr_senha="$(senha_nova 10)"

    local fim=$((SECONDS + 60))
    until mongosh --quiet --eval 'db.runCommand({ping:1}).ok' >/dev/null 2>&1; do
        [ $SECONDS -lt $fim ] || { echo "MongoDB não respondeu"; return 1; }
        sleep 2
    done

    local js
    js="$(mktemp)"
    chmod 600 "$js"
    REGRA="$MODELOS/genieacs/provyra-atualizar.js" U="$usuario" S="$senha" CU="$cr_usuario" CS="$cr_senha" python3 - >"$js" <<'PY'
import json, os
e = os.environ
regra = open(e["REGRA"], encoding="utf-8").read().replace("__CR_USUARIO__", e["CU"]).replace("__CR_SENHA__", e["CS"])
def config(k, u, s):
    return f'db.config.replaceOne({{_id:{json.dumps(k)}}},{{value:{json.dumps(f"AUTH({json.dumps(u)}, {json.dumps(s)})")}}},{{upsert:true}});'
print(config("cwmp.auth", e["U"], e["S"]))
print(config("cwmp.connectionRequestAuth", e["CU"], e["CS"]))
print(f'db.provisions.replaceOne({{_id:"provyra-atualizar"}},{{script:{json.dumps(regra)}}},{{upsert:true}});')
print('db.presets.replaceOne({_id:"provyra-atualizar"},{weight:0,channel:"provyra",events:{},precondition:"",configurations:[{type:"provision",name:"provyra-atualizar",args:null}]},{upsert:true});')
PY
    mongosh --quiet mongodb://127.0.0.1:27017/genieacs --file "$js"
    local r=$?
    rm -f "$js"
    [ $r -eq 0 ] || return $r

    ACS_USUARIO="$usuario"
    ACS_SENHA="$senha"
    anotar_acesso "TR-069 (colocar na ONT): http://$DOMINIO:7547   usuário: $usuario   senha: $senha"
}

tr_ligar() {
    local s
    for s in cwmp nbi fs ui; do
        cat >"/etc/systemd/system/genieacs-$s.service" <<UNIT
[Unit]
Description=GenieACS $s
After=network.target mongod.service
Requires=mongod.service

[Service]
User=genieacs
Group=genieacs
EnvironmentFile=/opt/genieacs/genieacs.env
ExecStart=/opt/genieacs/node_modules/.bin/genieacs-$s
Restart=on-failure
RestartSec=5
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full
ProtectHome=true

[Install]
WantedBy=multi-user.target
UNIT
    done
    systemctl daemon-reload
    systemctl enable --now genieacs-cwmp genieacs-nbi genieacs-fs genieacs-ui || return 1
    esperar_http http://127.0.0.1:7557/devices/ 60 && esperar_http http://127.0.0.1:7547/ 60
}

tr_no_site() {
    export PROVYRA_ACS="http://$DOMINIO:7547" PROVYRA_ACS_U="$ACS_USUARIO" PROVYRA_ACS_S="$ACS_SENHA"
    php_no_sistema '
        $c = App\Models\Tr069Configuracao::atual();
        if (!$c->nbi_url) {
            $c->update(["ativo" => true, "nbi_url" => "http://127.0.0.1:7557", "acs_url" => getenv("PROVYRA_ACS")]);
        }
        // Aparece em Configuração → TR-069, com botão de copiar
        $c->update(["credenciais" => array_merge($c->credenciais ?? [], [
            "acs_usuario" => getenv("PROVYRA_ACS_U"), "acs_senha" => getenv("PROVYRA_ACS_S")])]);' PROVYRA_ACS PROVYRA_ACS_U PROVYRA_ACS_S
    local r=$?
    unset PROVYRA_ACS_U PROVYRA_ACS_S
    return $r
}

complemento_tr069() {
    echo
    echo "TR-069 (GenieACS)"
    if [ -f /etc/systemd/system/genieacs-cwmp.service ] && [ ! -f /opt/genieacs/.incompleto ]; then
        echo "  Já está instalado. Não mexi."
        return 0
    fi
    if ! grep -qw avx /proc/cpuinfo; then
        echo "  Pulei: o processador desta VPS não tem AVX, que o MongoDB exige."
        echo "  Peça ao provedor da VPS para ligar (CPU \"host\") e use a opção 11."
        return 1
    fi
    mkdir -p /opt/genieacs && touch /opt/genieacs/.incompleto
    passo "MongoDB e Node.js" tr_programas || return 1
    passo "GenieACS" tr_genieacs || return 1
    passo "Senhas e regras de leitura" tr_regras || return 1
    passo "Ligando" tr_ligar || return 1
    passo "Ligando ao site" tr_no_site || return 1
    rm -f /opt/genieacs/.incompleto
    abrir_portas 7547/tcp >>"$LOG" 2>&1
}

# ---------------------------------------------------------------- VPN das RBs

vpn_programas() {
    apt_instalar wireguard-tools openvpn strongswan strongswan-starter iptables openssl git \
        build-essential cmake libssl-dev libpcre2-dev
}

# L2TP e SSTP: o Ubuntu não tem o accel-ppp pronto; compila sempre a mesma versão testada.
vpn_accel() {
    command -v accel-pppd >/dev/null 2>&1 && return 0
    local versao="d80cdc61e82f7beb578f6c8232644f508ec95bb5" src=/usr/local/src/accel-ppp
    [ -d "$src/.git" ] || git clone -q https://github.com/accel-ppp/accel-ppp.git "$src" || return 1
    git -C "$src" checkout -q "$versao" || return 1
    cmake -S "$src" -B "$src/build" -DCMAKE_INSTALL_PREFIX=/usr -DCMAKE_BUILD_TYPE=Release -DKDIR=/nonexistent \
        -DBUILD_IPOE_DRIVER=FALSE -DBUILD_VLAN_MON_DRIVER=FALSE -DRADIUS=FALSE -DSHAPER=FALSE \
        -DLUA=FALSE -DLOG_PGSQL=FALSE || return 1
    make -C "$src/build" -j"$(nproc)" && make -C "$src/build" install && ldconfig
}

vpn_chaves() {
    local d=/etc/provyra-vpn ip san
    install -d -m 700 "$d" /etc/wireguard
    install -d -m 700 /var/lib/provyra-wg /var/lib/provyra-wg/rotas-ppp
    install -d -m 755 /var/lib/provyra-wg/ccd
    (
        umask 077
        touch /var/lib/provyra-wg/{peers.conf,rotas,chap-secrets,ovpn-users}
        ip="$(ip -4 route get 1.1.1.1 2>/dev/null | grep -oP 'src \K\S+' || true)"
        san="DNS:$DOMINIO${ip:+,IP:$ip}"
        [ -f $d/ca.key ] || openssl req -x509 -newkey rsa:2048 -nodes -sha256 -days 3650 -subj "/CN=Provyra VPN CA" -keyout $d/ca.key -out $d/ca.crt
        if [ ! -f $d/servidor.crt ]; then
            openssl req -newkey rsa:2048 -nodes -subj "/CN=$DOMINIO" -keyout $d/servidor.key -out $d/servidor.csr
            printf 'subjectAltName=%s\nextendedKeyUsage=serverAuth\nkeyUsage=digitalSignature,keyEncipherment\n' "$san" >$d/ext
            openssl x509 -req -in $d/servidor.csr -CA $d/ca.crt -CAkey $d/ca.key -CAcreateserial -days 3650 -sha256 -extfile $d/ext -out $d/servidor.crt
            rm -f $d/servidor.csr $d/ext
        fi
        # Grupo padrão de 2048 bits (RFC 7919): dispensa minutos gerando um novo
        [ -f $d/dh.pem ] || openssl genpkey -genparam -algorithm DH -pkeyopt group:ffdhe2048 -out $d/dh.pem
        [ -f $d/ipsec.psk ] || senha_nova 16 >$d/ipsec.psk
        [ -s /etc/wireguard/wg.key ] || wg genkey >/etc/wireguard/wg.key
    )
    local f
    for f in $d/ca.crt $d/ca.key $d/servidor.crt $d/servidor.key $d/dh.pem $d/ipsec.psk /etc/wireguard/wg.key; do
        [ -s "$f" ] || { echo "Não foi criado: $f"; return 1; }
    done
}

vpn_arquivos() {
    local m="$MODELOS/vpn" base
    install -m 755 -o root -g root "$m/provyra-wg" "$m/provyra-vpn-up" "$m/provyra-ovpn-auth" /usr/local/sbin/ || return 1
    install -m 644 "$m/accel-ppp.conf" /etc/accel-ppp.conf
    install -m 644 "$m/accel-ppp.service" /etc/systemd/system/accel-ppp.service
    install -d -m 755 /var/log/accel-ppp /etc/openvpn/server /etc/systemd/system/openvpn-server@provyra.service.d
    install -m 644 "$m/openvpn-provyra.conf" /etc/openvpn/server/provyra.conf
    printf '[Service]\nRuntimeDirectory=openvpn-provyra\nRuntimeDirectoryMode=0700\n' >/etc/systemd/system/openvpn-server@provyra.service.d/provyra.conf

    [ -f /etc/ipsec.conf ] && cp -n /etc/ipsec.conf /etc/ipsec.conf.original
    install -m 644 "$m/ipsec.conf" /etc/ipsec.conf
    [ -f /etc/ipsec.secrets ] && cp -np /etc/ipsec.secrets /etc/ipsec.secrets.original
    (umask 077; echo "%any %any : PSK \"$(cat /etc/provyra-vpn/ipsec.psk)\"" >/etc/ipsec.secrets.novo) && mv -f /etc/ipsec.secrets.novo /etc/ipsec.secrets

    # O site só pode chamar estes três comandos como root
    echo 'www-data ALL=(root) NOPASSWD: /usr/local/sbin/provyra-wg info, /usr/local/sbin/provyra-wg status, /usr/local/sbin/provyra-wg sync' >/etc/sudoers.d/provyra-wg
    chmod 440 /etc/sudoers.d/provyra-wg
    visudo -cf /etc/sudoers.d/provyra-wg || { rm -f /etc/sudoers.d/provyra-wg; return 1; }

    base="$(printf '[Interface]\nAddress = 10.255.0.1/24\nListenPort = 51820\nPrivateKey = %s\n' "$(cat /etc/wireguard/wg.key)")"
    (umask 077
        printf '%s\nPostUp = /usr/local/sbin/provyra-wg boot\n' "$base" >/etc/wireguard/wg0.conf
        printf '%s\n' "$base" >/etc/wireguard/provyra-base.conf)
    rm -f /etc/wireguard/wg.key
}

vpn_ligar() {
    systemctl daemon-reload
    systemctl enable wg-quick@wg0 openvpn-server@provyra strongswan-starter accel-ppp || return 1
    systemctl restart wg-quick@wg0 && systemctl restart openvpn-server@provyra &&
        systemctl restart strongswan-starter && systemctl restart accel-ppp || return 1
    sleep 3
    local s
    for s in wg-quick@wg0 openvpn-server@provyra strongswan-starter accel-ppp; do
        systemctl is-active "$s" || { echo "$s não ficou ligado"; return 1; }
    done
    sudo -u www-data sudo -n /usr/local/sbin/provyra-wg info | grep -q chave_publica || return 1
    artisan cache:clear
}

complemento_vpn() {
    echo
    echo "VPN das RBs (WireGuard, OpenVPN, L2TP e SSTP)"
    # O arquivo .incompleto marca uma instalação que parou no meio: essa pode recomeçar.
    if [ -f /etc/wireguard/provyra-base.conf ] && [ ! -f /etc/provyra-vpn/.incompleto ]; then
        echo "  Já está instalada. Não mexi."
        return 0
    fi
    if [ -f /etc/wireguard/wg0.conf ] && [ ! -f /etc/provyra-vpn/.incompleto ]; then
        echo "  Pulei: esta máquina já tem outra VPN WireGuard (wg0)."
        return 1
    fi
    install -d -m 700 /etc/provyra-vpn && touch /etc/provyra-vpn/.incompleto
    passo "Programas" vpn_programas || return 1
    passo "L2TP e SSTP (compilando, demora um pouco)" vpn_accel || return 1
    passo "Chaves" vpn_chaves || return 1
    passo "Configuração" vpn_arquivos || return 1
    passo "Ligando" vpn_ligar || return 1
    rm -f /etc/provyra-vpn/.incompleto
    abrir_portas 51820/udp 500/udp 4500/udp 1194/tcp 4443/tcp >>"$LOG" 2>&1
    echo "  No site: MikroTiks → VPN gera o script para colar na RB."
}
