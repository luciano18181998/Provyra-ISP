<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Olt extends Model
{
    /**
     * marca => nome mostrado. Todas fazem o teste de conexão (SNMP padrão + página web).
     * A leitura das ONUs muda de marca para marca e só é ligada depois de testada numa OLT de verdade:
     * as marcas com leitura pronta entram em MARCAS_COM_LEITURA.
     */
    public const MARCAS = [
        'cianet' => 'Cianet GPON',
        'cianet_epon' => 'Cianet EPON',
        'vsol_gpon' => 'V-SOL GPON',
        'vsol_epon' => 'V-SOL EPON',
        'huawei' => 'Huawei',
        'zte' => 'ZTE',
        'fiberhome' => 'FiberHome',
        'fiberhome_6001' => 'FiberHome GPON 6001',
        'parks' => 'Parks',
        'nokia' => 'Nokia',
        'tplink_gpon' => 'TP-Link GPON',
        'tplink_p700x' => 'TP-Link P700X',
        'phyhome' => 'PhyHome',
        '2flex' => '2Flex',
        'intelbras_epon' => 'Intelbras EPON',
        'intelbras_gpon' => 'Intelbras GPON',
        'overtek_epon' => 'Overtek EPON',
        'furukawa_gpon' => 'Furukawa GPON',
        'furukawa_gl' => 'Furukawa GL',
        'think' => 'Think',
        'datacom' => 'Datacom',
        'outra' => 'Outra marca',
    ];

    /** Marcas cuja leitura de ONUs já foi conferida numa OLT real. */
    public const MARCAS_COM_LEITURA = ['cianet']; // conferida em uma OLT real em 19/12/2026

    public function onus()
    {
        return $this->hasMany(OltOnu::class);
    }

    public static function temLeitura(string $marca): bool
    {
        return in_array($marca, self::MARCAS_COM_LEITURA, true);
    }

    public const CLI_TIPOS = [
        'nenhum' => 'Não usar (só leitura por SNMP)',
        'telnet' => 'Telnet',
        'ssh' => 'SSH',
    ];

    protected $fillable = [
        'nome', 'marca', 'host', 'mikrotik_id',
        'snmp_versao', 'snmp_porta', 'snmp_community',
        'cli_tipo', 'cli_porta', 'cli_usuario', 'cli_senha',
        'web_porta', 'web_usuario', 'web_senha', 'vlan_base', 'sinal_fraco', 'sinal_ruim', 'liberar_auto', 'ativo', 'observacao',
        'teste_em', 'teste_ok', 'teste_resultado',
    ];

    protected $hidden = ['snmp_community', 'cli_senha', 'web_senha'];

    protected $casts = [
        'snmp_community' => 'encrypted',
        'cli_senha' => 'encrypted',
        'web_senha' => 'encrypted',
        'liberar_auto' => 'boolean',
        'sinal_fraco' => 'float',
        'sinal_ruim' => 'float',
        'ativo' => 'boolean',
        'teste_em' => 'datetime',
        'teste_ok' => 'boolean',
        'teste_resultado' => 'array',
    ];

    public function mikrotik()
    {
        return $this->belongsTo(Mikrotik::class);
    }

    /** Telnet só é usado quando o cadastro diz "Telnet" (e só na Cianet). */
    public function telnetLigado(): bool
    {
        return $this->marca === 'cianet' && $this->cli_tipo === 'telnet';
    }

    /** Nome do perfil (line/srv) que a PON deve usar. */
    public function perfilDaPon(int $pon): string
    {
        return 'vlan' . ($this->vlan_base + $pon);
    }

    public function urlWeb(): ?string
    {
        if (!$this->web_porta) {
            return null;
        }

        return 'http://' . $this->host . ($this->web_porta == 80 ? '' : ':' . $this->web_porta) . '/';
    }
}
