<?php

namespace App\Models;

use App\MyLibs\RTG;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RelatorioChamado extends Model
{
    use HasFactory;
    protected $table = 'CHAMADO';
    protected $primaryKey =  'CHAMADO_ID';
    public $timestamps = false;
    public static $snakeAttributes = false;
    protected $fillable = [
        "PACIENTE_ID",
        "TG_CHAMADO_ID",
        "TG_PRIORIDADE_ID",
        "CHAMADO_DATA",
        "CHAMADO_OBSERVACAO",
        "UNIDADE_ID_SOLICITANTE",
        "UNIDADE_ID_DESTINO",
        "CHAMADO_HORARIO_ATENDIMENTO",
        "CHAMADO_SETOR_SOLICITANTE",
        "CHAMADO_LEITO_SOLICITANTE",
        "CHAMADO_SETOR_DESTINO",
        "CHAMADO_LEITO_DESTINO",
        "CHAMADO_DISPOSITIVOS",
        "CHAMADO_PESO",
        "TG_TIPO_PRECAUCAO_ID",
        "TG_SUPORTE_O2_ID",
        "TG_SUPORTE_HEMODINAMICO_ID",
        "CHAMADO_TEMPERATURA",
        "CHAMADO_FREQUENCIA_CARDIACA",
        "CHAMADO_PRESSAO_ARTERIAL",
        "CHAMADO_SATURACAO_O2",
        "CHAMADO_ESCALA_GLASGOW",
        "CHAMADO_CONSELHO_PROFISSIONAL",
        "CHAMADO_NUMERO_CONSELHO",
        "CHAMADO_PROFISSIONAL_SOLICITANTE",
        "CHAMADO_AMBULANCIA_EXTRA",
    ];

    public function unidadeSolicitante(){
        return $this->belongsTo(Unidade::class, 'UNIDADE_ID_SOLICITANTE', 'UNIDADE_ID');
    }

    public function unidadeDestino(){
        return $this->belongsTo(Unidade::class, 'UNIDADE_ID_DESTINO', 'UNIDADE_ID');
    }

    public function chamadoEquipe(){
        return $this->belongsTo(ChamadoEquipe::class, 'CHAMADO_ID', 'CHAMADO_ID');
    }

    public function chamadoDiagnostico(){
        return $this->belongsTo(ChamadoDiagnostico::class, 'CHAMADO_ID', 'CHAMADO_ID');
    }

    public function chamadoProcedimento()
    {
        return $this->belongsTo(ChamadoProcedimento::class, "CHAMADO_ID", "CHAMADO_ID");
    }

    public function paciente(){
        return $this->belongsTo(Paciente::class, 'PACIENTE_ID', 'PACIENTE_ID');
    }

    public function chamadoSituacao(){
        return $this->hasOne(ChamadoSituacao::class, 'CHAMADO_ID', 'CHAMADO_ID')
            ->whereRaw('CHAMADO_SITUACAO_DATA = (
                select max(cs.CHAMADO_SITUACAO_DATA)
                from CHAMADO_SITUACAO cs
                where cs.CHAMADO_ID = CHAMADO_SITUACAO.CHAMADO_ID
            )'
        );
    }

    public function chamadoPrioridade(){
        return $this->belongsTo(TabelaGenerica::class, 'TG_PRIORIDADE_ID', 'COLUNA_ID')
        ->WHERE('TABELA_ID', RTG::PRIORIDADE_PACIENTE);
    }

    /**
     * Situações exibidas no filtro, na ordem do fluxo (ids de SituacaoChamadoEnum).
     */
    const SITUACOES_FILTRO = [1, 2, 6, 3, 4, 5];

    /**
     * Normaliza o período vindo do v-date-picker (1 ou 2 datas, em qualquer ordem)
     * para [Y-m-d 00:00:00, Y-m-d 23:59:59]. Retorna null se não houver período.
     */
    public static function normalizarPeriodo($periodo)
    {
        $datas = array_values(array_filter((array) $periodo));
        if (!$datas) return null;
        sort($datas);
        return [reset($datas) . ' 00:00:00', end($datas) . ' 23:59:59'];
    }

    /**
     * Aplica todos os filtros da tela de Relatórios e Indicadores.
     */
    public function scopeFiltrar($q, array $f)
    {
        $lista = function ($valor) {
            return array_values(array_filter((array) $valor, function ($v) {
                return $v !== null && $v !== '';
            }));
        };

        $periodo = self::normalizarPeriodo($f['periodo'] ?? null);
        $situacoes = $lista($f['SITUACOES'] ?? []);
        $prioridades = $lista($f['PRIORIDADES'] ?? []);
        $vulnerabilidade = $f['PACIENTE_VULNERABILIDADE_SOCIAL'] ?? null;

        return $q
            ->when($periodo, function ($q, $p) {
                return $q->whereBetween('CHAMADO.CHAMADO_DATA', $p);
            })
            ->when($situacoes, function ($q, $s) {
                return $q->whereHas('chamadoSituacao', function ($sub) use ($s) {
                    $sub->whereIn('CHAMADO_SITUACAO.TG_SITUACAO_ID', $s);
                });
            })
            ->when($prioridades, function ($q, $p) {
                return $q->whereIn('CHAMADO.TG_PRIORIDADE_ID', $p);
            })
            ->when(in_array($vulnerabilidade, [0, 1, '0', '1', true, false], true), function ($q) use ($vulnerabilidade) {
                return $q->whereHas('paciente', function ($sub) use ($vulnerabilidade) {
                    $sub->where('PACIENTE.PACIENTE_VULNERABILIDADE_SOCIAL', (int) $vulnerabilidade);
                });
            })
            ->when($f['UNIDADE_ID_SOLICITANTE'] ?? null, function ($q, $c) {
                return $q->where('CHAMADO.UNIDADE_ID_SOLICITANTE', $c);
            })
            ->when($f['UNIDADE_ID_DESTINO'] ?? null, function ($q, $c) {
                return $q->where('CHAMADO.UNIDADE_ID_DESTINO', $c);
            })
            ->when($f['DIAGNOSTICO_ID'] ?? null, function ($q, $c) {
                return $q->whereHas('chamadoDiagnostico', function ($sub) use ($c) {
                    $sub->where('CHAMADO_DIAGNOSTICO.DIAGNOSTICO_ID', $c);
                });
            })
            ->when($f['PROCEDIMENTO_ID'] ?? null, function ($q, $c) {
                return $q->whereHas('chamadoProcedimento', function ($sub) use ($c) {
                    $sub->where('CHAMADO_PROCEDIMENTO.PROCEDIMENTO_ID', $c);
                });
            })
            ->when($f['VEICULO_ID'] ?? null, function ($q, $c) {
                return $q->whereHas('chamadoEquipe.equipe', function ($sub) use ($c) {
                    $sub->where('EQUIPE.VEICULO_ID', $c);
                });
            });
    }

    /**
     * Top 10 por procedimento, diagnóstico, unidade destino e veículo, dentro dos filtros.
     */
    public static function indicadores(array $f)
    {
        $ids = function () use ($f) {
            return self::query()->filtrar($f)->select('CHAMADO.CHAMADO_ID');
        };

        $top = function ($query, $descricao) {
            return $query
                ->selectRaw("$descricao AS DESCRICAO, COUNT(DISTINCT CHAMADO.CHAMADO_ID) AS TOTAL")
                ->groupBy(\DB::raw($descricao))
                ->orderByDesc('TOTAL')
                ->orderBy(\DB::raw($descricao))
                ->limit(10)
                ->get();
        };

        $base = function () use ($ids) {
            return \DB::table('CHAMADO')->whereIn('CHAMADO.CHAMADO_ID', $ids());
        };

        return [
            'procedimentos' => $top(
                $base()->join('CHAMADO_PROCEDIMENTO', 'CHAMADO_PROCEDIMENTO.CHAMADO_ID', '=', 'CHAMADO.CHAMADO_ID')
                    ->join('PROCEDIMENTO', 'PROCEDIMENTO.PROCEDIMENTO_ID', '=', 'CHAMADO_PROCEDIMENTO.PROCEDIMENTO_ID'),
                'PROCEDIMENTO.PROCEDIMENTO_DESCRICAO'
            ),
            'diagnosticos' => $top(
                $base()->join('CHAMADO_DIAGNOSTICO', 'CHAMADO_DIAGNOSTICO.CHAMADO_ID', '=', 'CHAMADO.CHAMADO_ID')
                    ->join('DIAGNOSTICO', 'DIAGNOSTICO.DIAGNOSTICO_ID', '=', 'CHAMADO_DIAGNOSTICO.DIAGNOSTICO_ID'),
                'DIAGNOSTICO.DIAGNOSTICO_DESCRICAO'
            ),
            'unidadesDestino' => $top(
                $base()->join('UNIDADE', 'UNIDADE.UNIDADE_ID', '=', 'CHAMADO.UNIDADE_ID_DESTINO'),
                'UNIDADE.UNIDADE_NOME'
            ),
            'veiculos' => $top(
                $base()->join('CHAMADO_EQUIPE', 'CHAMADO_EQUIPE.CHAMADO_ID', '=', 'CHAMADO.CHAMADO_ID')
                    ->join('EQUIPE', 'EQUIPE.EQUIPE_ID', '=', 'CHAMADO_EQUIPE.EQUIPE_ID')
                    ->join('VEICULO', 'VEICULO.VEICULO_ID', '=', 'EQUIPE.VEICULO_ID'),
                'VEICULO.VEICULO_IDENTIFICACAO'
            ),
        ];
    }

    /**
     * Linhas planas (somente strings) para o relatório Jasper.
     */
    public static function dadosExportacao(array $f)
    {
        return self::with([
                'paciente',
                'chamadoDiagnostico.diagnostico',
                'chamadoProcedimento.procedimento',
                'unidadeSolicitante',
                'unidadeDestino',
                'chamadoEquipe.equipe.veiculo',
                'chamadoSituacao.situacao',
                'chamadoPrioridade',
            ])
            ->filtrar($f)
            ->orderBy('CHAMADO.CHAMADO_DATA')
            ->get()
            ->map(function ($c) {
                $texto = function ($v) {
                    return $v === null ? '' : (string) $v;
                };
                $vuln = optional($c->paciente)->PACIENTE_VULNERABILIDADE_SOCIAL;
                return [
                    'CHAMADO_ID' => $texto($c->CHAMADO_ID),
                    'CHAMADO_DATA' => $c->CHAMADO_DATA ? \Carbon\Carbon::parse($c->CHAMADO_DATA)->format('d/m/Y H:i') : '',
                    'SITUACAO' => $texto(optional(optional($c->chamadoSituacao)->situacao)->DESCRICAO),
                    'PRIORIDADE' => $texto(optional($c->chamadoPrioridade)->DESCRICAO),
                    'UNIDADE_SOLICITANTE' => $texto(optional($c->unidadeSolicitante)->UNIDADE_NOME),
                    'UNIDADE_DESTINO' => $texto(optional($c->unidadeDestino)->UNIDADE_NOME),
                    'DIAGNOSTICO' => $texto(optional(optional($c->chamadoDiagnostico)->diagnostico)->DIAGNOSTICO_DESCRICAO),
                    'PROCEDIMENTO' => $texto(optional(optional($c->chamadoProcedimento)->procedimento)->PROCEDIMENTO_DESCRICAO),
                    'VULNERABILIDADE' => $vuln === null ? '' : ($vuln ? 'Sim' : 'Não'),
                    'VEICULO' => $texto(optional(optional(optional($c->chamadoEquipe)->equipe)->veiculo)->VEICULO_IDENTIFICACAO),
                ];
            })
            ->values();
    }

    public static function listar($request = null) {

        $dados = self::with([
            'paciente',
            'chamadoDiagnostico',
            'chamadoDiagnostico.diagnostico',
            'chamadoProcedimento',
            'chamadoProcedimento.procedimento',
            'unidadeSolicitante',
            'unidadeDestino',
            'chamadoEquipe',
            'chamadoEquipe.equipe',
            'chamadoEquipe.equipe.veiculo',
            'chamadoSituacao',
            'chamadoSituacao.situacao',
            'chamadoPrioridade',
        ]);


        $filtros = (array) ($request ?? []);

        $dados = $dados
            ->filtrar($filtros)
            ->orderByDesc('CHAMADO.CHAMADO_DATA')
            ->paginate();

        return $dados;

    }

    
}
