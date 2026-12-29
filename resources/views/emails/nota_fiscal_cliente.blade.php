Olá, {{ trim(explode(' ', (string) $cliente->nome)[0]) }}!

Recebemos o seu pagamento. Obrigado!

Segue em anexo a nota fiscal do serviço de internet:
- Nota fiscal (NFCom) nº {{ $nota->numero }}, série {{ $nota->serie }}
- Valor: R$ {{ number_format((float) $nota->valor, 2, ',', '.') }}
- Referência: {{ substr($nota->competencia, 4, 2) }}/{{ substr($nota->competencia, 0, 4) }}

Arquivos anexos: PDF (para ver e imprimir) e XML (arquivo oficial).
Também pode abrir o PDF por este link: {{ $link }}

Chave de acesso: {{ $nota->chaveFormatada() }}

--
{{ $empresa }}
