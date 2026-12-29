<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/** E-mail para a contabilidade com o .zip do período em anexo. */
class ContabilidadePeriodo extends Mailable
{
    use Queueable;

    public function __construct(
        public string $periodo,
        public string $resumo,
        private string $arquivo,
        private string $nomeArquivo,
    ) {
    }

    public function build()
    {
        return $this->subject('Contabilidade - recebimentos e notas de ' . $this->periodo)
            ->text('emails.contabilidade_periodo')
            ->attach($this->arquivo, ['as' => $this->nomeArquivo, 'mime' => 'application/zip']);
    }
}
