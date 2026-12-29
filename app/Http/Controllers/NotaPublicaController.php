<?php

namespace App\Http\Controllers;

use App\Models\NotaFiscal;
use App\Services\NFCom\DanfePdf;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Links que o cliente recebe (e-mail/WhatsApp) para abrir a nota sem login.
 * As rotas exigem assinatura (middleware "signed"): só funciona o link gerado pelo sistema.
 */
class NotaPublicaController extends Controller
{
    private function nota(int $id): NotaFiscal
    {
        $nota = NotaFiscal::with('cliente')->findOrFail($id);
        abort_unless(in_array($nota->status, ['autorizada', 'cancelada'], true) && $nota->chave, 404);

        return $nota;
    }

    public function pdf(int $id, DanfePdf $danfe)
    {
        $nota = $this->nota($id);

        try {
            $pdf = $danfe->gerar($nota);
        } catch (Throwable $e) {
            Log::warning('Nota pública: falha ao gerar PDF da nota #' . $id . ': ' . $e->getMessage());
            abort(500, 'Não foi possível gerar o PDF agora. Tente de novo em alguns minutos.');
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . DanfePdf::nomeArquivo($nota) . '.pdf"',
            'Cache-Control' => 'private, max-age=0, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function xml(int $id)
    {
        $nota = $this->nota($id);
        abort_unless($nota->xml, 404);

        return response($nota->xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . DanfePdf::nomeArquivo($nota) . '.xml"',
            'Cache-Control' => 'private, max-age=0, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
