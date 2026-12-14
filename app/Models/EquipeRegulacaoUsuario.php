<?php

namespace App\Models;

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
