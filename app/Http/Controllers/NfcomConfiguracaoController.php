<?php

namespace App\Http\Controllers;

use App\Models\NfcomConfiguracao;
use App\Models\NotaFiscal;
use App\Services\NFCom\NFComService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Configuração da NFCom pelo site - somente Administrador. */
class NfcomConfiguracaoController extends Controller
{
    public function index()
    {
        $cfg = NfcomConfiguracao::atual();

        return view('nfcom.config', [
            'cfg' => $cfg,
            'ultimaProducao' => NotaFiscal::where('ambiente', 1)->where('serie', $cfg->serie)->max('numero'),
            'ultimaHomologacao' => NotaFiscal::where('ambiente', 2)->where('serie', $cfg->serie)->max('numero'),
        ]);
    }

    public function salvar(Request $request)
    {
        $dados = $request->validate([
            'ambiente' => 'required|in:1,2',
            'serie' => 'required|integer|min:0|max:999',
            'proximo_numero_producao' => 'required|integer|min:1|max:999999999',
            'proximo_numero_homologacao' => 'required|integer|min:1|max:999999999',
            'cnpj' => 'required|string',
            'ie' => 'required|string|max:20',
            'crt' => 'required|in:1,2,3',
            'razao_social' => 'required|string|max:60',
            'nome_fantasia' => 'nullable|string|max:60',
            'logradouro' => 'required|string|max:60',
            'numero' => 'required|string|max:60',
            'complemento' => 'nullable|string|max:60',
            'bairro' => 'required|string|max:60',
            'codigo_municipio' => 'required|digits:7',
            'municipio' => 'required|string|max:60',
            'cep' => 'required|string',
            'uf' => 'required|string|size:2',
            'telefone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:60',
            'cclass' => 'required|digits:7',
            'cfop' => 'required|digits:4',
            'tp_serv_util' => 'required|in:1,2,3,4,5,6,7',
            'descricao_item' => 'required|string|max:120',
            'icms_modo' => 'required|in:SN,00,90,40,41',
            'icms_aliquota' => 'nullable|numeric|min:0|max:100',
            'icms_cbenef' => 'nullable|string|max:10',
            'pis_aliquota' => 'nullable|numeric|min:0|max:100',
            'cofins_aliquota' => 'nullable|numeric|min:0|max:100',
            'fust_aliquota' => 'nullable|numeric|min:0|max:100',
            'funttel_aliquota' => 'nullable|numeric|min:0|max:100',
            'info_complementar' => 'nullable|string|max:500',
        ]);

        foreach (['cnpj', 'ie', 'cep', 'telefone'] as $c) {
            $dados[$c] = preg_replace('/\D/', '', (string) ($dados[$c] ?? '')) ?: null;
        }
        foreach (['icms_aliquota', 'pis_aliquota', 'cofins_aliquota', 'fust_aliquota', 'funttel_aliquota'] as $c) {
            $dados[$c] = (float) ($dados[$c] ?? 0);
        }
        $dados['uf'] = strtoupper($dados['uf']);

        if (strlen($dados['cnpj']) !== 14) {
            return back()->withInput()->with('error', 'CNPJ deve ter 14 dígitos.');
        }

        $cfg = NfcomConfiguracao::atual();

        // Não permite voltar o "próximo número" para um número já usado
        foreach ([1 => 'proximo_numero_producao', 2 => 'proximo_numero_homologacao'] as $amb => $campo) {
            $ultima = NotaFiscal::where('ambiente', $amb)->where('serie', $dados['serie'])->max('numero');

            if ($ultima && $dados[$campo] <= $ultima) {
                return back()->withInput()->with('error', "O próximo número de " . ($amb == 1 ? 'produção' : 'homologação') . " precisa ser maior que {$ultima} (última nota emitida nesta série).");
            }
        }

        $cfg->fill($dados)->save();

        return back()->with('success', 'Configuração da nota fiscal salva.' . ($dados['ambiente'] == 1 ? ' ATENÇÃO: ambiente de PRODUÇÃO (notas com valor fiscal).' : ''));
    }

    public function certificado(Request $request)
    {
        $request->validate([
            'arquivo' => 'required|file|max:50',
            'senha' => 'required|string|max:200',
        ]);

        $pfx = file_get_contents($request->file('arquivo')->getRealPath());
        $certs = \App\Services\CertificadoPfx::ler($pfx, (string) $request->senha);

        if (!$certs) {
            return back()->with('error', 'Não foi possível abrir o certificado. Confira se é o arquivo .pfx/.p12 e a senha.');
        }

        $info = openssl_x509_parse($certs['cert']);
        $cfg = NfcomConfiguracao::atual();
        $titular = $info['subject']['CN'] ?? '';

        if ($cfg->cnpj && !str_contains(preg_replace('/\D/', '', $titular), $cfg->cnpj)) {
            return back()->with('error', "Este certificado é de \"{$titular}\", que não parece ser do CNPJ {$cfg->cnpj} configurado.");
        }

        $pasta = storage_path('app/certificados/nfcom');
        File::ensureDirectoryExists($pasta, 0700);
        file_put_contents("{$pasta}/cert.pem", $certs['cert'] . implode('', $certs['extracerts'] ?? []));
        file_put_contents("{$pasta}/key.pem", $certs['pkey']);
        @chmod("{$pasta}/cert.pem", 0600);
        @chmod("{$pasta}/key.pem", 0600);

        $cfg->fill([
            'certificado' => "{$pasta}/cert.pem",
            'chave' => "{$pasta}/key.pem",
            'certificado_validade' => date('Y-m-d', $info['validTo_time_t']),
            'certificado_titular' => mb_substr($titular, 0, 250),
        ])->save();

        return back()->with('success', "Certificado instalado: {$titular}, válido até " . date('d/m/Y', $info['validTo_time_t']) . '.');
    }

    /**
     * Busca os dados da empresa pelo CNPJ (base pública da Receita):
     * BrasilAPI para cadastro/endereço e CNPJ.ws para a Inscrição Estadual.
     */
    public function buscarCnpj(string $cnpj)
    {
        $cnpj = preg_replace('/\D/', '', $cnpj);

        if (!\App\Http\Controllers\DesbloqueioPublicoController::documentoValido($cnpj) || strlen($cnpj) !== 14) {
            return response()->json(['erro' => 'CNPJ inválido.'], 422);
        }

        $dados = Cache::remember('cnpj:' . $cnpj, now()->addDay(), function () use ($cnpj) {
            $r = [];

            try {
                $b = Http::timeout(15)->acceptJson()->get("https://brasilapi.com.br/api/cnpj/v1/{$cnpj}");

                if ($b->successful()) {
                    $j = $b->json();
                    $tipo = trim((string) ($j['descricao_tipo_de_logradouro'] ?? ''));
                    $logr = trim((string) ($j['logradouro'] ?? ''));

                    $r = [
                        'razao_social' => $j['razao_social'] ?? null,
                        'nome_fantasia' => $j['nome_fantasia'] ?? null,
                        'logradouro' => ($tipo && !str_starts_with(mb_strtoupper($logr), mb_strtoupper($tipo)) ? "{$tipo} " : '') . $logr,
                        'numero' => $j['numero'] ?? null,
                        'complemento' => $j['complemento'] ?? null,
                        'bairro' => $j['bairro'] ?? null,
                        'municipio' => $j['municipio'] ?? null,
                        'codigo_municipio' => isset($j['codigo_municipio_ibge']) ? (string) $j['codigo_municipio_ibge'] : null,
                        'uf' => $j['uf'] ?? null,
                        'cep' => $j['cep'] ?? null,
                        'telefone' => $j['ddd_telefone_1'] ?? null,
                        'email' => $j['email'] ?? null,
                        'crt' => array_key_exists('opcao_pelo_simples', $j) ? ($j['opcao_pelo_simples'] ? 1 : 3) : null,
                        'situacao' => $j['descricao_situacao_cadastral'] ?? null,
                    ];
                }
            } catch (Throwable $e) {
                // tenta a outra base
            }

            try {
                $w = Http::timeout(15)->acceptJson()->get("https://publica.cnpj.ws/cnpj/{$cnpj}");

                if ($w->successful()) {
                    $j = $w->json();
                    $e = $j['estabelecimento'] ?? [];
                    $uf = $r['uf'] ?? ($e['estado']['sigla'] ?? null);

                    $ie = collect($e['inscricoes_estaduais'] ?? [])
                        ->first(fn ($i) => ($i['ativo'] ?? false) && ($i['estado']['sigla'] ?? null) === $uf);
                    $r['ie'] = $ie['inscricao_estadual'] ?? null;

                    // Se a BrasilAPI falhou, usa esta base para o resto
                    $r += [
                        'razao_social' => $j['razao_social'] ?? null,
                        'nome_fantasia' => $e['nome_fantasia'] ?? null,
                        'logradouro' => trim(($e['tipo_logradouro'] ?? '') . ' ' . ($e['logradouro'] ?? '')),
                        'numero' => $e['numero'] ?? null,
                        'complemento' => $e['complemento'] ?? null,
                        'bairro' => $e['bairro'] ?? null,
                        'municipio' => $e['cidade']['nome'] ?? null,
                        'codigo_municipio' => isset($e['cidade']['ibge_id']) ? (string) $e['cidade']['ibge_id'] : null,
                        'uf' => $uf,
                        'cep' => $e['cep'] ?? null,
                        'telefone' => trim(($e['ddd1'] ?? '') . ($e['telefone1'] ?? '')) ?: null,
                        'email' => $e['email'] ?? null,
                        'crt' => isset($j['simples']['simples']) ? ($j['simples']['simples'] === 'Sim' ? 1 : 3) : null,
                    ];
                }
            } catch (Throwable $e) {
                // sem IE
            }

            return $r;
        });

        if (empty($dados['razao_social'])) {
            Cache::forget('cnpj:' . $cnpj);

            return response()->json(['erro' => 'Não foi possível consultar este CNPJ agora. Preencha manualmente ou tente de novo em 1 minuto.'], 404);
        }

        // Limites de tamanho da NFCom
        foreach ($dados as $k => $v) {
            if (is_string($v)) {
                $dados[$k] = trim(mb_substr(trim(preg_replace('/\s+/', ' ', $v)), 0, 60));
            }
        }

        return response()->json($dados);
    }

    public function testar(NFComService $service)
    {
        try {
            return back()->with('success', 'SEFAZ (' . ($service->config()->ambiente == 1 ? 'produção' : 'homologação') . '): ' . $service->statusServico());
        } catch (Throwable $e) {
            return back()->with('error', 'Falha ao consultar a SEFAZ: ' . $e->getMessage());
        }
    }
}
