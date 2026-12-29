<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\RegiaoController;
use App\Http\Controllers\PlanoController;
use App\Http\Controllers\CtoController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\MikrotikController;
use App\Http\Controllers\VlanController;
use App\Http\Controllers\RBPlanoController;
use App\Http\Controllers\PppoeController;
use App\Http\Controllers\ContatoController;
use App\Http\Controllers\MapaController;
use App\Http\Controllers\ConfiguracaoController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AsaasCarneController;
use App\Http\Controllers\AsaasWebhookController;
use App\Http\Controllers\BancoBoletoController;
use App\Http\Controllers\BancoConfiguracaoController;
use App\Http\Controllers\BloqueioController;
use App\Http\Controllers\DesbloqueioPublicoController;
use App\Http\Controllers\SegundaViaController;
use App\Http\Controllers\PppoeBackupController;
use App\Http\Controllers\NfcomConfiguracaoController;
use App\Http\Controllers\NotaFiscalController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
/*

*/
Route::get('/', [HomeController::class, 'index'])->name('index.Home');

Route::middleware([
    'auth',
    'nivel:Administrador'
])->group(function () {

    Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])
        ->name('admin.dashboard');

    Route::post('/admin/avisos-carne', [AdminController::class, 'salvarAvisosCarne'])
        ->name('admin.avisos_carne.salvar');

    Route::post('/admin/avisos-carne/teste', [AdminController::class, 'testarAvisosCarne'])
        ->middleware('throttle:5,1')
        ->name('admin.avisos_carne.teste');

    Route::get('/usuarios', [UserController::class, 'index'])
        ->name('users.index');

    Route::get('/usuarios/create', [UserController::class, 'create'])
        ->name('users.create');

    Route::post('/usuarios', [UserController::class, 'store'])
        ->name('users.store');

    Route::get('/usuarios/{id}/edit', [UserController::class, 'edit'])
        ->name('users.edit');

    Route::put('/usuarios/{id}', [UserController::class, 'update'])
        ->name('users.update');

    Route::delete('/usuarios/{id}', [UserController::class, 'destroy'])
        ->name('users.destroy');

    Route::get('/regioes', [RegiaoController::class, 'index'])->name('regioes.index');
    Route::get('/regioes/create', [RegiaoController::class, 'create'])->name('regioes.create');
    Route::post('/regioes', [RegiaoController::class, 'store'])->name('regioes.store');
    Route::get('/regioes/{id}/edit', [RegiaoController::class, 'edit'])->name('regioes.edit');
    Route::put('/regioes/{id}', [RegiaoController::class, 'update'])->name('regioes.update');
    Route::delete('/regioes/{id}', [RegiaoController::class, 'destroy'])->name('regioes.destroy');

    Route::get('/ad/plano', [PlanoController::class, 'index'])->name('planos.index');
    Route::get('/ad/plano/create', [PlanoController::class, 'create'])->name('planos.create');
    Route::post('/ad/plano', [PlanoController::class, 'store'])->name('planos.store');
    Route::get('/ad/plano/{id}/edit', [PlanoController::class, 'edit'])->name('planos.edit');
    Route::put('/ad/plano/{id}', [PlanoController::class, 'update'])->name('planos.update');
    Route::delete('/ad/plano/{id}', [PlanoController::class, 'destroy'])->name('planos.destroy');

    Route::get('/cto', [CtoController::class, 'index'])->name('ctos.index');
    Route::get('/cto/create', [CtoController::class, 'create'])->name('ctos.create');
    Route::post('/cto', [CtoController::class, 'store'])->name('ctos.store');
    Route::get('/cto/{id}/edit', [CtoController::class, 'edit'])->name('ctos.edit');
    Route::put('/cto/{id}', [CtoController::class, 'update'])->name('ctos.update');
    Route::delete('/cto/{id}', [CtoController::class, 'destroy'])->name('ctos.destroy');

    Route::get('/vlans', [VlanController::class, 'index'])
        ->name('vlans.index');

    Route::get('/vlans/create', [VlanController::class, 'create'])
        ->name('vlans.create');

    Route::post('/vlans', [VlanController::class, 'store'])
        ->name('vlans.store');

    Route::get('/vlans/{id}/edit', [VlanController::class, 'edit'])
        ->name('vlans.edit');

    Route::put('/vlans/{id}', [VlanController::class, 'update'])
        ->name('vlans.update');

    Route::delete('/vlans/{id}', [VlanController::class, 'destroy'])
        ->name('vlans.destroy');

    Route::get('/mikrotiks', [MikrotikController::class, 'index'])
        ->name('mikrotiks.index');

    Route::get('/mikrotiks/create', [MikrotikController::class, 'create'])
        ->name('mikrotiks.create');

    Route::post('/mikrotiks', [MikrotikController::class, 'store'])
        ->name('mikrotiks.store');

    Route::get('/mikrotiks/{id}/edit', [MikrotikController::class, 'edit'])
        ->name('mikrotiks.edit');

    Route::put('/mikrotiks/{id}', [MikrotikController::class, 'update'])
        ->name('mikrotiks.update');

    Route::delete('/mikrotiks/{id}', [MikrotikController::class, 'destroy'])
        ->name('mikrotiks.destroy');

    // OLTs: cadastro e teste de conexão (só leitura; nada é gravado na OLT)
    Route::get('/olts', [\App\Http\Controllers\OltController::class, 'index'])->name('olts.index');
    Route::get('/olts/create', [\App\Http\Controllers\OltController::class, 'create'])->name('olts.create');
    Route::post('/olts', [\App\Http\Controllers\OltController::class, 'store'])->name('olts.store');
    Route::get('/olts/{id}/edit', [\App\Http\Controllers\OltController::class, 'edit'])->whereNumber('id')->name('olts.edit');
    Route::put('/olts/{id}', [\App\Http\Controllers\OltController::class, 'update'])->whereNumber('id')->name('olts.update');
    Route::delete('/olts/{id}', [\App\Http\Controllers\OltController::class, 'destroy'])->whereNumber('id')->name('olts.destroy');
    Route::post('/olts/{id}/testar', [\App\Http\Controllers\OltController::class, 'testar'])->whereNumber('id')->name('olts.testar');
    Route::get('/olts/{id}/onus', [\App\Http\Controllers\OltController::class, 'onus'])->whereNumber('id')->name('olts.onus');
    Route::post('/olts/{id}/onus/atualizar', [\App\Http\Controllers\OltController::class, 'atualizarOnus'])->whereNumber('id')->name('olts.onus.atualizar');
    Route::post('/olts/{id}/onus/{onu}/liberada', [\App\Http\Controllers\OltController::class, 'liberada'])->whereNumber(['id', 'onu'])->name('olts.onus.liberada');
    Route::post('/olts/{id}/onus/{onu}/liberar', [\App\Http\Controllers\OltController::class, 'liberarNaOlt'])->whereNumber(['id', 'onu'])->name('olts.onus.liberar');
    Route::post('/olts/{id}/onus/{onu}/vincular', [\App\Http\Controllers\OltController::class, 'vincular'])->whereNumber(['id', 'onu'])->name('olts.onus.vincular');
    // Telnet: desligado por padrão (config/olt.php). Um login já travou a OLT em 19/12/2026.
    Route::post('/olts/{id}/telnet/buscar', [\App\Http\Controllers\OltController::class, 'telnetBuscar'])->whereNumber('id')->middleware('throttle:3,1')->name('olts.telnet.buscar');
    Route::post('/olts/{id}/telnet/liberar', [\App\Http\Controllers\OltController::class, 'telnetLiberar'])->whereNumber('id')->middleware('throttle:3,1')->name('olts.telnet.liberar');
    Route::post('/olts/{id}/onus/{onu}/excluir', [\App\Http\Controllers\OltController::class, 'telnetExcluir'])->whereNumber(['id', 'onu'])->middleware('throttle:3,1')->name('olts.onus.excluir');

    Route::get('/mikrotiks/{id}/vpn',[\App\Http\Controllers\MikrotikVpnController::class, 'show'])->whereNumber('id')->name('mikrotiks.vpn');
    Route::post('/mikrotiks/{id}/vpn', [\App\Http\Controllers\MikrotikVpnController::class, 'gerar'])->whereNumber('id')->name('mikrotiks.vpn.gerar');
    Route::get('/mikrotiks/{id}/vpn/status', [\App\Http\Controllers\MikrotikVpnController::class, 'status'])->whereNumber('id')->name('mikrotiks.vpn.status');
    Route::post('/mikrotiks/{id}/vpn/remover', [\App\Http\Controllers\MikrotikVpnController::class, 'remover'])->whereNumber('id')->name('mikrotiks.vpn.remover');

    Route::get('/rbplanos', [RBPlanoController::class, 'index'])
        ->name('rbplanos.index');

    Route::get('/rbplanos/create', [RBPlanoController::class, 'create'])
        ->name('rbplanos.create');

    Route::post('/rbplanos', [RBPlanoController::class, 'store'])
        ->name('rbplanos.store');

    Route::get('/rbplanos/{id}/edit', [RBPlanoController::class, 'edit'])
        ->name('rbplanos.edit');

    Route::put('/rbplanos/{id}', [RBPlanoController::class, 'update'])
        ->name('rbplanos.update');

    Route::delete('/rbplanos/{id}', [RBPlanoController::class, 'destroy'])
        ->name('rbplanos.destroy');

    Route::get('/configuracao', [ConfiguracaoController::class, 'index'])
        ->name('configuracao.index');

    Route::post('/configuracao', [ConfiguracaoController::class, 'salvar'])
        ->name('configuracao.salvar');

    Route::post('/configuracao/turnstile/ativar', [ConfiguracaoController::class, 'ativarTurnstile'])
        ->middleware('throttle:10,1')->name('configuracao.turnstile.ativar');
    Route::post('/configuracao/turnstile/desativar', [ConfiguracaoController::class, 'desativarTurnstile'])
        ->name('configuracao.turnstile.desativar');

    Route::post('/configuracao/aparencia', [ConfiguracaoController::class, 'salvarAparencia'])
        ->name('configuracao.aparencia');
    Route::post('/configuracao/carne-automatico', [ConfiguracaoController::class, 'salvarCarneAuto'])
        ->name('configuracao.carne_auto');
    Route::post('/configuracao/avisos', [ConfiguracaoController::class, 'salvarAvisos'])
        ->name('configuracao.avisos');
    Route::get('/configuracao/pagina-bloqueio', [\App\Http\Controllers\PaginaBloqueioController::class, 'editar'])
        ->name('configuracao.pagina_bloqueio');
    Route::post('/configuracao/pagina-bloqueio', [\App\Http\Controllers\PaginaBloqueioController::class, 'salvar'])
        ->name('configuracao.pagina_bloqueio.salvar');
    Route::post('/configuracao/nota', [ConfiguracaoController::class, 'salvarNota'])
        ->name('configuracao.nota');
    Route::post('/configuracao/permissoes', [ConfiguracaoController::class, 'salvarPermissoes'])
        ->name('configuracao.permissoes');
    Route::post('/configuracao/telegram/teste', [ConfiguracaoController::class, 'testarTelegram'])
        ->middleware('throttle:5,1')
        ->name('configuracao.telegram.teste');
        
    Route::get('/carnes', [AsaasCarneController::class, 'index'])
        ->name('carnes.index');

    Route::get('/carnes/create', [AsaasCarneController::class, 'create'])
        ->name('carnes.create');

    Route::post('/carnes', [AsaasCarneController::class, 'store'])
        ->name('carnes.store');

    Route::get('/carnes/{id}', [AsaasCarneController::class, 'show'])
        ->name('carnes.show');

    Route::get('/carnes/{id}/atualizar', [AsaasCarneController::class, 'atualizar'])
        ->name('carnes.atualizar');

    Route::get('/carnes/{id}/baixar', [AsaasCarneController::class, 'baixar'])
        ->name('carnes.baixar');

    Route::post('/carnes/{id}/confirmar-pagamento', [AsaasCarneController::class, 'confirmarPagamento'])
        ->name('carnes.confirmar');

    Route::delete('/carnes/{id}/cancelar-parcela', [AsaasCarneController::class, 'cancelarParcela'])
        ->name('carnes.cancelarParcela');

    Route::delete('/carnes/{id}', [AsaasCarneController::class, 'destroy'])
        ->name('carnes.destroy');
});

Route::middleware([
    'auth',
    'nivel:Administrador,Tecnico,Financeiro'
])->group(function () {

    Route::get('/admin/dashboard/estatisticas', [AdminController::class, 'estatisticas'])
        ->name('admin.dashboard.estatisticas');

    Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])
        ->name('admin.dashboard');
        Route::get('/carnes', [AsaasCarneController::class, 'index'])
        ->name('carnes.index');

    Route::get('/carnes/create', [AsaasCarneController::class, 'create'])
        ->name('carnes.create');

    Route::post('/carnes', [AsaasCarneController::class, 'store'])
        ->name('carnes.store');

    Route::get('/carnes/{id}', [AsaasCarneController::class, 'show'])
        ->name('carnes.show');

    Route::get('/carnes/{id}/atualizar', [AsaasCarneController::class, 'atualizar'])
        ->name('carnes.atualizar');

    Route::get('/carnes/{id}/baixar', [AsaasCarneController::class, 'baixar'])
        ->name('carnes.baixar');

    Route::post('/carnes/{id}/confirmar-pagamento', [AsaasCarneController::class, 'confirmarPagamento'])
        ->name('carnes.confirmar');

    Route::delete('/carnes/{id}/cancelar-parcela', [AsaasCarneController::class, 'cancelarParcela'])
        ->name('carnes.cancelarParcela');

    Route::delete('/carnes/{id}', [AsaasCarneController::class, 'destroy'])
        ->name('carnes.destroy');
});

Route::middleware([
    'auth',
    'nivel:Administrador,Tecnico'
])->group(function () {

    Route::get('/clientes', [ClienteController::class, 'index'])
        ->name('clientes.index');

    Route::get('/clientes/create', [ClienteController::class, 'create'])
        ->name('clientes.create');

    Route::post('/clientes', [ClienteController::class, 'store'])
        ->name('clientes.store');

    Route::get('/clientes/{id}/edit', [ClienteController::class, 'edit'])
        ->name('clientes.edit');

    Route::put('/clientes/{id}', [ClienteController::class, 'update'])
        ->name('clientes.update');

    Route::delete('/clientes/{id}', [ClienteController::class, 'destroy'])
        ->name('clientes.destroy');

    Route::get('/pppoes', [PppoeController::class, 'index'])
        ->name('pppoes.index');

    Route::get('/pppoes/create', [PppoeController::class, 'create'])
        ->name('pppoes.create');

    Route::post('/pppoes', [PppoeController::class, 'store'])
        ->name('pppoes.store');

    Route::get('/pppoes/{id}/edit', [PppoeController::class, 'edit'])
        ->name('pppoes.edit');

    Route::put('/pppoes/{id}', [PppoeController::class, 'update'])
        ->name('pppoes.update');

    // Área do Cliente: liberar troca de Wi-Fi (não mexe na RB)
    Route::post('/pppoes/{id}/portal-wifi', [PppoeController::class, 'portalWifi'])
        ->name('pppoes.portal_wifi');

    // Área do Cliente: senha volta a ser o CPF
    Route::post('/clientes/{id}/portal-senha-reset', [ClienteController::class, 'portalSenhaReset'])
        ->name('clientes.portal_senha_reset');

    Route::delete('/pppoes/{id}', [PppoeController::class, 'destroy'])
        ->name('pppoes.destroy');

    Route::get('/mapa', [MapaController::class, 'index'])
        ->name('mapa.index');
});

Route::middleware([
    'auth',
    'nivel:Administrador,Financeiro'
])->prefix('boletos-bancos')->name('boletos.')->group(function () {
    Route::get('/', [BancoBoletoController::class, 'index'])->name('index');
    Route::get('/create', [BancoBoletoController::class, 'create'])->name('create');
    Route::post('/', [BancoBoletoController::class, 'store'])->name('store');
    Route::get('/{id}', [BancoBoletoController::class, 'show'])->name('show');
    Route::get('/{id}/atualizar', [BancoBoletoController::class, 'atualizar'])->name('atualizar');
    Route::get('/{id}/pdf', [BancoBoletoController::class, 'pdf'])->name('pdf');
    Route::get('/{id}/carne', [BancoBoletoController::class, 'carne'])->name('carne');
    Route::post('/{id}/reenviar', [BancoBoletoController::class, 'reenviar'])->name('reenviar');
    Route::post('/{id}/confirmar-pagamento', [BancoBoletoController::class, 'confirmarPagamento'])->name('confirmar');
    Route::delete('/{id}/cancelar-parcela', [BancoBoletoController::class, 'cancelarParcela'])->name('cancelarParcela');
    Route::delete('/{id}', [BancoBoletoController::class, 'destroy'])->name('destroy');
});


// TR-069 - ONTs (Administrador e Técnico)
Route::middleware(['auth', 'nivel:Administrador,Tecnico'])->prefix('onts')->name('onts.')->group(function () {
    Route::get('/', [\App\Http\Controllers\OntController::class, 'index'])->name('index');
    Route::post('/sincronizar', [\App\Http\Controllers\OntController::class, 'sincronizar'])->middleware('throttle:6,1')->name('sincronizar');
    Route::get('/{id}', [\App\Http\Controllers\OntController::class, 'show'])->whereNumber('id')->name('show');
    Route::post('/{id}/reiniciar', [\App\Http\Controllers\OntController::class, 'reiniciar'])->whereNumber('id')->name('reiniciar');
    Route::post('/{id}/resetar', [\App\Http\Controllers\OntController::class, 'resetar'])->whereNumber('id')->name('resetar');
    Route::post('/{id}/atualizar', [\App\Http\Controllers\OntController::class, 'atualizar'])->whereNumber('id')->name('atualizar');
    Route::post('/{id}/wifi', [\App\Http\Controllers\OntController::class, 'wifi'])->whereNumber('id')->name('wifi');
    Route::post('/{id}/pppoe', [\App\Http\Controllers\OntController::class, 'pppoe'])->whereNumber('id')->name('pppoe');
    Route::post('/{id}/vincular', [\App\Http\Controllers\OntController::class, 'vincular'])->whereNumber('id')->name('vincular');
});

// TR-069 - configuração (somente Administrador)
Route::middleware(['auth', 'nivel:Administrador'])->prefix('configuracao/tr069')->name('tr069.config.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Tr069ConfigController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\Tr069ConfigController::class, 'salvar'])->name('salvar');
    Route::post('/testar', [\App\Http\Controllers\Tr069ConfigController::class, 'testar'])->name('testar');
});

// WhatsApp - conversas (todos os níveis)
Route::middleware(['auth', 'nivel:Administrador,Tecnico,Financeiro', 'whatsapp.liberado'])->prefix('whatsapp')->name('whatsapp.')->group(function () {
    Route::get('/', [\App\Http\Controllers\WhatsappChatController::class, 'index'])->name('chat');
    Route::get('/conversas', [\App\Http\Controllers\WhatsappChatController::class, 'conversas'])->name('conversas');
    Route::get('/conversas/{id}', [\App\Http\Controllers\WhatsappChatController::class, 'mensagens'])->whereNumber('id')->name('mensagens');
    Route::post('/conversas/{id}/enviar', [\App\Http\Controllers\WhatsappChatController::class, 'enviar'])->whereNumber('id')->middleware('throttle:60,1')->name('enviar');
    Route::post('/nova', [\App\Http\Controllers\WhatsappChatController::class, 'nova'])->name('nova');
    Route::get('/midia/{id}', [\App\Http\Controllers\WhatsappChatController::class, 'midia'])->whereNumber('id')->middleware('throttle:120,1')->name('midia');
    Route::get('/cliente/{id}', [\App\Http\Controllers\WhatsappChatController::class, 'abrirCliente'])->whereNumber('id')->name('cliente');
});

// WhatsApp - configuração (somente Administrador)
Route::middleware(['auth', 'nivel:Administrador'])->prefix('configuracao/whatsapp')->name('whatsapp.config.')->group(function () {
    Route::get('/', [\App\Http\Controllers\WhatsappConfigController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\WhatsappConfigController::class, 'salvar'])->name('salvar');
    Route::get('/status', [\App\Http\Controllers\WhatsappConfigController::class, 'status'])->name('status');
    Route::post('/qrcode', [\App\Http\Controllers\WhatsappConfigController::class, 'qrcode'])->middleware('throttle:10,1')->name('qrcode');
    Route::post('/desconectar', [\App\Http\Controllers\WhatsappConfigController::class, 'desconectar'])->name('desconectar');
    Route::post('/testar', [\App\Http\Controllers\WhatsappConfigController::class, 'testar'])->middleware('throttle:10,1')->name('testar');
    Route::post('/novo-token', [\App\Http\Controllers\WhatsappConfigController::class, 'novoToken'])->name('novoToken');
});

// WhatsApp - webhooks públicos (protegidos por assinatura da Meta / segredo na URL)
Route::middleware('throttle:600,1')->prefix('webhook/whatsapp')->name('whatsapp.webhook.')->group(function () {
    Route::get('/oficial', [\App\Http\Controllers\WhatsappWebhookController::class, 'verificarOficial'])->name('oficial.verificar');
    Route::post('/oficial', [\App\Http\Controllers\WhatsappWebhookController::class, 'oficial'])->name('oficial');
    Route::post('/qrcode/{token}', [\App\Http\Controllers\WhatsappWebhookController::class, 'qrcode'])->where('token', '[A-Za-z0-9]{20,64}')->name('qrcode');
});

// Cobrança Online (mensalidade gerada todo dia 1º) - Administrador e Financeiro
Route::middleware(['auth', 'nivel:Administrador,Financeiro'])->prefix('mensalidades-dinheiro')->name('dinheiro.')->group(function () {
    $c = \App\Http\Controllers\MensalidadeDinheiroController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::post('/gerar-todas', [$c, 'gerarTodas'])->name('gerarTodas');
    Route::post('/{id}/gerar', [$c, 'gerar'])->whereNumber('id')->name('gerar');
    Route::post('/parcela/{id}/receber', [$c, 'receber'])->whereNumber('id')->name('receber');
    Route::delete('/parcela/{id}', [$c, 'excluir'])->whereNumber('id')->name('excluir');
});

Route::middleware(['auth', 'nivel:Administrador,Financeiro'])->prefix('cobranca-online')->name('cobrancas.')->group(function () {
    Route::get('/', [\App\Http\Controllers\CobrancaMensalController::class, 'index'])->name('index');
    Route::post('/gerar-todas', [\App\Http\Controllers\CobrancaMensalController::class, 'gerarTodas'])->name('gerarTodas');
    Route::post('/automatica', [\App\Http\Controllers\CobrancaMensalController::class, 'automatica'])->name('automatica');
    Route::post('/{id}/gerar', [\App\Http\Controllers\CobrancaMensalController::class, 'gerar'])->whereNumber('id')->name('gerar');
});

// Bloqueios por falta de pagamento - Administrador e Financeiro
Route::middleware([
    'auth',
    'nivel:Administrador,Financeiro'
])->prefix('bloqueios')->name('bloqueios.')->group(function () {
    Route::get('/', [BloqueioController::class, 'index'])->name('index');
    Route::post('/verificar', [BloqueioController::class, 'verificarAgora'])->name('verificar');
    Route::post('/{id}/confianca', [BloqueioController::class, 'confianca'])->name('confianca');
    Route::post('/{id}/desbloquear', [BloqueioController::class, 'desbloquear'])->name('desbloquear');
});

// Nota fiscal NFCom (modelo 62)
Route::middleware(['auth', 'nivel:Administrador', 'nota.ligada'])->prefix('configuracao/nota-fiscal')->name('nfcom.config.')->group(function () {
    Route::get('/', [NfcomConfiguracaoController::class, 'index'])->name('index');
    Route::post('/', [NfcomConfiguracaoController::class, 'salvar'])->name('salvar');
    Route::post('/certificado', [NfcomConfiguracaoController::class, 'certificado'])->name('certificado');
    Route::post('/testar', [NfcomConfiguracaoController::class, 'testar'])->name('testar');
    Route::get('/cnpj/{cnpj}', [NfcomConfiguracaoController::class, 'buscarCnpj'])->middleware('throttle:10,1')->name('cnpj');
});

Route::middleware(['auth', 'nivel:Administrador,Financeiro', 'nota.ligada'])->prefix('notas-fiscais')->name('notas.')->group(function () {
    Route::get('/', [NotaFiscalController::class, 'index'])->name('index');
    Route::get('/nova', [NotaFiscalController::class, 'create'])->name('create');
    Route::post('/', [NotaFiscalController::class, 'store'])->name('store');
    Route::post('/lote', [NotaFiscalController::class, 'lote'])->name('lote');
    Route::get('/{id}', [NotaFiscalController::class, 'show'])->whereNumber('id')->name('show');
    Route::post('/{id}/reenviar', [NotaFiscalController::class, 'reenviar'])->whereNumber('id')->name('reenviar');
    Route::post('/{id}/enviar-cliente', [NotaFiscalController::class, 'enviarCliente'])->whereNumber('id')->middleware('throttle:20,1')->name('enviar_cliente');
    Route::post('/{id}/consultar', [NotaFiscalController::class, 'consultar'])->whereNumber('id')->name('consultar');
    Route::post('/{id}/cancelar', [NotaFiscalController::class, 'cancelar'])->whereNumber('id')->name('cancelar');
    Route::delete('/{id}', [NotaFiscalController::class, 'destroy'])->whereNumber('id')->name('destroy');
    Route::get('/{id}/xml', [NotaFiscalController::class, 'xml'])->whereNumber('id')->name('xml');
    Route::get('/{id}/danfe', [NotaFiscalController::class, 'danfe'])->whereNumber('id')->name('danfe');

    // Emissão automática quando o cliente paga
    Route::get('/automaticas', [\App\Http\Controllers\NotaAutomaticaController::class, 'index'])->name('automaticas.index');
    Route::get('/quem-pagou', [\App\Http\Controllers\NotaAutomaticaController::class, 'pagamentos'])->name('pagamentos');
    Route::post('/quem-pagou', [\App\Http\Controllers\NotaAutomaticaController::class, 'enfileirarPagamentos'])->middleware('throttle:20,1')->name('pagamentos.fila');
    Route::post('/automaticas/alternar', [\App\Http\Controllers\NotaAutomaticaController::class, 'alternar'])->name('automaticas.alternar');
    Route::post('/automaticas/{id}/tentar', [\App\Http\Controllers\NotaAutomaticaController::class, 'tentar'])->whereNumber('id')->middleware('throttle:30,1')->name('automaticas.tentar');
    Route::get('/automaticas/{id}/pdf', [\App\Http\Controllers\NotaAutomaticaController::class, 'pdf'])->whereNumber('id')->name('automaticas.pdf');
});

// Nota fiscal para o cliente (link assinado enviado por e-mail/WhatsApp, sem login)
Route::middleware(['signed', 'throttle:60,1'])->prefix('nf')->name('nota.publica.')->group(function () {
    Route::get('/{id}', [\App\Http\Controllers\NotaPublicaController::class, 'pdf'])->whereNumber('id')->name('pdf');
    Route::get('/{id}/xml', [\App\Http\Controllers\NotaPublicaController::class, 'xml'])->whereNumber('id')->name('xml');
});

// Contabilidade (exportação mensal) - Administrador e Financeiro
Route::middleware(['auth', 'nivel:Administrador,Financeiro'])->prefix('contabilidade')->name('contabilidade.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ContabilidadeController::class, 'index'])->name('index');
    Route::get('/exportar', [\App\Http\Controllers\ContabilidadeController::class, 'exportar'])->name('exportar');
    Route::get('/planilha', [\App\Http\Controllers\ContabilidadeController::class, 'planilha'])->name('planilha');
    Route::post('/enviar', [\App\Http\Controllers\ContabilidadeController::class, 'enviar'])->middleware('throttle:10,1')->name('enviar');
    Route::post('/envio', [\App\Http\Controllers\ContabilidadeController::class, 'salvarEnvio'])->name('envio');
    Route::get('/historico/{id}/arquivo', [\App\Http\Controllers\ContabilidadeController::class, 'arquivo'])->whereNumber('id')->name('arquivo');
});

// Backup / restauração de PPPoE das MikroTiks - somente Administrador
Route::middleware([
    'auth',
    'nivel:Administrador'
])->prefix('backup-pppoe')->name('pppoe_backups.')->group(function () {
    Route::get('/', [PppoeBackupController::class, 'index'])->name('index');
    Route::post('/todas', [PppoeBackupController::class, 'backupTodas'])->name('todas');
    Route::post('/mikrotik/{mikrotik}', [PppoeBackupController::class, 'backup'])->whereNumber('mikrotik')->name('backup');
    Route::post('/upload', [PppoeBackupController::class, 'upload'])->name('upload');
    Route::get('/{id}/download/{formato}', [PppoeBackupController::class, 'download'])->whereNumber('id')->name('download');
    Route::get('/{id}/restaurar', [PppoeBackupController::class, 'restaurar'])->whereNumber('id')->name('restaurar');
    Route::post('/{id}/restaurar', [PppoeBackupController::class, 'executar'])->whereNumber('id')->name('executar');
    Route::delete('/{id}', [PppoeBackupController::class, 'destroy'])->whereNumber('id')->name('destroy');
});

// Configuração das APIs bancárias - somente Administrador
Route::middleware([
    'auth',
    'nivel:Administrador'
])->prefix('configuracao/bancos')->name('bancos.config.')->group(function () {
    Route::get('/', [BancoConfiguracaoController::class, 'index'])->name('index');
    Route::post('/{banco}', [BancoConfiguracaoController::class, 'salvar'])->name('salvar');
    Route::post('/{banco}/testar', [BancoConfiguracaoController::class, 'testar'])->name('testar');
    Route::delete('/{banco}/certificado', [BancoConfiguracaoController::class, 'removerCertificado'])->name('removerCertificado');
});

/*------------------------------------------------------------------------
| Auth Routes password
|--------------------------------------------------------------------------*/
Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])
    ->name('password.request');

Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
    ->middleware('throttle:5,10')
    ->name('password.email');

Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])
    ->name('password.reset');

Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware('throttle:10,10')
    ->name('password.update');


Route::get('/login', [AuthController::class, 'showLogin'])
    ->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');

// Arquivos que o navegador busca sozinho (app, ícones): sem sessão. Com sessão, o Laravel os guardava como
// "página anterior", e o back() depois de salvar ou errar um formulário abria o código do sw-gestao.js.
$semSessao = [
    \App\Http\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \App\Http\Middleware\VerifyCsrfToken::class,
];

// Ícones e logo padrão (quando o provedor ainda não colocou os dele em public/app e public/img)
Route::get('/app/{arquivo}', [\App\Http\Controllers\MarcaController::class, 'imagem'])->where('arquivo', '(icone|gestao|apple)[A-Za-z0-9\-]*\.png')->withoutMiddleware($semSessao);
Route::get('/img/logo.png', [\App\Http\Controllers\MarcaController::class, 'logo'])->withoutMiddleware($semSessao);

// App "<empresa> Gestão" (equipe)
Route::get('/gestao.webmanifest', [\App\Http\Controllers\GestaoAppController::class, 'manifesto'])->name('gestao.manifesto')->withoutMiddleware($semSessao);
Route::get('/sw-gestao.js', [\App\Http\Controllers\GestaoAppController::class, 'serviceWorker'])->name('gestao.sw')->withoutMiddleware($semSessao);

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

/*------------------------------------------------------------------------
| contato Routes
|--------------------------------------------------------------------------*/
Route::get('/contato', [ContatoController::class, 'index'])
->name('contato.index');

Route::post('/contato', [ContatoController::class, 'enviar'])
->middleware('throttle:5,10')
->name('contato.enviar');

/*
--------------------------------------------------------------------------
| Planos Routes
|--------------------------------------------------------------------------
*/

Route::get('/planos', [PlanoController::class, 'publico'])
    ->name('planos.publico');

/*
|--------------------------------------------------------------------------
| Desbloqueio de confiança pelo próprio cliente (público)
|--------------------------------------------------------------------------
*/
Route::middleware('pagina.cliente')->group(function () {
    // Página que o cliente bloqueado vê (texto ou HTML próprio em Configurações → Página de bloqueio)
    Route::get('/bloqueado', [\App\Http\Controllers\PaginaBloqueioController::class, 'mostrar'])->name('bloqueado');

    Route::get('/desbloquear', [DesbloqueioPublicoController::class, 'index'])
        ->name('desbloqueio.publico');

    Route::post('/desbloquear', [DesbloqueioPublicoController::class, 'desbloquear'])
        ->middleware('throttle:5,1') // máx. 5 tentativas por minuto por IP
        ->name('desbloqueio.publico.enviar');

    // Uma fatura só, por link assinado (vai nos avisos do WhatsApp): QR Code, código de barras e copiar
    Route::get('/f/{codigo}', [\App\Http\Controllers\FaturaPublicaController::class, 'mostrar'])
        ->where('codigo', '[ab][0-9]{1,10}-[0-9a-f]{16}')
        ->middleware('throttle:60,1')
        ->name('fatura.publica');

    // Segunda via: nenhuma URL leva ID de cliente/fatura; o acesso fica na sessão
    Route::get('/segunda-via', [SegundaViaController::class, 'index'])->name('segunda_via.index');
    Route::post('/segunda-via', [SegundaViaController::class, 'entrar'])
        ->middleware('throttle:10,1')
        ->name('segunda_via.entrar');
    Route::get('/segunda-via/faturas', [SegundaViaController::class, 'faturas'])->name('segunda_via.faturas');
    Route::get('/segunda-via/boleto/{token}', [SegundaViaController::class, 'pdf'])
        ->where('token', '[A-Za-z0-9]{40}')
        ->middleware('throttle:20,1')
        ->name('segunda_via.pdf');
    Route::post('/segunda-via/sair', [SegundaViaController::class, 'sair'])->name('segunda_via.sair');
});

/*
| Área do Cliente (login próprio do cliente: e-mail ou usuário PPPoE + senha; 1º acesso = CPF)
*/
Route::middleware('pagina.cliente')->prefix('area-do-cliente')->name('portal.')->group(function () use ($semSessao) {
    $c = \App\Http\Controllers\PortalClienteController::class;
    Route::get('/', [$c, 'login'])->name('login');
    Route::get('/app.webmanifest', [$c, 'manifesto'])->name('manifesto')->withoutMiddleware($semSessao);
    Route::get('/sw.js', [$c, 'serviceWorker'])->name('sw')->withoutMiddleware($semSessao);
    Route::post('/', [$c, 'entrar'])->middleware('throttle:10,1')->name('entrar');
    Route::get('/inicio', [$c, 'inicio'])->name('inicio');
    Route::get('/internet', [$c, 'internet'])->middleware('throttle:30,1')->name('internet');
    Route::post('/desbloquear', [$c, 'desbloquear'])->middleware('throttle:5,1')->name('desbloquear');
    Route::post('/wifi', [$c, 'wifi'])->middleware('throttle:5,1')->name('wifi');
    Route::get('/senha', [$c, 'senha'])->name('senha');
    Route::post('/senha', [$c, 'salvarSenha'])->middleware('throttle:10,1')->name('senha.salvar');
    Route::get('/boleto/{token}', [$c, 'boleto'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('boleto');
    Route::get('/nota/{id}', [$c, 'nota'])->whereNumber('id')->middleware('throttle:30,1')->name('nota');
    Route::post('/sair', [$c, 'sair'])->name('sair');
});
Route::redirect('/cliente', '/area-do-cliente');
Route::redirect('/central', '/area-do-cliente');

Route::redirect('/Desbloquear', '/desbloquear');
Route::redirect('/segunda_via', '/segunda-via');
Route::redirect('/2via', '/segunda-via');

// Registro de conexões: avisos do RB (autenticados pelo cabeçalho X-Token)
Route::post('/mk/evento', [\App\Http\Controllers\MkEventoController::class, 'receber'])
    ->middleware('throttle:600,1')
    ->name('mk.evento');

Route::get('/mk/nat.rsc', [\App\Http\Controllers\MkEventoController::class, 'nat'])
    ->middleware('throttle:30,1')
    ->name('mk.nat');

Route::middleware(['auth', 'nivel:Administrador'])->prefix('conexoes')->name('conexoes.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ConexaoController::class, 'index'])->name('index');
    Route::match(['get', 'post'], '/quem-era', [\App\Http\Controllers\ConexaoController::class, 'quemEra'])->middleware('throttle:60,1')->name('quem_era');
    Route::get('/consumo', [\App\Http\Controllers\ConexaoController::class, 'consumo'])->name('consumo');
    Route::get('/configuracao', [\App\Http\Controllers\ConexaoController::class, 'configuracao'])->name('configuracao');
    Route::post('/configuracao/{id}/token', [\App\Http\Controllers\ConexaoController::class, 'gerarToken'])->name('token');
    Route::post('/nat/regra', [\App\Http\Controllers\ConexaoController::class, 'salvarRegra'])->name('nat.regra');
    Route::post('/nat/regra/{id}/encerrar', [\App\Http\Controllers\ConexaoController::class, 'encerrarRegra'])->name('nat.regra.encerrar');
    Route::post('/nat/excecao', [\App\Http\Controllers\ConexaoController::class, 'salvarExcecao'])->name('nat.excecao');
    Route::post('/nat/excecao/{id}/encerrar', [\App\Http\Controllers\ConexaoController::class, 'encerrarExcecao'])->name('nat.excecao.encerrar');
    Route::get('/nat/script', [\App\Http\Controllers\ConexaoController::class, 'natScript'])->name('nat.script');
});

Route::post('/webhook/asaas', [AsaasWebhookController::class, 'receber'])
    ->middleware('throttle:300,1')
    ->name('asaas.webhook');
