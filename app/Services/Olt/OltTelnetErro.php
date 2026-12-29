<?php

namespace App\Services\Olt;

use RuntimeException;

/** Falha na conversa por Telnet, com a resposta bruta da OLT para mostrar na tela. */
class OltTelnetErro extends RuntimeException
{
    /** @param bool $pausar login recusado ou OLT travada: não tentar de novo logo em seguida */
    public function __construct(string $mensagem, public string $resposta = '', public bool $pausar = false)
    {
        parent::__construct($mensagem);
    }
}
