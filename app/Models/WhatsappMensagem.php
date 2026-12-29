<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappMensagem extends Model
{
    protected $table = 'whatsapp_mensagens';

    protected $fillable = ['conversa_id', 'direcao', 'tipo', 'texto', 'midia', 'wa_id', 'status', 'origem', 'enviado_por', 'erro'];

    protected $casts = ['midia' => 'array'];

    /** Tipos que têm arquivo (áudio, foto, vídeo, documento, figurinha). */
    public const TIPOS_MIDIA = ['audio', 'ptt', 'image', 'video', 'document', 'documentWithCaption', 'sticker'];

    public function temMidia(): bool
    {
        return in_array($this->tipo, self::TIPOS_MIDIA, true) && ($this->wa_id || !empty($this->midia['id']));
    }

    public function conversa()
    {
        return $this->belongsTo(WhatsappConversa::class, 'conversa_id');
    }
}
