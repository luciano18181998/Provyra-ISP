<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Histórico das exportações para a contabilidade (com cópia do arquivo). */
class ContabilidadeExportacao extends Model
{
    protected $table = 'contabilidade_exportacoes';

    protected $guarded = ['id'];

    protected $casts = [
        'periodo_de' => 'date',
        'periodo_ate' => 'date',
        'resumo' => 'array',
        'total_recebido' => 'decimal:2',
        'total_parcelas' => 'decimal:2',
        'total_notas' => 'decimal:2',
    ];

    public const TIPOS = [
        'zip' => 'Download do .zip',
        'planilha' => 'Download da planilha',
        'email' => 'E-mail (manual)',
        'email_automatico' => 'E-mail automático',
    ];

    public function periodoTexto(): string
    {
        return $this->periodo_de->format('d/m/Y') . ' a ' . $this->periodo_ate->format('d/m/Y');
    }
}
