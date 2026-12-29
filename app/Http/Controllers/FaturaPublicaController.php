<?php

namespace App\Http\Controllers;

use App\Models\AsaasCarne;
use App\Models\Configuracao;
use App\Services\Bancos\Asaas;
use App\Services\Bancos\CarnePdf;
use App\Support\FaturaLink;
use Carbon\Carbon;

/**
 * Página de uma fatura só (link assinado): QR Code do Pix, código de barras e botões de copiar. Sem CPF, nome completo
 * nem PDF do boleto (que traz esses dados): quem recebe um print do link não pode ver os dados do cliente.
 */
class FaturaPublicaController extends Controller
{
    public function mostrar(string $codigo)
    {
        $f = FaturaLink::achar($codigo);
        abort_unless($f && $f->cliente, 404);

        $asaas = $f instanceof AsaasCarne;
        $situacao = match (true) {
            in_array($f->status, ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'], true) => 'paga',
            in_array($f->status, ['PENDING', 'OVERDUE'], true) => 'aberta',
            default => 'indisponivel',
        };

        $pix = $linha = $barras = null;
        if ($situacao === 'aberta') {
            $cod = $asaas ? Asaas::codigos([$f])[$f->id] : ['pix' => $f->pix_copia_cola, 'linha' => $f->linha_digitavel];
            $pix = $cod['pix'] ?: null;
            $linha = $cod['linha'] ?: null;
            $barras = CarnePdf::barrasDaLinha((string) $linha);
        }

        return view('segunda_via.fatura', [
            'config' => Configuracao::first() ?? new Configuracao(),
            'nome' => explode(' ', trim($f->cliente->nome))[0],
            'situacao' => $situacao,
            'valor' => (float) $f->valor,
            'vencimento' => Carbon::parse($f->vencimento),
            'parcela' => $f->parcela . '/' . $f->quantidade_parcelas,
            'pix' => $pix,
            'qr' => $pix ? CarnePdf::qrPng($pix, 6) : null,
            'linha' => $linha,
            'barras' => $barras ? CarnePdf::barrasPng($barras) : null,
        ]);
    }
}
