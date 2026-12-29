<?php

namespace App\Services\Bancos;

use App\Models\BancoBoleto;
use App\Models\NfcomConfiguracao;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Carnê em PDF com 3 boletos por folha A4 (canhoto + ficha de compensação),
 * montado com a linha digitável, o código de barras e o Pix que o banco
 * devolveu no registro. Não chama o banco.
 */
class CarnePdf
{
    /** Código do banco com dígito, como sai na ficha. */
    public const CODIGOS = ['sicoob' => '756-0', 'itau' => '341-7', 'bradesco' => '237-2'];

    /** Parcelas de um carnê que podem ser impressas (registradas e não canceladas). */
    public static function parcelas(string $carneUuid, bool $soAbertas = false): Collection
    {
        return BancoBoleto::with('cliente')
            ->where('carne_uuid', $carneUuid)
            ->whereNotNull('linha_digitavel')
            ->whereNotIn('status', ['CANCELED', 'CANCELLED', 'DELETED', 'ERROR', 'REFUNDED'])
            ->when($soAbertas, fn ($q) => $q->whereNotIn('status', ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH']))
            ->orderBy('parcela')
            ->get();
    }

    public function gerar(Collection $parcelas): string
    {
        if ($parcelas->isEmpty()) {
            throw new RuntimeException('Nenhuma parcela registrada no banco para imprimir.');
        }

        $empresa = NfcomConfiguracao::first();
        $boletos = $parcelas->map(fn (BancoBoleto $b) => $this->dados($b, $empresa))->all();

        $html = view('boletos_bancos.carne_pdf', ['paginas' => array_chunk($boletos, 3)])->render();

        $opcoes = new Options();
        $opcoes->setIsRemoteEnabled(false);
        $opcoes->setIsJavascriptEnabled(false);
        $opcoes->setIsPhpEnabled(false);
        $opcoes->setDefaultFont('DejaVu Sans');
        $opcoes->setChroot([base_path('vendor/dompdf/dompdf')]);
        $opcoes->setTempDir(sys_get_temp_dir());

        $pdf = new Dompdf($opcoes);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    private function dados(BancoBoleto $b, ?NfcomConfiguracao $e): array
    {
        $r = $b->resposta_banco['resultado'] ?? $b->resposta_banco ?? [];
        $c = $b->cliente;
        $barras = preg_replace('/\D/', '', (string) $b->codigo_barras);

        $endereco = trim(implode(', ', array_filter([$c->rua ?? null, $c->numero_casa ?? null, $c->complemento ?? null])));
        $cidade = trim(($c->cidade ?: config('bancos.cidade_padrao')) . '/' . strtoupper((string) ($c->uf ?: config('bancos.uf_padrao'))), '/');

        $multa = (float) ($r['valorMulta'] ?? config('bancos.multa_percentual'));
        $juros = (float) ($r['valorJurosMora'] ?? config('bancos.juros_mes_percentual'));
        $limite = !empty($r['dataLimitePagamento']) ? date('d/m/Y', strtotime($r['dataLimitePagamento'])) : null;

        $instrucoes = array_filter([
            $multa > 0 ? 'Após o vencimento cobrar multa de ' . $this->num($multa) . '%' : null,
            $juros > 0 ? 'Juros de ' . $this->num($juros) . '% ao mês após o vencimento' : null,
            $limite ? 'Não receber após ' . $limite : null,
            'Internet - parcela ' . $b->parcela . '/' . $b->quantidade_parcelas,
        ]);

        return [
            'banco' => $b->banco,
            'nome_banco' => $b->nome_banco,
            'codigo_banco' => self::CODIGOS[$b->banco] ?? '',
            'linha' => self::formatarLinha((string) $b->linha_digitavel),
            'barras' => strlen($barras) === 44 ? self::barrasPng($barras) : null,
            'pix' => $b->pix_copia_cola ? self::qrPng($b->pix_copia_cola) : null,
            'parcela' => $b->parcela . '/' . $b->quantidade_parcelas,
            'vencimento' => $b->vencimento->format('d/m/Y'),
            'valor' => number_format((float) $b->valor, 2, ',', '.'),
            'nosso_numero' => $b->nosso_numero,
            'numero_documento' => $b->seu_numero,
            'data_documento' => !empty($r['dataEmissao']) ? date('d/m/Y', strtotime($r['dataEmissao'])) : optional($b->created_at)->format('d/m/Y'),
            'agencia_codigo' => $this->agenciaCodigo($b, $barras, $r),
            'especie_doc' => $r['codigoEspecieDocumento'] ?? 'DM',
            'aceite' => isset($r['aceite']) ? ($r['aceite'] ? 'S' : 'N') : 'N',
            'beneficiario' => $e ? trim(($e->razao_social ?: $e->nome_fantasia) . ' - CNPJ ' . self::formatarDoc((string) $e->cnpj)) : '',
            'beneficiario_end' => $e ? trim("{$e->logradouro}, {$e->numero} - {$e->bairro} - {$e->municipio}/{$e->uf} - CEP {$e->cep}") : '',
            'pagador' => trim(($c->nome ?? '') . ' - CPF/CNPJ ' . self::formatarDoc((string) ($c->cpf ?? ''))),
            'pagador_end' => trim($endereco . ' - ' . ($c->bairro ?? '') . ' - ' . $cidade . ' - CEP ' . ($c->cep ?? ''), ' -'),
            'instrucoes' => $instrucoes,
        ];
    }

    /** Agência / código do beneficiário. No Sicoob a cooperativa está no campo livre do código de barras. */
    private function agenciaCodigo(BancoBoleto $b, string $barras, array $r): string
    {
        if ($b->banco === 'sicoob' && strlen($barras) === 44) {
            return substr($barras, 20, 4) . ' / ' . ($r['numeroCliente'] ?? substr($barras, 26, 7));
        }

        return (string) ($r['numeroCliente'] ?? '');
    }

    private function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
    }

    /** 47 dígitos -> 00000.00000 00000.000000 00000.000000 0 00000000000000 */
    public static function formatarLinha(string $linha): string
    {
        $d = preg_replace('/\D/', '', $linha);

        if (strlen($d) !== 47) {
            return $linha;
        }

        return substr($d, 0, 5) . '.' . substr($d, 5, 5) . '  ' . substr($d, 10, 5) . '.' . substr($d, 15, 6) . '  '
            . substr($d, 21, 5) . '.' . substr($d, 26, 6) . '  ' . substr($d, 32, 1) . '  ' . substr($d, 33);
    }

    public static function formatarDoc(string $doc): string
    {
        $d = preg_replace('/\D/', '', $doc);

        return match (strlen($d)) {
            11 => preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $d),
            14 => preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $d),
            default => $doc,
        };
    }

    /**
     * Código de barras Intercalado 2 de 5 (padrão FEBRABAN), em PNG base64.
     * Barra fina = 2 px, larga = 6 px (razão 1:3); impresso com 103 mm de largura.
     */
    public static function barrasPng(string $codigo): string
    {
        $padroes = ['00110', '10001', '01001', '11000', '00101', '10100', '01100', '00011', '10010', '01010'];
        $fina = 2;
        $larga = 6;
        $altura = 100;

        // elementos alternados barra/espaço: início = fina,fina,fina,fina
        $elementos = [$fina, $fina, $fina, $fina];

        for ($i = 0; $i < strlen($codigo); $i += 2) {
            $barras = $padroes[(int) $codigo[$i]];
            $espacos = $padroes[(int) $codigo[$i + 1]];

            for ($j = 0; $j < 5; $j++) {
                $elementos[] = $barras[$j] === '1' ? $larga : $fina;
                $elementos[] = $espacos[$j] === '1' ? $larga : $fina;
            }
        }

        // fim = larga (barra), fina (espaço), fina (barra)
        array_push($elementos, $larga, $fina, $fina);

        $img = imagecreate(array_sum($elementos), $altura);
        $branco = imagecolorallocate($img, 255, 255, 255);
        $preto = imagecolorallocate($img, 0, 0, 0);
        imagefill($img, 0, 0, $branco);

        $x = 0;
        foreach ($elementos as $n => $largura) {
            if ($n % 2 === 0) {
                imagefilledrectangle($img, $x, 0, $x + $largura - 1, $altura - 1, $preto);
            }
            $x += $largura;
        }

        ob_start();
        imagepng($img);
        imagedestroy($img);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    /** Linha digitável (47 dígitos) -> código de barras (44). null se não for boleto bancário. */
    public static function barrasDaLinha(string $linha): ?string
    {
        $d = preg_replace('/\D/', '', $linha);

        return strlen($d) === 47
            ? substr($d, 0, 4) . $d[32] . substr($d, 33, 14) . substr($d, 4, 5) . substr($d, 10, 10) . substr($d, 21, 10)
            : null;
    }

    public static function qrPng(string $conteudo, int $escala = 4, int $margem = 1): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'eccLevel' => EccLevel::M,
            'scale' => $escala,
            'quietzoneSize' => $margem,
            'outputBase64' => true,
        ])))->render($conteudo);
    }
}
