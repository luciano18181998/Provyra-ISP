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

### 👥 Gestão de Clientes

* Cadastro de clientes
* CPF/CNPJ
* Endereço e localização
* Região de atendimento
* Plano contratado
* Valor da mensalidade
* Forma de pagamento
* Data de vencimento
* Controle de situação do cliente

### 📦 Planos de Internet

* Cadastro de planos
* Velocidade dos planos
* Valores
* Regiões atendidas
* Controle de planos disponíveis
* Gerenciamento pelo painel administrativo

### 💳 Integração com Asaas

Integração com a API do **Asaas** para gerenciamento financeiro.

Recursos previstos/disponíveis conforme configuração:

* Cadastro de clientes
* Geração de cobranças
* PIX
* Boletos
* Consulta de pagamentos
* Controle de vencimentos
* Atualização do status financeiro

> As credenciais da API devem ser configuradas através do arquivo `.env` e nunca adicionadas diretamente ao código ou enviadas para o GitHub.

### 📡 Integração MikroTik / RouterOS

Comunicação com equipamentos **MikroTik RouterOS** para auxiliar no gerenciamento da infraestrutura do provedor.

Possibilidades de integração:

* Monitoramento de roteadores
* Consulta de clientes/conexões
* Monitoramento PPPoE
* Status de equipamentos
* Informações da rede
* Automação de tarefas administrativas

### 🗺️ Mapa da Rede

Visualização geográfica da infraestrutura e dos clientes.

O mapa pode ser utilizado para visualizar:

* Clientes
* CTOs
* Equipamentos
* Regiões
* Pontos da rede
* Status dos dispositivos
* Localização da infraestrutura

### 🤖 Alertas pelo Telegram

Integração com **Telegram Bot** para envio automático de notificações.

Exemplos:

* 🔴 Equipamento offline
* 🟢 Equipamento online novamente
* ⚠️ Falha de comunicação
* 📡 Problemas na rede
* 💳 Eventos financeiros
* 🔧 Alertas administrativos

### 📊 Dashboard

Painel administrativo com informações importantes do provedor, permitindo acompanhar rapidamente a operação da rede e dos clientes.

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

As credenciais e tokens devem permanecer no arquivo `.env`.

Exemplo:

```env
ASAAS_API_KEY=
ASAAS_URL=

TELEGRAM_BOT_TOKEN=
TELEGRAM_CHAT_ID=

MIKROTIK_HOST=
MIKROTIK_USER=
MIKROTIK_PASSWORD=
MIKROTIK_PORT=
```

⚠️ **Nunca publique tokens, senhas, chaves de API ou credenciais dos seus MikroTik no GitHub.**

Certifique-se de que o `.env` esteja presente no `.gitignore`.

---

## 📁 Estrutura

```text
Provyra ISP
│
├── Clientes
├── Planos
├── Regiões
├── CTOs
├── Financeiro
│   └── Asaas
├── Rede
│   └── MikroTik
├── Mapa
├── Monitoramento
├── Telegram
└── Administração
```

---

## 🔄 Arquitetura das Integrações

```text
                   ┌─────────────────┐
                   │    Provyra ISP   │
                   │     Laravel     │
                   └────────┬────────┘
                            │
          ┌─────────────────┼─────────────────┐
          │                 │                 │
          ▼                 ▼                 ▼
      💳 Asaas          📡 MikroTik       🤖 Telegram
          │                 │                 │
          │                 ▼                 │
          │          Clientes / PPPoE         │
          │          Equipamentos / RB        │
          │                 │                 │
          └─────────────────┼─────────────────┘
                            │
                            ▼
                       🗺️ Mapa ISP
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

## 📄 Licença

**Uso grátis, sem revenda.** Você pode usar, adaptar e repassar de graça. Não pode vender, alugar nem cobrar pelo acesso ao sistema.
Cobrar pelo trabalho de instalar ou dar suporte pode. O texto completo está no arquivo [LICENSE](LICENSE).

---

### 🌐 Provyra ISP

**Gestão, rede, financeiro e monitoramento do seu provedor em um só lugar.**

Desenvolvido para facilitar a operação de provedores de internet. 📡
