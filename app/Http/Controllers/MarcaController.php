<?php

namespace App\Http\Controllers;

/**
 * Ícones/logo padrão. Só é chamado quando o arquivo não existe em public/ (o nginx entrega o do provedor primeiro).
 * Cada provedor coloca os seus em public/app/ e public/img/logo.png (fora do Git).
 */
class MarcaController extends Controller
{
    public function imagem(string $arquivo)
    {
        $caminho = resource_path('marca-padrao/' . basename($arquivo));
        abort_unless(is_file($caminho), 404);

        return response()->file($caminho, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    public function logo()
    {
        return $this->imagem('logo.png');
    }
}
