<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Models\Acesso;
use App\Models\Chamado;
use App\Models\Equipe;
use App\MyLibs\EtapaAtendimentoEnum;
use App\MyLibs\PerfilEnum;
use App\MyLibs\SituacaoChamadoEnum;
use App\Services\ChamadoFluxoService;
use App\Services\PerfilConsultaService;
use App\Services\TipoChamadoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Carbon\Carbon;

class HomeController extends Controller
{
    private $fluxo;

    public function __construct(ChamadoFluxoService $fluxo)
    {
        $this->middleware('auth');
        $this->fluxo = $fluxo;
    }

    public function index()
    {
        $usuarioLogado = Usuario::with(['usuarioPerfis.perfil', 'usuarioUnidades.unidade'])->find(Auth::id());
        $perfisAtivos = $this->perfisAtivos();
        // Perfil somente consulta (COORDENAÇÃO CIA) não tem as filas da Home.
        if (PerfilConsultaService::somenteConsulta()) {
            return redirect('/chamado_acompanhamento');
        }
        if ($perfisAtivos->contains(PerfilEnum::EQUIPE_ASSISTENCIAL)
            && $perfisAtivos->intersect([
                PerfilEnum::DESENVOLVEDOR,
                PerfilEnum::ADMINISTRADOR,
                PerfilEnum::REGULADOR_CIA,
                PerfilEnum::UNIDADE,
            ])->isEmpty()
            && Acesso::usuarioPossuiAplicacao(Auth::id(), 'atendimento_equipe')) {
            return redirect('/atendimento_equipe');
        }
        $prioridades = \App\Models\TabelaGenerica::prioridadePaciente();
        $tiposChamado = \App\Models\TabelaGenerica::tipoChamado();

        return view('home', compact('usuarioLogado', 'prioridades', 'tiposChamado'));
    }

    public function chamadosAbertos(Request $request)
    {
        $perfisAtivos = $this->perfisAtivos();

        $podeVisualizarTodos = $this->podeVisualizarTodos($perfisAtivos);
        $podeVisualizarPorUnidade = $perfisAtivos->contains(PerfilEnum::UNIDADE);

        abort_unless($podeVisualizarTodos || $podeVisualizarPorUnidade, 403);

        $query = $this->consultaPorSituacao(SituacaoChamadoEnum::ABERTO);

        // Sem corte na meia-noite. Quem tem a lista "Chamados com prazo excedido" vê
        // aqui só os abertos nas últimas 24h (os mais antigos vão para essa lista);
        // a unidade, que não tem essa lista, vê todos os seus chamados abertos.
        if ($this->podeCancelarPorPrazo($perfisAtivos)) {
            $query->where('CHAMADO.CHAMADO_DATA', '>',
                Carbon::now()->subHours(ChamadoFluxoService::PRAZO_CHAMADO_ABERTO_HORAS));
        }

        if (!$podeVisualizarTodos) {
            $unidadeIds = DB::table('USUARIO_UNIDADE')
                ->where('USUARIO_ID', Auth::id())
                ->pluck('UNIDADE_ID');

            $query->where(function ($unidades) use ($unidadeIds) {
                $unidades->whereIn('CHAMADO.UNIDADE_ID_SOLICITANTE', $unidadeIds)
                    ->orWhereExists(function ($ida) use ($unidadeIds) {
                        $ida->select(DB::raw(1))->from('CHAMADO_VIAGEM as cv_unidade')
                            ->whereColumn('cv_unidade.CHAMADO_ID', 'CHAMADO.CHAMADO_ID')
                            ->where('cv_unidade.NUMERO', 1)
                            ->whereIn('cv_unidade.UNIDADE_ID_SOLICITANTE', $unidadeIds);
                    });
            });
        }

        return response($query->paginate($request->get('per_page', 15)));
    }

    public function chamadosOperacionais(Request $request)
    {
        $request->validate([
            'situacao' => 'required|integer|in:' . implode(',', [
                SituacaoChamadoEnum::EM_ANALISE,
                SituacaoChamadoEnum::EM_FILA,
                SituacaoChamadoEnum::EM_ATENDIMENTO,
            ]),
        ]);

        $situacao = (int) $request->situacao;
        $perfisAtivos = $this->perfisAtivos();
        $podeVisualizar = $this->podeVisualizarTodos($perfisAtivos);

        abort_unless($podeVisualizar, 403);

        // A aba "Em atendimento" também mostra os cancelamentos solicitados pela
        // equipe, que aguardam a confirmação da regulação.
        $situacoes = $situacao === SituacaoChamadoEnum::EM_ATENDIMENTO
            ? [SituacaoChamadoEnum::EM_ATENDIMENTO, SituacaoChamadoEnum::CANCELAMENTO_SOLICITADO]
            : [$situacao];

        return response(
            $this->consultaPorSituacao($situacoes)->paginate($request->get('per_page', 15))
        );
    }

    public function chamadosExpirados(Request $request)
    {
        $perfisAtivos = $this->perfisAtivos();
        abort_unless($this->podeCancelarPorPrazo($perfisAtivos), 403);

        $limite = Carbon::now()->subHours(ChamadoFluxoService::PRAZO_CHAMADO_ABERTO_HORAS);
        $query = $this->consultaPorSituacao(SituacaoChamadoEnum::ABERTO)
            ->where('CHAMADO.CHAMADO_DATA', '<=', $limite);

        return response($query->paginate($request->get('per_page', 15)));
    }

    public function cancelarChamadoExpirado(Request $request)
    {
        $perfisAtivos = $this->perfisAtivos();
        abort_unless($this->podeCancelarPorPrazo($perfisAtivos), 403);

        $request->validate([
            'CHAMADO_ID' => 'required|integer',
        ]);

        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->cancelarPorPrazoExcedido($chamado);

            return response([
                'cod' => 1,
                'msg' => 'Chamado cancelado por prazo excedido.',
            ]);
        });
    }

    /** Equipes cujo plantão cobria a data/hora informada (registro posterior). */
    public function equipesRegistroPosterior(Request $request)
    {
        abort_unless($this->podeCancelarPorPrazo($this->perfisAtivos()), 403);
        $request->validate([
            'CHAMADO_ID' => 'required|integer',
            'DATA' => 'nullable|date',
        ]);

        $chamado = Chamado::findOrFail($request->CHAMADO_ID);
        $retornoImediato = TipoChamadoService::retornoImediato($chamado->TG_CHAMADO_ID);
        $data = $request->DATA ? Carbon::parse($request->DATA)->format('Y-m-d H:i:s') : null;

        $equipes = !$data ? collect() : Equipe::with(['veiculo', 'equipeProfissional.profissional'])
            ->where('EQUIPE_DATA', '<=', $data)
            ->where('EQUIPE_DATA_FIM', '>=', $data)
            ->orderBy('EQUIPE_DATA')
            ->get()
            ->map(function ($equipe) {
                $profissionais = $equipe->equipeProfissional
                    ->map(function ($item) {
                        return optional($item->profissional)->PROFISSIONAL_NOME;
                    })->filter()->implode(', ');

                return [
                    'EQUIPE_ID' => $equipe->EQUIPE_ID,
                    'DESCRICAO' => optional($equipe->veiculo)->VEICULO_IDENTIFICACAO
                        . ' - ' . $equipe->EQUIPE_TURNO . ' ' . $equipe->EQUIPE_DATA->format('d/m/Y')
                        . ' - Equipe Nº ' . $equipe->EQUIPE_ID
                        . ($profissionais ? ' (' . $profissionais . ')' : ''),
                ];
            })
            ->sortBy('DESCRICAO')->values();

        $etapas = collect(ChamadoFluxoService::sequenciaEtapas($retornoImediato))
            ->map(function ($etapa) {
                return ['ID' => $etapa, 'DESCRICAO' => EtapaAtendimentoEnum::descricao($etapa)];
            });

        return response(['equipes' => $equipes, 'etapas' => $etapas]);
    }

    public function registrarAtendimentoPosterior(Request $request)
    {
        abort_unless($this->podeCancelarPorPrazo($this->perfisAtivos()), 403);
        $request->validate([
            'CHAMADO_ID' => 'required|integer',
            'EQUIPE_ID' => 'required|integer',
            'ETAPAS' => 'required|array',
            'JUSTIFICATIVA' => 'required|string|min:10|max:1500',
        ]);

        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->registrarAtendimentoPosterior(
                $chamado, (int) $request->EQUIPE_ID, $request->ETAPAS, $request->JUSTIFICATIVA
            );

            return response([
                'cod' => 1,
                'msg' => 'Atendimento registrado posteriormente e chamado concluído.',
            ]);
        });
    }

    private function consultaPorSituacao($situacao)
    {
        return Chamado::with(['paciente', 'unidadeSolicitante', 'unidadeDestino', 'procedimentos', 'situacaoAtual'])
            ->join('CHAMADO_SITUACAO as cs', 'CHAMADO.CHAMADO_ID', '=', 'cs.CHAMADO_ID')
            ->whereIn('cs.TG_SITUACAO_ID', (array) $situacao)
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))->from('CHAMADO_SITUACAO as cs2')
                    ->whereColumn('cs2.CHAMADO_ID', 'cs.CHAMADO_ID')
                    ->where(function ($q) {
                        $q->whereColumn('cs2.CHAMADO_SITUACAO_DATA', '>', 'cs.CHAMADO_SITUACAO_DATA')
                            ->orWhere(function ($q) {
                                $q->whereColumn('cs2.CHAMADO_SITUACAO_DATA', '=', 'cs.CHAMADO_SITUACAO_DATA')
                                    ->whereColumn('cs2.CHAMADO_SITUACAO_ID', '>', 'cs.CHAMADO_SITUACAO_ID');
                            });
                    });
            })
            ->select('CHAMADO.*', 'cs.TG_SITUACAO_ID')
            ->withCount(['viagens as VIAGENS_CONTABILIZADAS' => function ($viagens) {
                $viagens->where('TG_SITUACAO_ID', '!=', \App\MyLibs\SituacaoChamadoEnum::CANCELADO);
            }])
            ->orderBy('CHAMADO.TG_PRIORIDADE_ID')
            ->orderBy('CHAMADO.CHAMADO_DATA')
            ->orderByRaw('(SELECT PACIENTE_NOME FROM PACIENTE WHERE PACIENTE.PACIENTE_ID = CHAMADO.PACIENTE_ID)')
            ->orderBy('CHAMADO.CHAMADO_ID');
    }

    private function perfisAtivos()
    {
        return DB::table('USUARIO_PERFIL')
            ->where('USUARIO_ID', Auth::id())
            ->where('USUARIO_PERFIL_ATIVO', 1)
            ->pluck('PERFIL_ID')
            ->map(function ($perfil) {
                return (int) $perfil;
            });
    }

    private function podeVisualizarTodos($perfis)
    {
        return $perfis->intersect([
            PerfilEnum::DESENVOLVEDOR,
            PerfilEnum::ADMINISTRADOR,
            PerfilEnum::REGULADOR_CIA,
        ])->isNotEmpty();
    }

    private function podeCancelarPorPrazo($perfis)
    {
        return $perfis->intersect([
            PerfilEnum::DESENVOLVEDOR,
            PerfilEnum::ADMINISTRADOR,
            PerfilEnum::REGULADOR_CIA,
        ])->isNotEmpty();
    }
}
