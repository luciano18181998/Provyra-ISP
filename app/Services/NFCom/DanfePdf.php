<?php

namespace App\Services\NFCom;

use App\Models\NotaFiscal;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

/** DANFE-COM em PDF (mesma página do sistema, com o QR Code gerado no servidor). */
class DanfePdf
{
    public function __construct(private NFComService $service)
    {
    }

    /**
     * Logo do provedor (public/img/logo.png) embutido na nota, em data URI.
     * Usa uma cópia reduzida (240 px) em storage/app, refeita quando o logo muda. Sem logo, null.
     */
    public static function logo(): ?string
    {
        $origem = public_path('img/logo.png');
        if (!is_file($origem)) {
            return null;
        }

        $copia = storage_path('app/danfe-logo.png');
        if (!is_file($copia) || filemtime($copia) < filemtime($origem)) {
            try {
                $img = function_exists('imagecreatefrompng') ? @imagecreatefrompng($origem) : false;
                if ($img) {
                    $lado = 240;
                    $nova = imagecreatetruecolor($lado, (int) round(imagesy($img) * $lado / imagesx($img)));
                    imagealphablending($nova, false);
                    imagesavealpha($nova, true);
                    imagecopyresampled($nova, $img, 0, 0, 0, 0, imagesx($nova), imagesy($nova), imagesx($img), imagesy($img));
                    imagepng($nova, $copia, 9);
                } else {
                    copy($origem, $copia);
                }
            } catch (\Throwable) {
                $copia = $origem;
            }
        }

        return 'data:image/png;base64,' . base64_encode((string) file_get_contents($copia));
    }

    public function gerar(NotaFiscal $nota): string
    {
        if (!in_array($nota->status, ['autorizada', 'cancelada'], true) || !$nota->chave) {
            throw new RuntimeException('A nota ' . $nota->numero . ' ainda não foi autorizada.');
        }

        $nota->loadMissing('cliente');
        $qr = $this->service->qrCode($nota->chave, (int) $nota->ambiente);

        $html = view('notas.danfe', [
            'nota' => $nota,
            'cfg' => $this->service->config(),
            'qr' => $qr,
            'qrImagem' => $this->qrPng($qr),
            'pdf' => true, // sem o botão "Imprimir" dentro do PDF
        ])->render();

        $opcoes = new Options();
        $opcoes->setIsRemoteEnabled(false);      // não busca nada na internet
        $opcoes->setIsJavascriptEnabled(false);
        $opcoes->setIsPhpEnabled(false);
        $opcoes->setDefaultFont('DejaVu Sans');  // acentos
        $opcoes->setChroot([base_path('vendor/dompdf/dompdf')]);
        $opcoes->setTempDir(sys_get_temp_dir());

        $pdf = new Dompdf($opcoes);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    public static function nomeArquivo(NotaFiscal $nota): string
    {
        return 'NFCom-' . $nota->numero . '-' . ($nota->chave ?: $nota->id);
    }

    private function qrPng(string $conteudo): string
    {
        $opcoes = new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'eccLevel' => EccLevel::M,
            'scale' => 4,
            'quietzoneSize' => 2,
            'outputBase64' => true,
        ]);

        return (new QRCode($opcoes))->render($conteudo);
    }
}
