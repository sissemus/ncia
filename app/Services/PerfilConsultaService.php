<?php

namespace App\Services;

use App\MyLibs\PerfilEnum;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Perfil "COORDENAÇÃO CIA": apenas consulta (acompanhamento de chamados e de
 * equipes assistenciais e de regulação). Quem também possui outro perfil ativo
 * segue as regras desse outro perfil.
 */
class PerfilConsultaService
{
    public static function perfisAtivos($usuarioId = null)
    {
        return DB::table('USUARIO_PERFIL')
            ->where('USUARIO_ID', $usuarioId ?: Auth::id())
            ->where('USUARIO_PERFIL_ATIVO', 1)
            ->pluck('PERFIL_ID')
            ->map(function ($perfil) {
                return (int) $perfil;
            });
    }

    /** Usuário cujo único perfil ativo é COORDENAÇÃO CIA (somente leitura). */
    public static function somenteConsulta($usuarioId = null)
    {
        $perfis = self::perfisAtivos($usuarioId)->unique();

        return $perfis->contains(PerfilEnum::COORDENACAO_CIA)
            && $perfis->reject(function ($perfil) {
                return $perfil === PerfilEnum::COORDENACAO_CIA;
            })->isEmpty();
    }
}
