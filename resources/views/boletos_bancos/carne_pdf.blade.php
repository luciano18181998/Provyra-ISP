<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 6mm 6mm; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; color: #000; margin: 0; }
    .pagina { page-break-after: always; }
    .pagina:last-child { page-break-after: auto; }
    .boleto { position: relative; height: 94.5mm; border-bottom: 1px dashed #777; }
    .canhoto { position: absolute; left: 0; top: 2.5mm; width: 47mm; }
    .corte { position: absolute; left: 49.5mm; top: 0; height: 94mm; border-left: 1px dashed #777; }
    .ficha { position: absolute; left: 52mm; top: 2.5mm; width: 146mm; }
    .boleto.ultimo { border-bottom: none; }
    table { border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    .campo { border: 0.6px solid #000; padding: 0.4mm 1mm; height: 7.2mm; overflow: hidden; }
    .rot { font-size: 5.2pt; color: #333; display: block; line-height: 1.15; }
    .val { font-size: 7.6pt; line-height: 1.2; white-space: nowrap; overflow: hidden; }
    .dir { text-align: right; }
    .neg { font-weight: bold; }
    .topo td { border-bottom: 1.4px solid #000; vertical-align: bottom; padding-bottom: 0.6mm; }
    .banco { font-size: 11pt; font-weight: bold; }
    .codbanco { font-size: 11pt; font-weight: bold; text-align: center; border-left: 1.4px solid #000; border-right: 1.4px solid #000; }
    .linha { font-size: 8.4pt; font-weight: bold; text-align: right; white-space: nowrap; }
    .canhoto .campo { height: 6.8mm; }
    .instr { height: 19mm; font-size: 6.6pt; line-height: 1.35; }
    .pagador { border: 0.6px solid #000; padding: 0.6mm 1mm; height: 10mm; font-size: 6.8pt; line-height: 1.3; overflow: hidden; }
    .rodape { font-size: 5.6pt; text-align: right; }
    .pix { text-align: center; font-size: 5.6pt; padding-top: 1mm; }
</style>
</head>
<body>
@foreach($paginas as $pagina)
<div class="pagina">
    @foreach($pagina as $i => $b)
    <div class="boleto {{ $i === count($pagina) - 1 ? 'ultimo' : '' }}">
        <div class="corte"></div>
        {{-- ===== CANHOTO (fica com o cliente) ===== --}}
        <div class="canhoto">
            <table style="width: 47mm;" class="topo"><tr>
                <td style="width: 32mm;"><span class="banco">{{ strtoupper($b['nome_banco']) }}</span></td>
                <td style="width: 15mm;" class="dir neg">{{ $b['codigo_banco'] }}</td>
            </tr></table>
            <div style="font-size: 6pt; font-weight: bold; margin: 0.6mm 0;">RECIBO DO PAGADOR</div>
            <table style="width: 47mm;">
                <tr>
                    <td class="campo" style="width: 15.6mm;"><span class="rot">Parcela</span><div class="val neg">{{ $b['parcela'] }}</div></td>
                    <td class="campo" style="width: 26.6mm;"><span class="rot">Vencimento</span><div class="val neg">{{ $b['vencimento'] }}</div></td>
                </tr>
                <tr><td class="campo" colspan="2"><span class="rot">Agência / Código do beneficiário</span><div class="val">{{ $b['agencia_codigo'] }}</div></td></tr>
                <tr><td class="campo" colspan="2"><span class="rot">Nosso número</span><div class="val">{{ $b['nosso_numero'] }}</div></td></tr>
                <tr><td class="campo" colspan="2"><span class="rot">(=) Valor do documento</span><div class="val neg">R$ {{ $b['valor'] }}</div></td></tr>
                <tr><td class="campo" colspan="2"><span class="rot">(=) Valor cobrado</span><div class="val">&nbsp;</div></td></tr>
                <tr><td class="campo" colspan="2" style="height: 9mm;"><span class="rot">Pagador</span><div style="font-size: 6.2pt; line-height: 1.2;">{{ \Illuminate\Support\Str::limit($b['pagador'], 70) }}</div></td></tr>
            </table>
        </div>

        {{-- ===== FICHA DE COMPENSAÇÃO ===== --}}
        <div class="ficha">
            <table style="width: 146mm;" class="topo"><tr>
                <td style="width: 26mm;"><span class="banco">{{ strtoupper($b['nome_banco']) }}</span></td>
                <td class="codbanco" style="width: 16mm;">{{ $b['codigo_banco'] }}</td>
                <td class="linha" style="width: 104mm;">{{ $b['linha'] }}</td>
            </tr></table>
            <table style="width: 146mm;">
                <tr>
                    <td class="campo" style="width: 19.6mm;"><span class="rot">Data do documento</span><div class="val">{{ $b['data_documento'] }}</div></td>
                    <td class="campo" style="width: 21.6mm;"><span class="rot">Nº do documento</span><div class="val">{{ $b['numero_documento'] }}</div></td>
                    <td class="campo" style="width: 11.6mm;"><span class="rot">Espécie doc.</span><div class="val">{{ $b['especie_doc'] }}</div></td>
                    <td class="campo" style="width: 8.6mm;"><span class="rot">Aceite</span><div class="val">{{ $b['aceite'] }}</div></td>
                    <td class="campo" style="width: 34.6mm;"><span class="rot">Parcela</span><div class="val">{{ $b['parcela'] }}</div></td>
                    <td class="campo" style="width: 35.6mm;"><span class="rot">Vencimento</span><div class="val neg dir">{{ $b['vencimento'] }}</div></td>
                </tr>
                <tr>
                    <td class="campo" colspan="5"><span class="rot">Local de pagamento</span><div class="val">Pagável em qualquer banco ou lotérica até o vencimento</div></td>
                    <td class="campo"><span class="rot">Agência / Código do beneficiário</span><div class="val dir">{{ $b['agencia_codigo'] }}</div></td>
                </tr>
                <tr>
                    <td class="campo" colspan="5"><span class="rot">Beneficiário</span><div class="val" style="font-size: 7pt;">{{ $b['beneficiario'] }}</div></td>
                    <td class="campo"><span class="rot">Nosso número</span><div class="val dir">{{ $b['nosso_numero'] }}</div></td>
                </tr>
                <tr>
                    <td class="campo" colspan="5" rowspan="3" style="height: auto;">
                        <span class="rot">Instruções (texto de responsabilidade do beneficiário)</span>
                        <table style="width: 106mm;"><tr>
                            <td style="width: 80mm;"><div class="instr">
                                @foreach($b['instrucoes'] as $linha){{ $linha }}<br>@endforeach
                            </div></td>
                            @if($b['pix'])
                                <td style="width: 26mm; text-align: center; font-size: 5.4pt; line-height: 1.1;">
                                    <img src="{{ $b['pix'] }}" style="width: 18.5mm; height: 18.5mm;"><br>Pague com Pix
                                </td>
                            @endif
                        </tr></table>
                    </td>
                    <td class="campo"><span class="rot">(=) Valor do documento</span><div class="val neg dir">R$ {{ $b['valor'] }}</div></td>
                </tr>
                <tr><td class="campo"><span class="rot">(+) Multa / Juros</span><div class="val">&nbsp;</div></td></tr>
                <tr><td class="campo"><span class="rot">(=) Valor cobrado</span><div class="val">&nbsp;</div></td></tr>
            </table>
            <div class="pagador" style="width: 143.4mm;">
                <span class="rot">Pagador</span>
                {{ $b['pagador'] }}<br>{{ $b['pagador_end'] }}
            </div>
            <table style="width: 146mm; margin-top: 1.2mm;"><tr>
                <td style="width: 108mm;">
                    @if($b['barras'])
                        <img src="{{ $b['barras'] }}" style="width: 103mm; height: 13mm;">
                    @endif
                </td>
                <td style="width: 38mm;" class="rodape">Autenticação mecânica<br><b>Ficha de Compensação</b></td>
            </tr></table>
        </div>
    </div>
    @endforeach
</div>
@endforeach
</body>
</html>
