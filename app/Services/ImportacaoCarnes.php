<?php

namespace App\Services;

use App\Models\Cliente;
use App\Services\Bancos\Asaas;
use App\Services\Bancos\BancoFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * Traz os carnês que já existem no Asaas e no Sicoob (criados pelo sistema antigo).
 *
 * - Não registra nada no banco: só LÊ das APIs e grava aqui.
 * - Cliente que não existe aqui é criado só com o que o banco tem (nome, CPF, contato, endereço).
 * - Grava direto na tabela (sem eventos): parcela antiga paga NÃO vira nota automática.
 * - Tudo fica marcado com importado_em, para poder desfazer.
 */
class ImportacaoCarnes
{
    private Carbon $agora;
    private array $rel = [
        'clientes_novos' => 0, 'clientes_ligados' => 0,
        'asaas_carnes' => 0, 'asaas_parcelas' => 0, 'asaas_ja_existiam' => 0, 'asaas_por_status' => [],
        'sicoob_cpfs' => 0, 'sicoob_carnes' => 0, 'sicoob_parcelas' => 0, 'sicoob_ja_existiam' => 0, 'sicoob_baixados_ignorados' => 0, 'sicoob_por_status' => [],
        'avisos' => [],
    ];

    /** CPF => id do cliente (inclui os criados nesta importação; na simulação, ids negativos) */
    private array $porCpf = [];

    /** CPFs a mais para procurar no Sicoob (clientes que ainda não estão no sistema) */
    private array $cpfsExtras = [];

    public function comCpfs(array $cpfs): self
    {
        foreach ($cpfs as $c) {
            $d = self::digitos($c);
            if (in_array(strlen($d), [11, 14], true)) {
                $this->cpfsExtras[$d] = true;
            }
        }

        return $this;
    }
    private int $falsoId = 0;

    public function __construct(private bool $gravar = false)
    {
        $this->agora = now();
    }

    public function executar(bool $asaas = true, bool $sicoob = true, ?callable $log = null): array
    {
        $log ??= fn ($m) => null;

        foreach (Cliente::get(['id', 'cpf']) as $c) {
            $cpf = self::digitos($c->cpf);
            if ($cpf !== '') {
                $this->porCpf[$cpf] ??= $c->id;
            }
        }

        $run = function () use ($asaas, $sicoob, $log) {
            if ($asaas) {
                $log('Asaas: lendo clientes e cobranças...');
                $this->asaas($log);
            }
            if ($sicoob) {
                $log('Sicoob: consultando boletos por CPF...');
                $this->sicoob($log);
            }
        };

        $this->gravar ? DB::transaction($run) : $run();

        $this->rel['lote'] = $this->agora->format('Y-m-d H:i:s');

        return $this->rel;
    }

    // ------------------------------------------------------------------ Asaas

    private function asaas(callable $log): void
    {
        $http = Http::withHeaders(['accept' => 'application/json', 'access_token' => Asaas::chave()])->timeout(60)->retry(2, 2000);
        $clientes = [];
        foreach ($this->paginar($http, '/customers') as $c) {
            $clientes[$c['id']] = $c;
        }

        $parcelas = array_filter($this->paginar($http, '/payments'), fn ($p) => !empty($p['installment']) && empty($p['deleted']));
        $log('  ' . count($clientes) . ' clientes, ' . count($parcelas) . ' parcelas de carnê');

        $jaExistem = DB::table('asaas_carnes')->whereNotNull('asaas_payment_id')->pluck('asaas_payment_id')->flip();
        $grupos = collect($parcelas)->groupBy('installment');

        foreach ($grupos as $installment => $lista) {
            $lista = $lista->sortBy(fn ($p) => ($p['installmentNumber'] ?? 0) . '|' . $p['dueDate'])->values();
            $cust = $clientes[$lista[0]['customer']] ?? null;

            if (!$cust) {
                $this->rel['avisos'][] = "Asaas: carnê {$installment} de um cliente que não veio na lista (ignorado)";
                continue;
            }

            $clienteId = $this->cliente(self::digitos($cust['cpfCnpj'] ?? ''), $this->dadosAsaas($cust), $cust['id'], (float) $lista[0]['value']);
            if (!$clienteId) {
                continue;
            }

            $total = $lista->count();
            $novas = 0;

            foreach ($lista as $i => $p) {
                if (isset($jaExistem[$p['id']])) {
                    $this->rel['asaas_ja_existiam']++;
                    continue;
                }

                $st = (string) ($p['status'] ?? 'PENDING');
                $this->rel['asaas_por_status'][$st] = ($this->rel['asaas_por_status'][$st] ?? 0) + 1;
                $pago = $p['clientPaymentDate'] ?? $p['paymentDate'] ?? null;
                $novas++;

                $this->gravar && DB::table('asaas_carnes')->insert([
                    'cliente_id' => $clienteId,
                    'asaas_customer_id' => $cust['id'],
                    'asaas_payment_id' => $p['id'],
                    'asaas_installment_id' => $installment,
                    'parcela' => (int) ($p['installmentNumber'] ?? $i + 1),
                    'quantidade_parcelas' => max($total, (int) ($p['installmentNumber'] ?? 0)),
                    'valor' => $p['value'],
                    'vencimento' => $p['dueDate'],
                    'status' => $st,
                    'boleto_url' => $p['bankSlipUrl'] ?? null,
                    'invoice_url' => $p['invoiceUrl'] ?? null,
                    'data_pagamento' => $pago,
                    'valor_pago' => $pago ? $p['value'] : null,
                    'importado_em' => $this->agora,
                    'created_at' => $this->agora,
                    'updated_at' => $this->agora,
                ]);
            }

            if ($novas) {
                $this->rel['asaas_carnes']++;
                $this->rel['asaas_parcelas'] += $novas;
            }
        }
    }

    private function paginar($http, string $caminho): array
    {
        $tudo = [];
        $offset = 0;

        do {
            $r = $http->get(Asaas::url() . $caminho, ['limit' => 100, 'offset' => $offset]);
            if (!$r->successful()) {
                throw new RuntimeException("Asaas {$caminho}: HTTP {$r->status()}");
            }
            array_push($tudo, ...($r->json('data') ?? []));
            $offset += 100;
        } while ($r->json('hasMore') && $offset < 50000);

        return $tudo;
    }

    private function dadosSicoob(array $p): array
    {
        return [
            'nome' => $p['nome'] ?? null,
            'email' => $p['email'][0] ?? (is_string($p['email'] ?? null) ? $p['email'] : null),
            'rua' => $p['endereco'] ?? null,
            'bairro' => $p['bairro'] ?? null,
            'cep' => self::cep($p['cep'] ?? ''),
            'cidade' => $p['cidade'] ?? null,
            'uf' => $p['uf'] ?? null,
        ];
    }

    private function dadosAsaas(array $c): array
    {
        return [
            'nome' => $c['name'] ?? null,
            'email' => $c['email'] ?? null,
            'telefone' => self::digitos($c['mobilePhone'] ?? '') ?: self::digitos($c['phone'] ?? ''),
            'rua' => $c['address'] ?? null,
            'numero_casa' => $c['addressNumber'] ?? null,
            'complemento' => $c['complement'] ?? null,
            'bairro' => $c['province'] ?? null,
            'cep' => self::cep($c['postalCode'] ?? ''),
            'cidade' => $c['cityName'] ?? null,
            'uf' => $c['state'] ?? null,
        ];
    }

    // ----------------------------------------------------------------- Sicoob

    private function sicoob(callable $log): void
    {
        $service = BancoFactory::make('sicoob');
        if (!$service->ativo()) {
            $this->rel['avisos'][] = 'Sicoob não está ativo: pulado.';
            return;
        }

        $api = new ReflectionMethod($service, 'api');
        $api->setAccessible(true);
        $url = new ReflectionMethod($service, 'url');
        $url->setAccessible(true);
        $cfg = new ReflectionProperty($service, 'config');
        $cfg->setAccessible(true);
        $numeroCliente = $cfg->getValue($service)['numero_cliente'];
        $base = $url->invoke($service, 'api');

        $jaExistem = DB::table('banco_boletos')->where('banco', 'sicoob')->whereNotNull('nosso_numero')->pluck('nosso_numero')->map(fn ($n) => (string) $n)->flip();

        $consultar = $this->porCpf;
        foreach (array_keys($this->cpfsExtras) as $extra) {
            if (!isset($consultar[$extra])) {
                $consultar[(string) $extra] = null; // cria o cliente só se achar boleto
            }
        }

        foreach ($consultar as $cpf => $clienteId) {
            $cpf = str_pad((string) $cpf, strlen((string) $cpf) > 11 ? 14 : 11, '0', STR_PAD_LEFT);
            if (!in_array(strlen((string) $cpf), [11, 14], true)) {
                continue;
            }

            $this->rel['sicoob_cpfs']++;
            $boletos = [];

            // 1 = em aberto, 3 = liquidado (pago). 2 = baixado (cancelado) não interessa.
            foreach ([1, 3] as $sit) {
                try {
                    $r = $api->invoke($service)->get($base . '/pagadores/' . $cpf . '/boletos', ['numeroCliente' => $numeroCliente, 'codigoSituacao' => $sit]);
                } catch (Throwable $e) {
                    $this->rel['avisos'][] = 'Sicoob: falha ao consultar um CPF (' . Str::limit($e->getMessage(), 80) . ')';
                    continue;
                }
                if ($r->status() === 204) {
                    continue;
                }
                if (!$r->successful()) {
                    $this->rel['avisos'][] = "Sicoob: HTTP {$r->status()} ao consultar um CPF";
                    continue;
                }
                array_push($boletos, ...($r->json('resultado') ?? []));
                usleep(150000);
            }

            // Mesmo carnê = mesma data de emissão e mesmo valor
            $grupos = collect($boletos)->groupBy(fn ($b) => ($b['dataEmissao'] ?? '') . '|' . ($b['valor'] ?? ''));

            foreach ($grupos as $lista) {
                $lista = $lista->sortBy(fn ($b) => sprintf('%05d', $b['numeroParcela'] ?? 0) . ($b['dataVencimento'] ?? ''))->values();
                $total = max($lista->count(), (int) $lista->max('numeroParcela'));
                $uuid = (string) Str::uuid();
                $novas = 0;

                foreach ($lista as $i => $b) {
                    $nn = (string) ($b['nossoNumero'] ?? '');
                    if ($nn !== '' && isset($jaExistem[$nn])) {
                        $this->rel['sicoob_ja_existiam']++;
                        continue;
                    }

                    // Boleto que ESTE sistema registrou (seuNumero = id com zeros) e depois foi apagado aqui:
                    // não volta (ex.: carnê excluído cuja baixa o banco ainda está processando)
                    $seu = (string) ($b['seuNumero'] ?? '');
                    if (preg_match('/^0{3,}\d+$/', $seu) && strlen($seu) === 10 && (int) $seu < $this->proximoIdBoleto()) {
                        $this->rel['sicoob_deste_sistema_ignorados'] = ($this->rel['sicoob_deste_sistema_ignorados'] ?? 0) + 1;
                        continue;
                    }

                    $sitTxt = strtoupper((string) ($b['situacaoBoleto'] ?? ''));
                    if (str_contains($sitTxt, 'BAIX')) {
                        $this->rel['sicoob_baixados_ignorados']++;
                        continue;
                    }
                    $st = str_contains($sitTxt, 'LIQUID') ? 'RECEIVED' : 'PENDING';
                    $this->rel['sicoob_por_status'][$st] = ($this->rel['sicoob_por_status'][$st] ?? 0) + 1;
                    $novas++;

                    if ($clienteId === null) {
                        $clienteId = $this->cliente($cpf, $this->dadosSicoob($b['pagador'] ?? []), null, (float) $b['valor']);
                        if (!$clienteId) {
                            continue;
                        }
                    }

                    if ($this->gravar && $clienteId > 0) {
                        DB::table('banco_boletos')->insert([
                            'cliente_id' => $clienteId,
                            'banco' => 'sicoob',
                            'carne_uuid' => $uuid,
                            'parcela' => (int) ($b['numeroParcela'] ?? $i + 1),
                            'quantidade_parcelas' => $total,
                            'seu_numero' => $b['seuNumero'] ?? null,
                            'nosso_numero' => $nn ?: null,
                            'id_externo' => $nn ?: null,
                            'linha_digitavel' => isset($b['linhaDigitavel']) ? preg_replace('/\D/', '', $b['linhaDigitavel']) : null,
                            'codigo_barras' => isset($b['codigoBarras']) ? substr(preg_replace('/\D/', '', $b['codigoBarras']), 0, 48) : null,
                            'pix_copia_cola' => $b['qrCode'] ?? null,
                            'valor' => $b['valor'],
                            'vencimento' => $b['dataVencimento'],
                            'status' => $st,
                            'valor_pago' => $st === 'RECEIVED' ? $b['valor'] : null,
                            'resposta_banco' => json_encode(['resultado' => $b, 'importado' => true]),
                            'importado_em' => $this->agora,
                            'created_at' => $this->agora,
                            'updated_at' => $this->agora,
                        ]);
                    }
                }

                if ($novas) {
                    $this->rel['sicoob_carnes']++;
                    $this->rel['sicoob_parcelas'] += $novas;
                }
            }
        }

        $log('  ' . $this->rel['sicoob_cpfs'] . ' CPFs consultados');
    }

    // ---------------------------------------------------------------- Clientes

    /** Acha o cliente pelo CPF ou cria um com os dados do banco. Devolve o id. */
    private function cliente(string $cpf, array $dados, ?string $asaasId, float $valor): ?int
    {
        if (!in_array(strlen($cpf), [11, 14], true)) {
            $this->rel['avisos'][] = 'Cliente "' . ($dados['nome'] ?? '?') . '" sem CPF/CNPJ válido no Asaas: carnê não importado';
            return null;
        }

        if (isset($this->porCpf[$cpf])) {
            $id = $this->porCpf[$cpf];
            if ($this->gravar && $id > 0 && $asaasId) {
                $n = DB::table('clientes')->where('id', $id)->where(fn ($q) => $q->whereNull('asaas_customer_id')->orWhere('asaas_customer_id', ''))
                    ->update(['asaas_customer_id' => $asaasId, 'updated_at' => $this->agora]);
                $this->rel['clientes_ligados'] += $n;
            }

            return $id;
        }

        $this->rel['clientes_novos']++;

        if (!$this->gravar) {
            return $this->porCpf[$cpf] = --$this->falsoId;
        }

        $id = DB::table('clientes')->insertGetId(array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $dados) + [
            'cpf' => \App\Services\Bancos\CarnePdf::formatarDoc($cpf),
            'asaas_customer_id' => $asaasId,
            'valor_plano' => $valor > 0 ? $valor : null,
            'forma_pagamento' => null,
            'importado_em' => $this->agora,
            'created_at' => $this->agora,
            'updated_at' => $this->agora,
        ]);

        return $this->porCpf[$cpf] = $id;
    }

    // ----------------------------------------------------------------- Desfazer

    /** Apaga o que uma importação trouxe (clientes só se não ganharam PPPoE, nota ou outra cobrança). */
    public static function desfazer(string $lote): array
    {
        return DB::transaction(function () use ($lote) {
            $r = [
                'asaas_carnes' => DB::table('asaas_carnes')->where('importado_em', $lote)->delete(),
                'banco_boletos' => DB::table('banco_boletos')->where('importado_em', $lote)->delete(),
            ];

            $ids = DB::table('clientes')->where('importado_em', $lote)->pluck('id');
            $presos = collect();
            foreach (['pppoes' => 'cliente_id', 'asaas_carnes' => 'cliente_id', 'banco_boletos' => 'cliente_id', 'notas_fiscais' => 'cliente_id'] as $t => $col) {
                if (DB::getSchemaBuilder()->hasTable($t) && DB::getSchemaBuilder()->hasColumn($t, $col)) {
                    $presos = $presos->merge(DB::table($t)->whereIn($col, $ids)->pluck($col));
                }
            }
            $r['clientes'] = DB::table('clientes')->whereIn('id', $ids->diff($presos))->delete();
            $r['clientes_mantidos'] = $ids->intersect($presos)->unique()->count();

            return $r;
        });
    }

    private ?int $proxId = null;

    private function proximoIdBoleto(): int
    {
        return $this->proxId ??= (int) DB::selectOne("select auto_increment a from information_schema.tables where table_schema = database() and table_name = 'banco_boletos'")->a;
    }

    public static function digitos($v): string
    {
        return preg_replace('/\D/', '', (string) $v);
    }

    private static function cep($v): ?string
    {
        $d = self::digitos($v);

        return strlen($d) === 8 ? substr($d, 0, 5) . '-' . substr($d, 5) : ($d ?: null);
    }
}
