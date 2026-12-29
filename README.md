# 🌐 Provyra ISP

**Plataforma completa para gerenciamento de provedores de internet (ISP).**

O **Provyra ISP** foi desenvolvido para centralizar a administração de provedores de internet em uma única plataforma, integrando clientes, planos, financeiro, equipamentos de rede, mapas, monitoramento e notificações.

---

## 🚀 Instalação Automática

O **Provyra ISP** possui instalador automático para facilitar a instalação e manutenção em servidores VPS.

### 🐧 Sistemas suportados

O instalador foi desenvolvido inicialmente para:

* Ubuntu Server 22.04 LTS
* Ubuntu Server 24.04 LTS
* VPS ou servidor dedicado
* Arquitetura 64 bits

> Recomendamos utilizar uma instalação limpa do Ubuntu Server.

### ⚡ Instalação com um único comando

Entre na VPS como `root` ou com um usuário que tenha permissão `sudo`.

Execute:

```bash
curl -fsSL https://raw.githubusercontent.com/luciano18181998/Provyra-ISP/main/install.sh | sudo bash
```

O instalador faz poucas perguntas no começo (domínio, empresa, seu nome, e-mail e senha) e depois segue sozinho, de 10 a 30 minutos.

**Antes de começar:** aponte o domínio para o IP da VPS e libere as portas TCP 80 e 443 no painel do provedor.

### 📦 O que é instalado

| Parte | O que entra |
|---|---|
| Sistema | Nginx, MariaDB, PHP 8.3 (com SNMP para as OLTs), Composer, tabelas do banco, administrador, tarefas automáticas e HTTPS |
| WhatsApp | Docker e Evolution API, já ligados ao site (falta só ler o QR Code) |
| TR-069 | MongoDB, Node.js e GenieACS, já ligados ao site |
| VPN das RBs | WireGuard, OpenVPN, L2TP/IPsec e SSTP |

WhatsApp, TR-069 e VPN são opcionais: responda `n` na pergunta e instale depois pela opção 11.

**Servidor recomendado:** Ubuntu limpo, 2 processadores, 4 GB de memória e 40 GB de disco. O TR-069 precisa de processador com AVX.

As senhas criadas ficam em `/root/provyra-acessos.txt` e o registro da instalação em `/var/log/provyra-instalacao.log`.

### 🔌 Portas

| Uso | Portas |
|---|---|
| Site | TCP 80 e 443 |
| TR-069 | TCP 7547 |
| VPN | UDP 51820, 500 e 4500; TCP 1194 e 4443 |

### 🛠️ Gerenciador

```bash
sudo provyra
```

```text
1  - Instalar Provyra ISP (tudo automático)
2  - Atualizar sistema
3  - Baixar/atualizar layout (igual à opção 2)
4  - Backup do banco
5  - Desinstalar
6  - Reparar
7  - Status
8  - Criar administrador
9  - Restaurar banco
10 - SSL / HTTPS
11 - Complementos (WhatsApp, TR-069, VPN)
0  - Sair
```

* **Atualizar** faz backup do banco antes e para se houver trabalho nesta máquina que não foi enviado ao GitHub.
* **Backup** guarda o banco e o arquivo `.env` em `/var/backups/provyra`. Os dois são necessários: a chave do `.env` abre as senhas guardadas no banco. Copie-os também para fora do servidor.
* **Senhas** dos MikroTik e dos PPPoE ficam criptografadas no banco. Nunca troque nem perca a `APP_KEY` do `.env`: sem ela, essas senhas não abrem mais.
* O certificado HTTPS se renova sozinho.

---

## 🚀 Principais Recursos

### 👥 Clientes e planos

* Cadastro com CPF/CNPJ, endereço, região, plano e vencimento
* Área do Cliente: boletos, notas fiscais, situação da internet, desbloqueio de confiança e, se você liberar, troca do nome e da senha do Wi-Fi
* Usuários da equipe com níveis de acesso
* Tema claro e escuro, e uso como aplicativo no celular

### 💳 Bancos e cobrança

| Banco | Boleto | Pix no boleto | Situação |
|---|---|---|---|
| **Asaas** | ✅ | ✅ | Em uso real |
| **Sicoob** | ✅ | ✅ | Em uso real |
| **Itaú** | ✅ | ✅ | Pronto, ainda não testado com conta real |
| **Bradesco** | ✅ | ✅ | Pronto, ainda não testado com conta real |

* Ligue um ou mais bancos ao mesmo tempo, em **Bancos / APIs**
* Carnês, boletos avulsos e mensalidades em dinheiro
* **Multa, juros e padrões** definidos em um lugar só, para todos os bancos
* Conferência automática dos pagamentos
* Criação automática de carnês e avisos de vencimento (você escolhe se liga)

> Para Sicoob, Itaú e Bradesco é preciso ter conta PJ, acesso à API liberado pelo banco e certificado digital.

### 🧾 Nota Fiscal (NFCom modelo 62)

* Emissão da nota de comunicação direto na SEFAZ, com certificado A1
* Emissão automática quando o cliente paga
* PDF e XML enviados ao cliente por e-mail ou WhatsApp
* Arquivos do mês para a contabilidade
* Ambiente de teste (homologação) e de produção
* Pode ser desligada por quem ainda não tem CNPJ

> Funciona nos estados atendidos pela **SEFAZ Virtual do RS (SVRS)**. Confirme com o seu contador se é o caso do seu estado e quais impostos usar.

### 🚫 Bloqueio automático

* Bloqueia quem está em atraso, trocando o plano do cliente na MikroTik
* Libera sozinho quando o pagamento é confirmado
* Desbloqueio de confiança por alguns dias
* Página de bloqueio que você edita no painel

### 📡 MikroTik / RouterOS

* Criação e edição de PPPoE direto na RB
* Quem está online, atualizado sozinho
* Backup e restauração dos usuários PPPoE
* VPN entre a VPS e as RBs (WireGuard, L2TP/IPsec, SSTP e OpenVPN)

### 🧭 Registro de conexões (log de IP)

* Guarda quem usou cada IP, com início e fim da conexão: IPv4, CGNAT e IPv6
* **"Quem era?"**: informe IP, porta, data e hora e veja qual cliente estava conectado, para responder a ofícios
* Leitura automática das MikroTik a cada minuto, sem instalar nada na RB
* Guarda por 1 ano e 10 dias (o Marco Civil da Internet pede 1 ano) e depois apaga sozinho
* Consumo por cliente, por dia e por hora
* Cadastro de CGNAT, IP fixo e redirecionamento de portas

> Para achar o cliente pelo IP público do CGNAT, as regras cadastradas no painel precisam ser iguais às da MikroTik.

### 🔦 Fibra: OLT e ONT

* **ONTs por TR-069** (GenieACS): sinal, reinício, Wi-Fi e PPPoE à distância
* **OLT Cianet GPON**: leitura do sinal das ONUs e liberação de ONT nova
* Outras marcas de OLT podem ser cadastradas, mas ainda sem leitura automática
* CTOs com controle de portas livres e VLANs

### 💬 WhatsApp

* Conexão por QR Code (Evolution API) ou pela API oficial da Meta
* Avisos de vencimento, bloqueio e desbloqueio
* Envio de boleto, Pix e nota fiscal
* Conversas com os clientes dentro do painel

### 🗺️ Mapa, painel e alertas

* Mapa com clientes e CTOs
* Painel com o resumo do provedor
* Alertas no Telegram

---

## 🛠️ Tecnologias

O projeto utiliza tecnologias como:

* PHP
* Laravel
* MySQL / MariaDB
* Blade
* JavaScript
* Bootstrap
* API REST
* Asaas API
* MikroTik / RouterOS
* Telegram Bot API
* Mapas e geolocalização
* Nginx
* Certbot / Let's Encrypt

---

## ⚙️ Instalação Manual

Para desenvolvedores que desejarem realizar a instalação manual:

Clone o projeto:

```bash
git clone https://github.com/luciano18181998/Provyra-ISP.git
```

Entre na pasta:

```bash
cd Provyra-ISP
```

Instale as dependências:

```bash
composer install
```

Crie o arquivo de configuração:

```bash
cp .env.example .env
```

Gere a chave do Laravel:

```bash
php artisan key:generate
```

Configure o banco de dados no `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=provyra
DB_USERNAME=provyra
DB_PASSWORD=
```

Execute as migrations:

```bash
php artisan migrate
```

Para ambiente de desenvolvimento:

```bash
php artisan serve
```

---

## 🔐 Configuração das Integrações

Depois de instalar, tudo é configurado **dentro do painel**, sem editar arquivos:

| O que | Onde |
|---|---|
| Asaas, Sicoob, Itaú e Bradesco | Bancos / APIs |
| Multa, juros e padrões | Bancos / APIs |
| Nota fiscal e certificado A1 | Nota Fiscal (config.) |
| MikroTik e VPN | MikroTiks |
| Registro de conexões e CGNAT | Conexões (IP / consumo) |
| OLT | OLTs |
| TR-069 | TR-069 (config.) |
| WhatsApp | WhatsApp (config.) |
| Telegram, bloqueio e avisos | Configurações |

⚠️ **Nunca publique tokens, senhas, certificados, chaves de API nem o arquivo `.env`.**

---

## 🔄 Como tudo se conecta

```text
                    Provyra ISP
                         │
   ┌──────────┬──────────┼──────────┬──────────┐
   │          │          │          │          │
 Bancos     SEFAZ     MikroTik   OLT / ONT   Avisos
   │          │          │          │          │
 Asaas      NFCom      PPPoE      Sinal     WhatsApp
 Sicoob    modelo 62   Bloqueio   TR-069    Telegram
 Itaú                  VPN        Wi-Fi     E-mail
 Bradesco
```

---

## 🎯 Objetivo

O objetivo do **Provyra ISP** é disponibilizar uma plataforma simples e centralizada para gerenciamento de pequenos e médios provedores de internet.

A ideia é reunir ferramentas que normalmente ficam espalhadas em vários sistemas dentro de uma única aplicação.

---

## 📌 Status do Projeto

🚧 **Projeto em desenvolvimento**

Novos módulos, integrações e melhorias serão adicionados gradualmente.

---

## 🤝 Contribuições

Sugestões, melhorias e contribuições são bem-vindas.

Você pode:

* Abrir uma **Issue**
* Sugerir novos recursos
* Reportar problemas
* Enviar um **Pull Request**

---

## 🔒 Segurança

Antes de publicar ou utilizar o sistema em produção:

* Altere todas as senhas padrão
* Proteja o painel administrativo
* Utilize HTTPS
* Restrinja o acesso à API dos equipamentos
* Não exponha portas administrativas diretamente à internet
* Nunca publique o arquivo `.env`
* Nunca publique tokens do Telegram
* Nunca publique chaves da API Asaas
* Nunca publique senhas dos MikroTik
* Utilize usuários MikroTik com somente as permissões necessárias

---

## 💙 Apoie o projeto

O Provyra ISP ajudou o seu provedor? Doe qualquer valor por Pix. A doação é opcional.

**Chave Pix (aleatória):**

```text
ce262a27-1cb6-46aa-a6ac-66a829848184
```

Antes de confirmar, confira o nome de quem recebe: **HYZERNET**

---

## 📄 Licença

**Uso grátis, sem revenda.** Você pode usar, adaptar e repassar de graça. Não pode vender, alugar nem cobrar pelo acesso ao sistema.
Cobrar pelo trabalho de instalar ou dar suporte pode. O texto completo está no arquivo [LICENSE](LICENSE).

---

### 🌐 Provyra ISP

**Gestão, rede, financeiro e monitoramento do seu provedor em um só lugar.**

Desenvolvido para facilitar a operação de provedores de internet. 📡
