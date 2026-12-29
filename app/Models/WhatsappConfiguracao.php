<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class WhatsappConfiguracao extends Model
{
    protected $table = 'whatsapp_configuracoes';

    public const PROVEDORES = [
        'desligado' => 'Desligado',
        'oficial' => 'API Oficial (Meta / WhatsApp Cloud)',
        'qrcode' => 'QR Code (Evolution API)',
    ];

    public const TEXTOS_PADRAO = [
        'cobranca' => "Olá {nome}! Sua mensalidade de internet de {valor} com vencimento em {vencimento} já está disponível.\nPague por aqui: {link}",
        'lembrete' => "Olá {nome}! Lembrete: sua fatura de {valor} vence em {vencimento}.\nSegunda via: {link}",
        'vencido' => "Olá {nome}, não identificamos o pagamento da fatura de {valor} vencida em {vencimento}. Para evitar o bloqueio, pague por aqui: {link}",
        'bloqueio' => "Olá {nome}, sua internet foi bloqueada por falta de pagamento. Pague pela segunda via: {link} ou desbloqueie por confiança: {desbloqueio}",
        'desbloqueio' => "Olá {nome}, sua internet foi liberada. Obrigado!",
        // Nota fiscal automática (não aparece na tela de textos; usa este padrão)
        'nota' => "Olá {nome}! Recebemos seu pagamento de {valor}. Obrigado!\nSua nota fiscal nº {numero} está aqui (PDF): {link}",
    ];

    /** Nomes dos modelos aprovados na Meta (API oficial), um por tipo de aviso. */
    public const TIPOS = ['cobranca', 'lembrete', 'vencido', 'bloqueio', 'desbloqueio'];

    protected $fillable = [
        'provedor', 'credenciais', 'webhook_token', 'enviar_cobranca', 'enviar_lembrete', 'lembrete_dias',
        'enviar_vencido', 'avisar_bloqueio', 'avisar_desbloqueio', 'textos',
    ];

    protected $casts = [
        'credenciais' => 'encrypted:array',
        'textos' => 'array',
        'enviar_cobranca' => 'boolean',
        'enviar_lembrete' => 'boolean',
        'enviar_vencido' => 'boolean',
        'avisar_bloqueio' => 'boolean',
        'avisar_desbloqueio' => 'boolean',
    ];

    protected $hidden = ['credenciais', 'webhook_token'];

    public static function atual(): self
    {
        return static::first() ?? static::create([
            'provedor' => 'desligado',
            'webhook_token' => Str::random(48),
            'credenciais' => [],
            'textos' => self::TEXTOS_PADRAO,
        ]);
    }

    public function credencial(string $chave, $padrao = null)
    {
        return ($this->credenciais ?? [])[$chave] ?? $padrao;
    }

    public function texto(string $tipo): string
    {
        return ($this->textos ?? [])[$tipo] ?? self::TEXTOS_PADRAO[$tipo] ?? '';
    }

    public function ligado(): bool
    {
        return in_array($this->provedor, ['oficial', 'qrcode'], true);
    }
}
