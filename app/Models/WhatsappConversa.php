<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappConversa extends Model
{
    protected $table = 'whatsapp_conversas';

    protected $fillable = ['cliente_id', 'telefone', 'chave', 'nome', 'ultima_mensagem_em', 'ultima_recebida_em', 'nao_lidas'];

    protected $casts = ['ultima_mensagem_em' => 'datetime', 'ultima_recebida_em' => 'datetime'];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function mensagens()
    {
        return $this->hasMany(WhatsappMensagem::class, 'conversa_id');
    }

    /** Na API oficial só dá para mandar texto livre até 24h depois da última mensagem do cliente. */
    public function janelaAberta(): bool
    {
        return $this->ultima_recebida_em && $this->ultima_recebida_em->gt(now()->subHours(24));
    }

    public function titulo(): string
    {
        return $this->cliente->nome ?? $this->nome ?? ('+' . $this->telefone);
    }
}
