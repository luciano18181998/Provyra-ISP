<?php

namespace App\Http\Controllers;

use App\Models\BancoBoleto;
use App\Models\BancoConfiguracao;
use App\Services\Bancos\Asaas;
use App\Services\Bancos\AsaasAvisos;
use App\Services\Bancos\BancoFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tela (somente Administrador) para configurar as APIs do Sicoob, Itaú e Bradesco.
 */
class BancoConfiguracaoController extends Controller
{
    public function index()
    {
        $configs = [];

        foreach (array_keys(BancoConfiguracao::CAMPOS) as $banco) {
            $configs[$banco] = BancoConfiguracao::para($banco);
        }

        $campos = BancoConfiguracao::CAMPOS;
        $nomes = ['asaas' => 'Asaas'] + BancoBoleto::BANCOS + ['geral' => 'Multa, juros e padrões'];

        // Para mostrar "usando a chave do .env" quando nada foi salvo na tela
        $asaasChaveEnv = (bool) env('ASAAS_API_KEY');

        return view('bancos_config.index', compact('configs', 'campos', 'nomes', 'asaasChaveEnv'));
    }

    public function salvar(Request $request, string $banco)
    {
        abort_unless(isset(BancoConfiguracao::CAMPOS[$banco]), 404);

        $request->validate([
            'ambiente' => 'nullable|in:sandbox,producao',
            'certificado' => 'nullable|file|max:100',
            'chave' => 'nullable|file|max:100',
            'senha_certificado' => 'nullable|string|max:200',
        ]);

        if ($banco === 'geral') {
            foreach (['multa_percentual', 'juros_mes_percentual'] as $c) {
                if ($request->filled($c)) {
                    $request->merge([$c => str_replace(',', '.', trim((string) $request->input($c)))]);
                }
            }

            $request->validate([
                'multa_percentual' => 'nullable|numeric|min:0|max:2',
                'juros_mes_percentual' => 'nullable|numeric|min:0|max:10',
                'dias_limite_pagamento' => 'nullable|integer|min:1|max:365',
            ], [
                'multa_percentual.max' => 'A multa não pode passar de 2% (Código de Defesa do Consumidor).',
                'juros_mes_percentual.max' => 'Juros acima de 10% ao mês não são aceitos.',
            ]);
        }

        $conf = BancoConfiguracao::para($banco);
        $cred = $conf->credenciais ?? [];
        $avisosAntes = $cred['avisos'] ?? null;

        foreach (BancoConfiguracao::CAMPOS[$banco] as $campo => [$rotulo, $secreto]) {
            $valor = trim((string) $request->input($campo, ''));

            // Campo secreto em branco = mantém o valor já salvo
            if ($secreto && $valor === '') {
                continue;
            }

            $cred[$campo] = $valor;
        }

        if ($banco === 'asaas') {
            if ($request->boolean('avisos_form')) {
                $cred['avisos'] = implode(',', array_values(array_intersect(array_keys(AsaasAvisos::CANAIS), (array) $request->input('avisos', [])))) ?: 'nenhum';
            }
            $conf->ativo = $request->boolean('ativo');
            $conf->ambiente = $request->input('ambiente', 'producao');
        } elseif ($banco !== 'geral') {
            try {
                $cred = $this->salvarCertificado($request, $banco, $cred);
            } catch (Throwable $e) {
                return back()->with('error', $e->getMessage())->with('aba', $banco);
            }

            $conf->ativo = $request->boolean('ativo');
            $conf->ambiente = $request->input('ambiente', 'sandbox');
        }

        $conf->credenciais = $cred;
        $conf->atualizado_por = auth()->id();
        $conf->save();

        $this->limparTokens($banco);
        $extra = '';

        // Mudou os avisos do Asaas: aplica já nos clientes que estão no Asaas
        if ($banco === 'asaas' && ($cred['avisos'] ?? null) !== $avisosAntes) {
            BancoConfiguracao::aplicarNoConfig(true);
            $r = AsaasAvisos::aplicarTodos();
            $extra = " Avisos aplicados em {$r['clientes']} cliente(s) do Asaas ({$r['alterados']} aviso(s) alterado(s)).";

            if ($r['erros']) {
                Log::warning('Asaas avisos: falhas ao aplicar', ['erros' => $r['erros']]);

                return back()->with('error', 'Configuração salva, mas o Asaas recusou parte dos avisos: ' . implode(' | ', array_slice($r['erros'], 0, 3)))->with('aba', $banco);
            }
        }

        return back()
            ->with('success', 'Configuração de ' . $this->nome($banco) . ' salva.' . $extra)
            ->with('aba', $banco);
    }

    public function removerCertificado(string $banco)
    {
        abort_unless(isset(BancoBoleto::BANCOS[$banco]), 404);

        $conf = BancoConfiguracao::para($banco);
        $cred = $conf->credenciais ?? [];

        File::deleteDirectory($this->pasta($banco));
        unset($cred['certificado'], $cred['chave'], $cred['senha_certificado']);

        $conf->credenciais = $cred;
        $conf->save();
        $this->limparTokens($banco);

        return back()->with('success', 'Certificado removido.')->with('aba', $banco);
    }

    public function testar(string $banco)
    {
        abort_unless(isset(BancoBoleto::BANCOS[$banco]) || $banco === 'asaas', 404);

        try {
            BancoConfiguracao::aplicarNoConfig(true);

            if ($banco === 'asaas') {
                return back()->with('success', 'Asaas: ' . Asaas::testarConexao())->with('aba', $banco);
            }

            $this->limparTokens($banco);
            $msg = BancoFactory::make($banco)->testarConexao();

            return back()->with('success', BancoBoleto::BANCOS[$banco] . ': ' . $msg)->with('aba', $banco);
        } catch (Throwable $e) {
            return back()->with('error', $this->nome($banco) . ': ' . $e->getMessage())->with('aba', $banco);
        }
    }

    /**
     * Aceita .pfx/.p12 (convertido para PEM) ou .pem/.crt + .key.
     * Os arquivos ficam em storage/app/certificados/{banco} (fora da pasta pública).
     */
    private function salvarCertificado(Request $request, string $banco, array $cred): array
    {
        if (!$request->hasFile('certificado')) {
            if ($request->filled('senha_certificado')) {
                $cred['senha_certificado'] = $request->senha_certificado;
            }

            return $cred;
        }

        $arquivo = $request->file('certificado');
        $conteudo = file_get_contents($arquivo->getRealPath());
        $ext = strtolower($arquivo->getClientOriginalExtension());
        $senha = (string) $request->input('senha_certificado', '');

        $pasta = $this->pasta($banco);
        File::ensureDirectoryExists($pasta, 0700);

        if (in_array($ext, ['pfx', 'p12'], true)) {
            $certs = \App\Services\CertificadoPfx::ler($conteudo, $senha);

            if (!$certs) {
                throw new \RuntimeException('Não foi possível abrir o certificado .pfx. Verifique a senha.');
            }

            if (!openssl_x509_check_private_key($certs['cert'], $certs['pkey'])) {
                throw new \RuntimeException('O arquivo .pfx tem um certificado e uma chave que não combinam.');
            }
            $this->gravar($pasta . '/cert.pem', $certs['cert'] . implode('', $certs['extracerts'] ?? []));
            $this->gravar($pasta . '/key.pem', $certs['pkey']);

            $cred['certificado'] = $pasta . '/cert.pem';
            $cred['chave'] = $pasta . '/key.pem';
            $cred['senha_certificado'] = ''; // chave já extraída

            return $cred;
        }

        if (!str_contains($conteudo, '-----BEGIN')) {
            throw new \RuntimeException('Formato de certificado não reconhecido. Envie .pfx/.p12 ou .pem/.crt.');
        }

        // A chave tem que ser do MESMO certificado (a nova enviada agora, a que está no arquivo, ou a que já estava salva)
        $chaveNova = $request->hasFile('chave') ? file_get_contents($request->file('chave')->getRealPath()) : null;
        $chaveAtual = $chaveNova ?? (str_contains($conteudo, 'PRIVATE KEY') ? $conteudo
            : (!empty($cred['chave']) && is_file($cred['chave']) ? file_get_contents($cred['chave']) : null));
        if ($chaveAtual !== null && !openssl_x509_check_private_key($conteudo, [$chaveAtual, $senha])) {
            throw new \RuntimeException($chaveNova === null && !str_contains($conteudo, 'PRIVATE KEY')
                ? 'Este certificado não combina com a chave que já estava salva. Envie o certificado junto com a chave dele, ou o arquivo .pfx (que já tem os dois).'
                : 'O certificado e a chave enviados não combinam (são de certificados diferentes) ou a senha da chave está errada.');
        }

        $this->gravar($pasta . '/cert.pem', $conteudo);
        $cred['certificado'] = $pasta . '/cert.pem';

        if (str_contains($conteudo, 'PRIVATE KEY')) {
            $cred['chave'] = $pasta . '/cert.pem';
        }

        if ($request->hasFile('chave')) {
            $this->gravar($pasta . '/key.pem', file_get_contents($request->file('chave')->getRealPath()));
            $cred['chave'] = $pasta . '/key.pem';
        }

        $cred['senha_certificado'] = $senha;

        return $cred;
    }

    private function nome(string $banco): string
    {
        return ['asaas' => 'Asaas', 'geral' => 'cobrança'][$banco] ?? BancoBoleto::BANCOS[$banco];
    }

    private function pasta(string $banco): string
    {
        return storage_path('app/certificados/' . $banco);
    }

    private function gravar(string $caminho, string $conteudo): void
    {
        file_put_contents($caminho, $conteudo);
        @chmod($caminho, 0600);
    }

    private function limparTokens(string $banco): void
    {
        foreach (['bancos.sicoob.token', "bancos.{$banco}.token.sandbox", "bancos.{$banco}.token.producao"] as $chave) {
            Cache::forget($chave);
        }
    }
}
