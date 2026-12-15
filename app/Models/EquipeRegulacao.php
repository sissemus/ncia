<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Escala de Reguladores CIA e Administradores por dia e turno. Não se vincula a chamados nem a
 * unidades: serve para registrar quem está de plantão na regulação e a
 * presença (1º login dentro do plantão).
 */
class EquipeRegulacao extends Model
{
    protected $table = "EQUIPE_REGULACAO";
    protected $primaryKey = "EQUIPE_REGULACAO_ID";
    public $timestamps = false;
    public static $snakeAttributes = false;

    protected $fillable = [
        "EQUIPE_REGULACAO_DATA",
        "EQUIPE_REGULACAO_DATA_FIM",
        "EQUIPE_REGULACAO_TURNO",
        "EQUIPE_REGULACAO_ATIVO",
        "USUARIO_ID_CAD",
        "UPDATED_AT",
    ];

    protected $casts = [
        "EQUIPE_REGULACAO_ID" => "integer",
        "EQUIPE_REGULACAO_DATA" => "datetime:Y-m-d H:i:s",
        "EQUIPE_REGULACAO_DATA_FIM" => "datetime:Y-m-d H:i:s",
        "EQUIPE_REGULACAO_TURNO" => "string",
        "EQUIPE_REGULACAO_ATIVO" => "integer",
        "USUARIO_ID_CAD" => "integer",
        "CREATED_AT" => "datetime:Y-m-d H:i:s",
        "UPDATED_AT" => "datetime:Y-m-d H:i:s",
    ];

    /** Relações devolvidas ao front (perfis para a etiqueta Regulador CIA / Administrador). */
    const RELACOES = ['integrantes.usuario.usuarioPerfis'];

    protected static function booted()
    {
        // O GETDATE() do servidor SQL está em UTC: grava o horário da aplicação.
        static::creating(function (EquipeRegulacao $equipe) {
            if (!$equipe->CREATED_AT) {
                $equipe->CREATED_AT = Carbon::now()->format('Y-m-d H:i:s');
            }
        });
    }

    /** Todos os vínculos (inclusive removidos logicamente). */
    public function vinculos()
    {
        return $this->hasMany(EquipeRegulacaoUsuario::class, 'EQUIPE_REGULACAO_ID', 'EQUIPE_REGULACAO_ID');
    }

    /** Integrantes ativos da equipe. */
    public function integrantes()
    {
        return $this->vinculos()->where('EQUIPE_REGULACAO_USUARIO_ATIVO', 1);
    }

    public function scopeAtiva(Builder $query)
    {
        return $query->where('EQUIPE_REGULACAO_ATIVO', 1);
    }

    /** Equipes cujo plantão está em curso agora. */
    public function scopeVigente(Builder $query, Carbon $agora = null)
    {
        $agora = ($agora ?: Carbon::now())->format('Y-m-d H:i:s');

        return $query->where('EQUIPE_REGULACAO_DATA', '<=', $agora)
            ->where('EQUIPE_REGULACAO_DATA_FIM', '>', $agora);
    }

    public function scopeDoPlantao(Builder $query, $data, $turno)
    {
        return $query->whereDate('EQUIPE_REGULACAO_DATA', $data)
            ->where('EQUIPE_REGULACAO_TURNO', $turno);
    }

    /**
     * Lista paginada do cadastro (uma linha por equipe, com seus integrantes).
     * Filtros: SITUACAO (ATIVAS padrão / DESATIVADAS / TODAS), DATA, TURNO,
     * USUARIO_NOME e SITUACAO_PLANTAO (ATUAIS / VIGENTE / ENCERRADO / FUTURO).
     */
    public static function pesquisar($requisicao)
    {
        $agora = Carbon::now()->format('Y-m-d H:i:s');
        $situacao = in_array($requisicao->SITUACAO, ['ATIVAS', 'DESATIVADAS', 'TODAS'], true)
            ? $requisicao->SITUACAO
            : 'ATIVAS';
        $turno = in_array($requisicao->TURNO, ['SD', 'SN'], true) ? $requisicao->TURNO : null;
        $nome = trim((string) $requisicao->USUARIO_NOME);
        $data = trim((string) $requisicao->DATA);

        return self::with([
                'integrantes' => function ($q) {
                    $q->orderBy('EQUIPE_REGULACAO_USUARIO_ID');
                },
                'integrantes.usuario.usuarioPerfis',
            ])
            ->when($situacao === 'ATIVAS', function (Builder $query) {
                $query->where('EQUIPE_REGULACAO_ATIVO', 1);
            })
            ->when($situacao === 'DESATIVADAS', function (Builder $query) {
                $query->where('EQUIPE_REGULACAO_ATIVO', 0);
            })
            ->when($data !== '', function (Builder $query) use ($data) {
                $query->whereDate('EQUIPE_REGULACAO_DATA', $data);
            })
            ->when($turno, function (Builder $query) use ($turno) {
                $query->where('EQUIPE_REGULACAO_TURNO', $turno);
            })
            ->when($nome !== '', function (Builder $query) use ($nome) {
                $query->whereHas('integrantes.usuario', function ($u) use ($nome) {
                    $u->where('USUARIO_NOME', 'like', '%' . $nome . '%');
                });
            })
            ->when($requisicao->SITUACAO_PLANTAO === 'VIGENTE', function (Builder $query) use ($agora) {
                $query->where('EQUIPE_REGULACAO_DATA', '<=', $agora)
                    ->where('EQUIPE_REGULACAO_DATA_FIM', '>', $agora);
            })
            ->when($requisicao->SITUACAO_PLANTAO === 'ATUAIS', function (Builder $query) use ($agora) {
                $query->where('EQUIPE_REGULACAO_DATA_FIM', '>', $agora);
            })
            ->when($requisicao->SITUACAO_PLANTAO === 'ENCERRADO', function (Builder $query) use ($agora) {
                $query->where('EQUIPE_REGULACAO_DATA_FIM', '<=', $agora);
            })
            ->when($requisicao->SITUACAO_PLANTAO === 'FUTURO', function (Builder $query) use ($agora) {
                $query->where('EQUIPE_REGULACAO_DATA', '>', $agora);
            })
            ->orderByDesc('EQUIPE_REGULACAO_ATIVO')
            ->orderByDesc('EQUIPE_REGULACAO_DATA')
            ->orderByDesc('EQUIPE_REGULACAO_ID')
            ->paginate(15);
    }
}
