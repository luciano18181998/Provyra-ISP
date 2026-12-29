<?php

namespace App\Mail;

use App\Models\Cliente;
use App\Models\NotaFiscal;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/** Nota fiscal (NFCom) para o cliente: PDF do DANFE + XML em anexo. */
class NotaFiscalCliente extends Mailable
{
    use Queueable;

    public function __construct(
        public NotaFiscal $nota,
        public Cliente $cliente,
        private string $pdf,
        private string $nomeArquivo,
        public string $link,
    ) {
    }

    public function build()
    {
        $empresa = optional(\App\Models\NfcomConfiguracao::first())->razao_social ?: config('app.name');

        return $this->subject('Nota fiscal nº ' . $this->nota->numero . ' - ' . $empresa)
            ->text('emails.nota_fiscal_cliente', ['empresa' => $empresa])
            ->attachData($this->pdf, $this->nomeArquivo . '.pdf', ['mime' => 'application/pdf'])
            ->attachData((string) $this->nota->xml, $this->nomeArquivo . '.xml', ['mime' => 'application/xml']);
    }
}
