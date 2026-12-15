<?php

namespace App\Services;

use App\Models\EquipeRegulacao;
use App\Models\EquipeRegulacaoUsuario;
use App\Models\Usuario;
use App\MyLibs\PerfilEnum;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras da escala de regulação: uma equipe ativa por data e turno, integrantes
 * somente usuários ativos com perfil Regulador CIA ou Administrador, renovação pelo "repetir no
 * próximo plantão" e presença registrada no 1º login dentro do plantão.
 */
class EquipeRegulacaoService
{
    /** Perfis que podem compor a escala da regulação. */
    const PERFIS_ESCALA = [PerfilEnum::REGULADOR_CIA, PerfilEnum::ADMINISTRADOR];

    /**
     * Usuários ativos com perfil Regulador CIA ou Administrador ativo (candidatos
     * a integrante). PERFIL_ESCALA: quem tem os dois perfis aparece como Regulador CIA.
     */
    public function usuariosElegiveis()
    {
        $perfilAtivo = function ($perfis) {
            return DB::table('USUARIO_PERFIL as up')
                ->join('PERFIL as p', 'p.PERFIL_ID', '=', 'up.PERFIL_ID')
                ->whereColumn('up.USUARIO_ID', 'USUARIO.USUARIO_ID')
                ->where('up.USUARIO_PERFIL_ATIVO', 1)
                ->where('p.PERFIL_ATIVO', 1)
                ->whereIn('up.PERFIL_ID', $perfis)
                ->select(DB::raw(1));
        };
        $regulador = $perfilAtivo([PerfilEnum::REGULADOR_CIA]);

        return Usuario::select('USUARIO_ID', 'USUARIO_NOME', 'USUARIO_LOGIN')
            ->selectRaw("CASE WHEN EXISTS ({$regulador->toSql()}) THEN 'REGULADOR CIA' ELSE 'ADMINISTRADOR' END AS PERFIL_ESCALA",
                $regulador->getBindings())
            ->where('USUARIO_ATIVO', 1)
            ->addWhereExistsQuery($perfilAtivo(self::PERFIS_ESCALA))
            ->orderBy('USUARIO_NOME')
            ->get();
    }

    /**
     * Cria (sem $id) ou altera a equipe do plantão informado.
     * $dados: EQUIPE_REGULACAO_TURNO, EQUIPE_REGULACAO_DATA (Y-m-d, opcional na
     * criação: padrão = plantão vigente do turno) e integrantes[].USUARIO_ID.
     */
    public function salvar(array $dados, $id = null)
    {
        return DB::transaction(function () use ($dados, $id) {
            $turno = $dados['EQUIPE_REGULACAO_TURNO'];
            $dia = !empty($dados['EQUIPE_REGULACAO_DATA'])
                ? Carbon::parse($dados['EQUIPE_REGULACAO_DATA'])->startOfDay()
                : PlantaoEquipeService::dataBase($turno);
            [$inicio, $fim] = PlantaoEquipeService::periodo($dia, $turno);
            $usuarioIds = array_values(array_unique(array_map('intval',
                array_column($dados['integrantes'], 'USUARIO_ID'))));

            $equipe = $id ? EquipeRegulacao::lockForUpdate()->findOrFail($id) : new EquipeRegulacao();

            if ($equipe->exists) {
                $this->validarEditavel($equipe);
                $mudouPlantao = $equipe->EQUIPE_REGULACAO_TURNO !== $turno
                    || $equipe->EQUIPE_REGULACAO_DATA->toDateString() !== $dia->toDateString();
                if ($mudouPlantao && $equipe->vinculos()->whereNotNull('EQUIPE_REGULACAO_USUARIO_PRESENCA')->exists()) {
                    throw ValidationException::withMessages([
                        'EQUIPE_REGULACAO_TURNO' => 'A equipe já possui presença registrada: a data e o turno não podem ser alterados.',
                    ]);
                }
            }

            if ($fim->lte(Carbon::now())) {
                throw ValidationException::withMessages([
                    'EQUIPE_REGULACAO_DATA' => 'O plantão informado já foi encerrado.',
                ]);
            }

            $this->validarPlantaoLivre($dia->toDateString(), $turno, $equipe->EQUIPE_REGULACAO_ID);
            $this->validarIntegrantes($usuarioIds);

            $equipe->EQUIPE_REGULACAO_DATA = $inicio->format('Y-m-d H:i:s');
            $equipe->EQUIPE_REGULACAO_DATA_FIM = $fim->format('Y-m-d H:i:s');
            $equipe->EQUIPE_REGULACAO_TURNO = $turno;
            $equipe->EQUIPE_REGULACAO_ATIVO = 1;
            $equipe->USUARIO_ID_CAD = Auth::id();
            if ($equipe->exists) {
                $equipe->UPDATED_AT = Carbon::now()->format('Y-m-d H:i:s');
            }
            $equipe->save();

            $this->sincronizarIntegrantes($equipe, $usuarioIds);

            return $equipe->EQUIPE_REGULACAO_ID;
        }, 3);
    }

    /**
     * Copia os integrantes ativos (ainda Reguladores CIA ativos) para o plantão
     * seguinte ao da equipe de origem: SD → SN do mesmo dia; SN → SD do dia seguinte.
     */
    public function repetirNoProximoPlantao($id)
    {
        $origem = EquipeRegulacao::with('integrantes')->findOrFail($id);
        $seguinte = PlantaoEquipeService::seguinte($origem->EQUIPE_REGULACAO_TURNO, $origem->EQUIPE_REGULACAO_DATA);

        $elegiveis = $this->usuariosElegiveis()->pluck('USUARIO_ID')->all();
        $integrantes = $origem->integrantes->pluck('USUARIO_ID')
            ->filter(function ($usuarioId) use ($elegiveis) {
                return in_array($usuarioId, $elegiveis, true);
            })
            ->map(function ($usuarioId) {
                return ['USUARIO_ID' => $usuarioId];
            })->values()->all();

        if (!$integrantes) {
            throw ValidationException::withMessages([
                'integrantes' => 'A equipe de origem não possui integrantes ativos com perfil Regulador CIA ou Administrador para repetir.',
            ]);
        }

        return $this->salvar([
            'EQUIPE_REGULACAO_TURNO' => $seguinte['turno'],
            'EQUIPE_REGULACAO_DATA' => $seguinte['data'],
            'integrantes' => $integrantes,
        ]);
    }

    /** Desativação lógica: nunca remove a equipe (mantém o histórico de presença). */
    public function desativar($id)
    {
        return DB::transaction(function () use ($id) {
            $equipe = EquipeRegulacao::lockForUpdate()->findOrFail($id);
            if ((int) $equipe->EQUIPE_REGULACAO_ATIVO !== 1) {
                throw ValidationException::withMessages([
                    'EQUIPE_REGULACAO_ID' => "A equipe de regulação Nº {$equipe->EQUIPE_REGULACAO_ID} já está desativada.",
                ]);
            }

            $equipe->EQUIPE_REGULACAO_ATIVO = 0;
            $equipe->USUARIO_ID_CAD = Auth::id();
            $equipe->UPDATED_AT = Carbon::now()->format('Y-m-d H:i:s');
            $equipe->save();

            return $equipe;
        }, 3);
    }

    /**
     * Grava a presença (data/hora) do 1º login do usuário dentro do plantão em
     * curso da sua equipe de regulação. Logins seguintes não alteram o horário.
     * Retorna quantos vínculos foram marcados (0 quando não está escalado).
     */
    public function registrarPresenca(Usuario $usuario)
    {
        $agora = Carbon::now();

        // UPDATE ... WHERE PRESENCA IS NULL: atômico, dois logins simultâneos não sobrescrevem.
        return EquipeRegulacaoUsuario::where('USUARIO_ID', $usuario->USUARIO_ID)
            ->where('EQUIPE_REGULACAO_USUARIO_ATIVO', 1)
            ->whereNull('EQUIPE_REGULACAO_USUARIO_PRESENCA')
            ->whereHas('equipe', function ($q) use ($agora) {
                $q->ativa()->vigente($agora);
            })
            ->update(['EQUIPE_REGULACAO_USUARIO_PRESENCA' => $agora->format('Y-m-d H:i:s')]);
    }

    private function validarEditavel(EquipeRegulacao $equipe)
    {
        if ((int) $equipe->EQUIPE_REGULACAO_ATIVO !== 1) {
            throw ValidationException::withMessages([
                'EQUIPE_REGULACAO_ID' => 'Equipe desativada não pode ser alterada.',
            ]);
        }
        if ($equipe->EQUIPE_REGULACAO_DATA_FIM->lte(Carbon::now())) {
            throw ValidationException::withMessages([
                'EQUIPE_REGULACAO_ID' => 'Plantão encerrado não pode ser alterado.',
            ]);
        }
    }

    /**
     * Uma equipe ativa por data e turno. O lockForUpdate (UPDLOCK/HOLDLOCK no
     * SQL Server) trava a faixa do índice e serializa cadastros simultâneos.
     */
    private function validarPlantaoLivre($data, $turno, $ignorarId = null)
    {
        $existente = EquipeRegulacao::ativa()
            ->doPlantao($data, $turno)
            ->when($ignorarId, function ($q) use ($ignorarId) {
                $q->where('EQUIPE_REGULACAO_ID', '<>', $ignorarId);
            })
            ->lockForUpdate()
            ->first();

        if ($existente) {
            $dataBr = Carbon::parse($data)->format('d/m/Y');
            throw ValidationException::withMessages([
                'EQUIPE_REGULACAO_TURNO' => "Já existe a equipe de regulação Nº {$existente->EQUIPE_REGULACAO_ID} ativa para {$dataBr} - {$turno}.",
            ]);
        }
    }

    private function validarIntegrantes(array $usuarioIds)
    {
        $elegiveis = $this->usuariosElegiveis()->keyBy('USUARIO_ID');
        $invalidos = array_diff($usuarioIds, $elegiveis->keys()->all());

        if ($invalidos) {
            $nomes = Usuario::whereIn('USUARIO_ID', $invalidos)->pluck('USUARIO_NOME')->implode(', ');
            throw ValidationException::withMessages([
                'integrantes' => 'Somente usuários ativos com perfil Regulador CIA ou Administrador podem compor a equipe'
                    . ($nomes ? ": {$nomes}." : '.'),
            ]);
        }
    }

    /**
     * Exclusão lógica: quem sai fica com ATIVO = 0 (preservando a presença) e
     * quem volta é reativado no mesmo vínculo.
     */
    private function sincronizarIntegrantes(EquipeRegulacao $equipe, array $usuarioIds)
    {
        $vinculos = EquipeRegulacaoUsuario::where('EQUIPE_REGULACAO_ID', $equipe->EQUIPE_REGULACAO_ID)
            ->lockForUpdate()->get();

        foreach ($vinculos as $vinculo) {
            $deveFicar = in_array($vinculo->USUARIO_ID, $usuarioIds, true);
            if ((int) $vinculo->EQUIPE_REGULACAO_USUARIO_ATIVO === (int) $deveFicar) {
                continue;
            }
            $vinculo->EQUIPE_REGULACAO_USUARIO_ATIVO = $deveFicar ? 1 : 0;
            $vinculo->USUARIO_ID_CAD = Auth::id();
            $vinculo->save();
        }

        $existentes = $vinculos->pluck('USUARIO_ID')->all();
        foreach (array_diff($usuarioIds, $existentes) as $usuarioId) {
            EquipeRegulacaoUsuario::create([
                'EQUIPE_REGULACAO_ID' => $equipe->EQUIPE_REGULACAO_ID,
                'USUARIO_ID' => $usuarioId,
                'EQUIPE_REGULACAO_USUARIO_ATIVO' => 1,
                'USUARIO_ID_CAD' => Auth::id(),
            ]);
        }
    }
}
