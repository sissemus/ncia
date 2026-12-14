<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class PlantaoEquipeService
{
    public static function vigente()
    {
        $agora = Carbon::now();
        if ($agora->hour < 7) {
            return ['turno' => 'SN', 'data' => $agora->subDay()->toDateString()];
        }

        return ['turno' => $agora->hour < 19 ? 'SD' : 'SN', 'data' => $agora->toDateString()];
    }

    public static function seguinte($turno, $data)
    {
        $turno = strtoupper(trim((string) $turno));
        abort_unless(in_array($turno, ['SD', 'SN'], true) && $data, 422,
            'A equipe de origem deve possuir data e turno SD ou SN válidos.');
        $data = Carbon::parse($data);

        return ['turno' => $turno === 'SD' ? 'SN' : 'SD',
            'data' => ($turno === 'SN' ? $data->addDay() : $data)->toDateString()];
    }

    /**
     * Dia-base do plantão ao cadastrar: SN cadastrado de madrugada (antes das
     * 07h) é o SN que está em curso, iniciado às 19h de ONTEM (mesma regra de
     * vigente()). Nos demais casos, hoje.
     */
    public static function dataBase($turno)
    {
        $vigente = self::vigente();

        if ($turno === 'SN' && $vigente['turno'] === 'SN') {
            return Carbon::parse($vigente['data'])->startOfDay();
        }

        return Carbon::today();
    }

    /**
     * Retorna [início, fim] do plantão do turno no dia informado (SD 07h, SN 19h, 12h de duração).
     */
    public static function periodo(Carbon $dia, $turno)
    {
        $horas = ['SD' => 7, 'SN' => 19];

        if (!isset($horas[$turno])) {
            throw ValidationException::withMessages([
                'EQUIPE_TURNO' => "Turno inválido: {$turno}",
            ]);
        }

        $inicio = $dia->copy()->setTime($horas[$turno], 0, 0);

        return [$inicio, $inicio->copy()->addHours(12)];
    }

    public static function filtrarPlantao($query, array $plantao)
    {
        return $query->where('EQUIPE_TURNO', $plantao['turno'])
            ->whereDate('EQUIPE_DATA', $plantao['data']);
    }

    public static function filtrarEncaminhamento($query)
    {
        $hoje = Carbon::now();

        // O relógio ordena as opções; a entrega efetiva é confirmada pelo regulador.
        // Plantão já encerrado (ex.: SN de ontem depois das 07h) não recebe novos
        // chamados, mesmo que a equipe ainda esteja ativa aguardando a rotina.
        return $query->where('EQUIPE_DATA_FIM', '>', $hoje->format('Y-m-d H:i:s'))
            ->where(function ($query) use ($hoje) {
            $query->where(function ($query) use ($hoje) {
                $query->whereDate('EQUIPE_DATA', $hoje->toDateString())
                    ->whereIn('EQUIPE_TURNO', ['SD', 'SN']);
            })->orWhere(function ($query) use ($hoje) {
                self::filtrarPlantao($query, ['turno' => 'SN', 'data' => $hoje->copy()->subDay()->toDateString()]);
            })->orWhere(function ($query) use ($hoje) {
                self::filtrarPlantao($query, ['turno' => 'SD', 'data' => $hoje->copy()->addDay()->toDateString()]);
            });
        });
    }

    public static function classificacao($equipe, array $vigente)
    {
        if (self::corresponde($equipe, $vigente)) {
            return ['ordem' => 0, 'descricao' => 'Turno de referência'];
        }
        if (self::corresponde($equipe, self::seguinte($vigente['turno'], $vigente['data']))) {
            return ['ordem' => 1, 'descricao' => 'Próximo turno'];
        }
        $referencia = $vigente['data'] . ' ' . $vigente['turno'];
        $plantao = $equipe->EQUIPE_DATA->toDateString() . ' ' . $equipe->EQUIPE_TURNO;

        return ['ordem' => 2, 'descricao' => $plantao < $referencia ? 'Plantão anterior' : 'Plantão cadastrado'];
    }

    public static function corresponde($equipe, array $plantao)
    {
        return $equipe->EQUIPE_DATA
            && strtoupper(trim((string) $equipe->EQUIPE_TURNO)) === $plantao['turno']
            && $equipe->EQUIPE_DATA->toDateString() === $plantao['data'];
    }
}
