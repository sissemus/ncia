<?php

namespace App\Models;

use App\MyLibs\PerfilEnum;
use Illuminate\Database\Eloquent\Model;

class EquipeRegulacaoUsuario extends Model
{
    protected $table = "EQUIPE_REGULACAO_USUARIO";
    protected $primaryKey = "EQUIPE_REGULACAO_USUARIO_ID";
    public $timestamps = false;
    public static $snakeAttributes = false;

    protected $fillable = [
        "EQUIPE_REGULACAO_ID",
        "USUARIO_ID",
        "EQUIPE_REGULACAO_USUARIO_ATIVO",
        "EQUIPE_REGULACAO_USUARIO_PRESENCA",
        "USUARIO_ID_CAD",
    ];

    protected $casts = [
        "EQUIPE_REGULACAO_USUARIO_ID" => "integer",
        "EQUIPE_REGULACAO_ID" => "integer",
        "USUARIO_ID" => "integer",
        "EQUIPE_REGULACAO_USUARIO_ATIVO" => "integer",
        "EQUIPE_REGULACAO_USUARIO_PRESENCA" => "datetime:Y-m-d H:i:s",
        "USUARIO_ID_CAD" => "integer",
    ];

    protected $appends = ['PERFIL_ESCALA'];

    /**
     * Etiqueta do integrante na escala: REGULADOR CIA (prevalece se tiver os
     * dois perfis) ou ADMINISTRADOR. Só calcula com usuario.usuarioPerfis já
     * carregados (eager load), para não gerar uma consulta por integrante.
     */
    public function getPerfilEscalaAttribute()
    {
        if (!$this->relationLoaded('usuario') || !$this->usuario
            || !$this->usuario->relationLoaded('usuarioPerfis')) {
            return null;
        }
        $perfis = $this->usuario->usuarioPerfis->where('USUARIO_PERFIL_ATIVO', 1)->pluck('PERFIL_ID');
        if ($perfis->contains(PerfilEnum::REGULADOR_CIA)) {
            return 'REGULADOR CIA';
        }

        return $perfis->contains(PerfilEnum::ADMINISTRADOR) ? 'ADMINISTRADOR' : null;
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'USUARIO_ID', 'USUARIO_ID')
            ->select('USUARIO_ID', 'USUARIO_NOME', 'USUARIO_LOGIN', 'USUARIO_ATIVO');
    }

    public function equipe()
    {
        return $this->belongsTo(EquipeRegulacao::class, 'EQUIPE_REGULACAO_ID', 'EQUIPE_REGULACAO_ID');
    }
}
