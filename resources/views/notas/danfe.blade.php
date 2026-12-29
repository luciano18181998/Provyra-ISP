<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>DANFE-COM {{ $nota->numero }}</title>
    <style>
        @page { size: A4; margin: 8mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #000; margin: 0; }
        .pagina { max-width: 200mm; margin: 0 auto; position: relative; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #000; padding: 3px 4px; vertical-align: top; }
        th { background: #eee; font-size: 9px; }
        .sem-borda td { border: none; }
        .titulo { font-weight: bold; font-size: 11px; }
        .caixa { background: #5bb5cf; color: #fff; text-align: center; font-size: 15px; font-weight: bold; padding: 8px; border-radius: 6px; }
        .caixa small { display: block; font-size: 14px; }
        .marca { position: absolute; top: 260px; left: 0; right: 0; text-align: center; font-size: 46px; color: rgba(220,0,0,.18); font-weight: bold; transform: rotate(-20deg); pointer-events: none; }
        .barra { margin: 6px 0; }
        .direita { text-align: right; }
        .no-print { text-align: center; padding: 10px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
@unless($pdf ?? false)<div class="no-print"><button onclick="window.print()">🖨️ Imprimir / Salvar PDF</button></div>@endunless
<div class="pagina">
    @if($nota->ambiente == 2)
        <div class="marca">SEM VALOR FISCAL<br><span style="font-size:24px;">EMITIDA EM HOMOLOGAÇÃO</span></div>
    @endif
    @if($nota->status === 'cancelada')
        <div class="marca" style="top: 420px;">CANCELADA</div>
    @endif

    @php $logoDanfe = \App\Services\NFCom\DanfePdf::logo(); @endphp
    <table>
        <tr>
            @if($logoDanfe)
                <td style="width: 26mm; text-align: center; vertical-align: middle; border-right: none; padding: 4px;">
                    <img src="{{ $logoDanfe }}" alt="" style="width: 21mm; height: 21mm;">
                </td>
            @endif
            <td style="width: {{ $logoDanfe ? '56%' : '70%' }}; vertical-align: middle;{{ $logoDanfe ? ' border-left: none;' : '' }}">
                <div class="titulo">{{ $cfg->razao_social }}</div>
                {{ $cfg->logradouro }}, {{ $cfg->numero }}{{ $cfg->complemento ? ', ' . $cfg->complemento : '' }}, {{ $cfg->bairro }}, {{ $cfg->cep }} - {{ $cfg->municipio }}, {{ $cfg->uf }}<br>
                <strong>CNPJ:</strong> {{ $cfg->cnpj }} &nbsp; <strong>Inscrição Estadual:</strong> {{ $cfg->ie }}<br>
                @if($cfg->email)<strong>E-mail:</strong> {{ $cfg->email }} &nbsp;@endif
                @if($cfg->telefone)<strong>Telefone:</strong> {{ $cfg->telefone }}@endif
            </td>
            <td style="text-align:center;">
                <div class="titulo">DANFE-COM</div>
                Documento Auxiliar da Nota Fiscal<br>Fatura de Serviços de Comunicação Eletrônica
            </td>
        </tr>
    </table>

    <table class="barra">
        <tr>
            <th style="width:40%;">DADOS DO DESTINATÁRIO</th><th style="width:20%;">QRCODE NF</th><th>DADOS FISCAIS</th>
        </tr>
        <tr>
            <td>
                <strong>NOME:</strong> {{ $nota->cliente->nome }}<br>
                <strong>CPF/CNPJ:</strong> {{ $nota->cliente->cpf }}<br>
                <strong>ENDEREÇO:</strong> {{ $nota->cliente->rua }}, {{ $nota->cliente->numero_casa ?: 'SN' }} {{ $nota->cliente->bairro }},
                {{ $nota->cliente->cep }} - {{ $nota->cliente->cidade ?: $cfg->municipio }}, {{ $nota->cliente->uf ?: $cfg->uf }}<br>
                <strong>CÓDIGO DO CLIENTE:</strong> {{ $nota->cliente_id }}<br>
                @if($nota->cliente->telefone)<strong>TELEFONE:</strong> {{ $nota->cliente->telefone }}<br>@endif
                <strong>COMPETÊNCIA:</strong> {{ substr($nota->competencia, 4, 2) }}/{{ substr($nota->competencia, 0, 4) }}
            </td>
            <td style="text-align:center;"><div id="qrcode">@if(!empty($qrImagem))<img src="{{ $qrImagem }}" alt="QR Code" style="width:110px;height:110px;">@endif</div></td>
            <td>
                <strong>NOTA FISCAL Nº:</strong> {{ str_pad($nota->numero, 9, '0', STR_PAD_LEFT) }}<br>
                <strong>SÉRIE:</strong> {{ str_pad($nota->serie, 3, '0', STR_PAD_LEFT) }}<br>
                <strong>DATA DE EMISSÃO:</strong> {{-- emitida_em já é gravado no horário de Brasília --}}{{ $nota->emitida_em ? $nota->emitida_em->format('d/m/Y H:i:s') : '' }}<br>
                <strong>PROTOCOLO DE AUTORIZAÇÃO:</strong> {{ $nota->protocolo }}<br>
                <strong>DATA DA AUTORIZAÇÃO:</strong> {{-- autorizada_em vem da SEFAZ (dhRecbto) e é gravado no horário de Brasília --}}{{ $nota->autorizada_em ? $nota->autorizada_em->format('d/m/Y H:i:s') : '' }}<br>
                <strong>CHAVE DE ACESSO:</strong><br>{{ $nota->chaveFormatada() }}<br>
                <strong>PERÍODO:</strong> {{ $nota->periodo_inicio->format('d/m/Y') }} a {{ $nota->periodo_fim->format('d/m/Y') }}
            </td>
        </tr>
    </table>

    <table class="sem-borda barra">
        <tr>
            <td style="width:33%; padding:0 4px 0 0;"><div class="caixa">REFERÊNCIA (ANO/MÊS):<small>{{ substr($nota->competencia, 0, 4) }}/{{ substr($nota->competencia, 4, 2) }}</small></div></td>
            <td style="width:33%; padding:0 4px;"><div class="caixa">VENCIMENTO:<small>{{ $nota->vencimento->format('d/m/Y') }}</small></div></td>
            <td style="width:33%; padding:0 0 0 4px;"><div class="caixa">TOTAL A PAGAR:<small>R$ {{ number_format($nota->valor, 2, ',', '.') }}</small></div></td>
        </tr>
    </table>

    @php
        $c = $cfg; $v = (float) $nota->valor;
        $trib = in_array($c->icms_modo, ['00', '90']);
        $icms = $trib ? round($v * $c->icms_aliquota / 100, 2) : 0;
        $pis = round($v * $c->pis_aliquota / 100, 2); $cofins = round($v * $c->cofins_aliquota / 100, 2);
        $fust = round($v * $c->fust_aliquota / 100, 2); $funttel = round($v * $c->funttel_aliquota / 100, 2);
        $brl = fn ($x) => 'R$ ' . number_format($x, 2, ',', '.');
    @endphp

    <table class="barra">
        <tr><th colspan="9">ITENS DA NOTA FISCAL</th></tr>
        <tr><th>ITEM</th><th>CFOP</th><th>UN</th><th>QUANT</th><th>PREÇO UNIT</th><th>VALOR TOTAL</th><th>PIS/COFINS</th><th>BC ICMS</th><th>ALÍQ ICMS</th></tr>
        <tr>
            <td>{{ $nota->descricao }}</td>
            <td>{{ (($nota->cliente->uf ?: $c->uf) === $c->uf ? '5' : '6') . substr($c->cfop, 1) }}</td>
            <td>UN</td><td>1,00</td><td>{{ $brl($v) }}</td><td>{{ $brl($v) }}</td>
            <td>{{ $brl($pis + $cofins) }}</td><td>{{ $brl($trib ? $v : 0) }}</td><td>{{ number_format($trib ? $c->icms_aliquota : 0, 2, ',', '.') }}%</td>
        </tr>
        @for($i = 0; $i < 5; $i++)<tr><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>@endfor
    </table>

    <table class="barra">
        <tr><th colspan="2">TOTAIS</th><th colspan="2">INFORMAÇÕES DOS TRIBUTOS</th><th>RESERVADO AO FISCO</th></tr>
        <tr><td>TOTAL DA NF:</td><td class="direita">{{ $brl($v) }}</td><td>PIS:</td><td class="direita">{{ $brl($pis) }}</td><td rowspan="5"></td></tr>
        <tr><td>BASE DE CÁLCULO:</td><td class="direita">{{ $brl($trib ? $v : 0) }}</td><td>COFINS:</td><td class="direita">{{ $brl($cofins) }}</td></tr>
        <tr><td>VALOR ICMS:</td><td class="direita">{{ $brl($icms) }}</td><td>FUST:</td><td class="direita">{{ $brl($fust) }}</td></tr>
        <tr><td>VALOR ISENTO:</td><td class="direita">{{ $brl($trib ? 0 : $v) }}</td><td>FUNTTEL:</td><td class="direita">{{ $brl($funttel) }}</td></tr>
        <tr><td>DESCONTO:</td><td class="direita">{{ $brl(0) }}</td><td></td><td></td></tr>
    </table>

    <table class="barra">
        <tr><th>INFORMAÇÕES COMPLEMENTARES</th></tr>
        <tr><td style="height: 50px;">
            {{ $c->info_complementar }}<br>
            Consulte a autenticidade em: https://dfe-portal.svrs.rs.gov.br/NFCom/Consulta — chave {{ $nota->chaveFormatada() }}
            @if($nota->status === 'cancelada')<br><strong>NOTA CANCELADA</strong> — protocolo {{ $nota->cancel_protocolo }}@endif
        </td></tr>
    </table>
</div>

@if(empty($qrImagem))
<script src="{{ asset('js/qrcode.js') }}"></script>
<script>
    var qr = qrcode(0, 'M');
    qr.addData(@json($qr));
    qr.make();
    document.getElementById('qrcode').innerHTML = qr.createSvgTag({ cellSize: 3, margin: 2 });
</script>
@endif
</body>
</html>
