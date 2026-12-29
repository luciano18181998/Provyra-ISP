<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NfcomConfiguracao extends Model
{
    protected $table = 'nfcom_configuracoes';

    protected $guarded = ['id'];

    protected $casts = [
        'certificado_validade' => 'date',
    ];

    public const SERV_UTIL = [
        1 => 'Telefonia',
        2 => 'Comunicação de dados',
        3 => 'TV por assinatura',
        4 => 'Provimento de acesso à Internet',
        5 => 'Multimídia',
        6 => 'Outros',
        7 => 'Vários',
    ];

    public const ICMS_MODOS = [
        'SN' => 'Simples Nacional (ICMSSN - CST 90)',
        '00' => 'Tributação normal (CST 00)',
        '90' => 'ICMS outros (CST 90)',
        '40' => 'Isenta (CST 40)',
        '41' => 'Não tributada (CST 41)',
    ];

    public static function atual(): self
    {
        return self::first() ?? self::create([]);
    }

    public function proximoNumeroAtual(): int
    {
        return (int) ($this->ambiente == 1 ? $this->proximo_numero_producao : $this->proximo_numero_homologacao);
    }

    /** Campos obrigatórios que ainda faltam para emitir. */
    public function pendencias(): array
    {
        $faltando = [];
        $rotulos = [
            'cnpj' => 'CNPJ', 'ie' => 'Inscrição Estadual', 'razao_social' => 'Razão social',
            'logradouro' => 'Logradouro', 'numero' => 'Número', 'bairro' => 'Bairro',
            'codigo_municipio' => 'Código IBGE do município', 'municipio' => 'Município',
            'cep' => 'CEP', 'uf' => 'UF', 'cclass' => 'cClass', 'certificado' => 'Certificado A1',
        ];

        foreach ($rotulos as $campo => $rotulo) {
            if (empty($this->$campo)) {
                $faltando[] = $rotulo;
            }
        }

        return $faltando;
    }
}
