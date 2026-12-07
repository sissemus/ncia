<?php

namespace App\Http\Controllers;

use App\Models\Chamado;
use App\Models\ChamadoSituacao;
use App\Models\Profissional;
use App\Models\TabelaGenerica;
use App\Models\Veiculo;
use App\MyLibs\PerfilEnum;
use App\MyLibs\SituacaoChamadoEnum;
use App\MyLibs\RTG;
use App\Services\TipoChamadoService;
use App\Services\ChamadoFluxoService;
use App\Services\EquipeAssistencialService;
use App\Services\PlantaoEquipeService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ChamadoAnalisarController extends Controller
{
    private $fluxo;
    private $acessoEquipe;

    public function __construct(ChamadoFluxoService $fluxo, EquipeAssistencialService $acessoEquipe)
    {
        $this->middleware('auth');
        $this->fluxo = $fluxo;
        $this->acessoEquipe = $acessoEquipe;
    }

    public function view()
    {
        $this->autorizarVisualizacao();
        $podeCancelarAtendimento = $this->podeAnalisar($this->perfisAtivos());

        return view('chamado_analisar.chamado_analisar_view', [
            'prioridades' => TabelaGenerica::prioridadePaciente(),
            'situacoesChamado' => TabelaGenerica::situacaoChamado(),
            'sexos' => TabelaGenerica::sexo(),
            'tiposChamado' => TabelaGenerica::tipoChamado(),
            'tiposPrecaucao' => TabelaGenerica::tipoPrecaucao(),
            'suportesO2' => TabelaGenerica::suporteO2(),
            'suportesHemodinamicos' => TabelaGenerica::suporteHemodinamico(),
            'motivosCancelamento' => TabelaGenerica::motivoCancelamento(),
            'podeCancelarAtendimento' => $podeCancelarAtendimento,
        ]);
    }

    public function search(Request $request)
    {
        $this->autorizarAnalise();
        $request->merge(['TG_SITUACAO_ID' => SituacaoChamadoEnum::EM_ANALISE]);

        return response(Chamado::pesquisarParaAnalise($request));
    }

    public function buscar($id)
    {
        $this->autorizarVisualizacao();
        $chamado = $this->carregarChamado($id);
        $this->autorizarConsultaChamado($chamado);

        return response($chamado);
    }

    public function veiculosDisponiveis()
    {
        $this->autorizarAnalise();
        $vigente = PlantaoEquipeService::vigente();

        $veiculos = Veiculo::with([
            'equipesAtivas' => function ($query) {
                PlantaoEquipeService::filtrarEncaminhamento($query)
                    ->whereHas('equipeProfissional', function ($query) {
                        $query->where('EQUIPE_PROFISSIONAL_ATIVO', 1);
                    })->orderBy('EQUIPE_ID');
            },
            'equipesAtivas.equipeProfissional' => function ($query) {
                $query->where('EQUIPE_PROFISSIONAL_ATIVO', 1);
            },
            'equipesAtivas.equipeProfissional.profissional',
            'vinculoAtivo.unidade',
        ])
            ->where('VEICULO_ATIVO', 1)
            ->where('TG_SITUACAO_VEICULO_ID', 1)
            ->whereHas('vinculoAtivo')
            ->whereHas('equipesAtivas', function ($query) {
                PlantaoEquipeService::filtrarEncaminhamento($query)
                    ->whereHas('equipeProfissional', function ($profissionais) {
                        $profissionais->where('EQUIPE_PROFISSIONAL_ATIVO', 1);
                    })
                    ;
            })
            ->orderBy('VEICULO_IDENTIFICACAO')
            ->get();

        $cargas = DB::table('CHAMADO_EQUIPE as ce_carga')
            ->join('EQUIPE as e_carga', 'e_carga.EQUIPE_ID', '=', 'ce_carga.EQUIPE_ID')
            ->join('CHAMADO_SITUACAO as cs_carga', 'cs_carga.CHAMADO_ID', '=', 'ce_carga.CHAMADO_ID')
            ->where('ce_carga.CHAMADO_EQUIPE_ATIVO', 1)
            ->whereIn('cs_carga.TG_SITUACAO_ID', [
                SituacaoChamadoEnum::EM_FILA,
                SituacaoChamadoEnum::EM_ATENDIMENTO,
            ])
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('CHAMADO_SITUACAO as cs_carga_nova')
                    ->whereColumn('cs_carga_nova.CHAMADO_ID', 'cs_carga.CHAMADO_ID')
                    ->where(function ($ordem) {
                        $ordem->whereColumn('cs_carga_nova.CHAMADO_SITUACAO_DATA', '>', 'cs_carga.CHAMADO_SITUACAO_DATA')
                            ->orWhere(function ($empate) {
                                $empate->whereColumn('cs_carga_nova.CHAMADO_SITUACAO_DATA', '=', 'cs_carga.CHAMADO_SITUACAO_DATA')
                                    ->whereColumn('cs_carga_nova.CHAMADO_SITUACAO_ID', '>', 'cs_carga.CHAMADO_SITUACAO_ID');
                            });
                    });
            })
            ->select('e_carga.VEICULO_ID', 'cs_carga.TG_SITUACAO_ID', DB::raw('COUNT(*) as TOTAL'))
            ->groupBy('e_carga.VEICULO_ID', 'cs_carga.TG_SITUACAO_ID')
            ->get()
            ->groupBy('VEICULO_ID');

        // Retorna somente os campos usados pelo modal. Além de reduzir a resposta,
        // evita que colunas legadas com codificação inválida interrompam o JSON.
        $opcoes = $veiculos->flatMap(function ($veiculo) use ($cargas, $vigente) {
            return $veiculo->equipesAtivas->map(function ($equipe) use ($veiculo, $cargas, $vigente) {
                $classificacao = PlantaoEquipeService::classificacao($equipe, $vigente);
                $vinculo = $veiculo->vinculoAtivo;
                $cargaVeiculo = $cargas->get((int) $veiculo->VEICULO_ID, collect());
                $ocupadoEmAtendimento = $cargaVeiculo->contains(function ($item) {
                    return (int) $item->TG_SITUACAO_ID === SituacaoChamadoEnum::EM_ATENDIMENTO;
                });
                $quantidadeEmFila = (int) optional($cargaVeiculo->first(function ($item) {
                    return (int) $item->TG_SITUACAO_ID === SituacaoChamadoEnum::EM_FILA;
                }))->TOTAL;

                return [
                    'VEICULO_ID' => $veiculo->VEICULO_ID,
                    'VEICULO_IDENTIFICACAO' => $this->textoJson($veiculo->VEICULO_IDENTIFICACAO),
                    'VEICULO_PLACA' => $this->textoJson($veiculo->VEICULO_PLACA),
                    'OCUPADO_EM_ATENDIMENTO' => $ocupadoEmAtendimento,
                    'QUANTIDADE_EM_FILA' => $quantidadeEmFila,
                    'PROXIMO_TURNO' => $classificacao['ordem'] === 1,
                    'PLANTAO_DESCRICAO' => $classificacao['descricao'],
                    'ORDEM_PLANTAO' => $classificacao['ordem'],
                    'equipe' => $equipe ? [
                        'EQUIPE_ID' => $equipe->EQUIPE_ID,
                        'VEICULO_ID' => $equipe->VEICULO_ID,
                        'EQUIPE_DATA' => $equipe->EQUIPE_DATA,
                        'EQUIPE_TURNO' => $this->textoJson($equipe->EQUIPE_TURNO),
                        'equipeProfissional' => $equipe->equipeProfissional->map(function ($item) {
                            return [
                                'EQUIPE_PROFISSIONAL_ID' => $item->EQUIPE_PROFISSIONAL_ID,
                                'PROFISSIONAL_ID' => $item->PROFISSIONAL_ID,
                                'EQUIPE_PROFISSIONAL_ATIVO' => $item->EQUIPE_PROFISSIONAL_ATIVO,
                                'profissional' => $item->profissional ? [
                                    'PROFISSIONAL_ID' => $item->profissional->PROFISSIONAL_ID,
                                    'PROFISSIONAL_NOME' => $this->textoJson($item->profissional->PROFISSIONAL_NOME),
                                ] : null,
                            ];
                        })->values(),
                    ] : null,
                    'vinculoAtivo' => $vinculo ? [
                        'VEICULO_UNIDADE_ID' => $vinculo->VEICULO_UNIDADE_ID,
                        'UNIDADE_ID' => $vinculo->UNIDADE_ID,
                        'unidade' => $vinculo->unidade ? [
                            'UNIDADE_ID' => $vinculo->unidade->UNIDADE_ID,
                            'UNIDADE_NOME' => $this->textoJson($vinculo->unidade->UNIDADE_NOME),
                        ] : null,
                    ] : null,
                ];
            });
        })->sortBy('ORDEM_PLANTAO')->values();

        return response()->json($opcoes);
    }

    public function recepcionar(Request $request)
    {
        $this->autorizarAnalise();
        $request->validate(['CHAMADO_ID' => 'required|integer']);

        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->recepcionar($chamado);

            return response(['cod' => 1, 'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)]);
        });
    }

    public function alterarTipo(Request $request)
    {
        $this->autorizarAnalise();
        $request->validate([
            'CHAMADO_ID' => 'required|integer|exists:CHAMADO,CHAMADO_ID',
            'TG_CHAMADO_ID' => [
                'required', 'integer',
                \Illuminate\Validation\Rule::exists('TABELA_GENERICA', 'COLUNA_ID')
                    ->where('TABELA_ID', RTG::TIPO_CHAMADO)->where('ATIVO', 1),
            ],
        ]);
        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->validarSituacao($chamado, [SituacaoChamadoEnum::EM_ANALISE]);
            $viagem = $chamado->viagemAtual()->lockForUpdate()->firstOrFail();
            $novoTipo = (int) $request->TG_CHAMADO_ID;
            abort_if(TipoChamadoService::retorno($novoTipo) && !$viagem->RETORNO,
                422, 'Retorno exige uma ida concluída e deve ser aberto pela consulta.');
            if ((int) $chamado->TG_CHAMADO_ID !== $novoTipo) {
                $anterior = $chamado->TG_CHAMADO_ID;
                $tipos = TabelaGenerica::tipoChamado()->keyBy('COLUNA_ID');
                $descricaoAnterior = $tipos->get($anterior)->DESCRICAO ?? (string) $anterior;
                $descricaoNova = $tipos->get($novoTipo)->DESCRICAO ?? (string) $novoTipo;
                $chamado->TG_CHAMADO_ID = $novoTipo;
                $chamado->save();
                $viagem->TG_CHAMADO_ID = $novoTipo;
                $dados = $viagem->DADOS;
                $dados['TG_CHAMADO_ID'] = $novoTipo;
                $viagem->DADOS = $dados;
                $viagem->save();
                ChamadoSituacao::create([
                    'CHAMADO_ID' => $chamado->CHAMADO_ID,
                    'TG_SITUACAO_ID' => SituacaoChamadoEnum::EM_ANALISE,
                    'CHAMADO_SITUACAO_DATA' => Carbon::now(),
                    'CHAMADO_SITUACAO_OBSERVACAO' => 'Tipo de chamado alterado pela Regulação CIA de '
                        . $descricaoAnterior . ' para ' . $descricaoNova . '.',
                    'USUARIO_ID' => Auth::id(),
                ]);
            }
            return response(['cod' => 1, 'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)]);
        });
    }

    public function encaminhar(Request $request)
    {
        $this->autorizarAnalise();
        $request->validate([
            'CHAMADO_ID' => 'required|integer',
            'EQUIPE_ID' => 'required|integer',
        ]);

        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->encaminhar($chamado, $request->EQUIPE_ID);

            return response(['cod' => 1, 'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)]);
        });
    }

    public function alterarVinculo(Request $request)
    {
        $this->autorizarAnalise();
        $request->merge([
            'CHAMADO_SITUACAO_OBSERVACAO' => trim((string) $request->CHAMADO_SITUACAO_OBSERVACAO),
        ]);
        $request->validate([
            'CHAMADO_ID' => 'required|integer',
            'CHAMADO_EQUIPE_ID' => 'required|integer',
            'EQUIPE_ID' => 'required|integer',
            'CHAMADO_SITUACAO_OBSERVACAO' => 'required|string|max:2000',
        ]);

        $chamado = $this->fluxo->alterarVinculo(
            $request->CHAMADO_ID,
            $request->CHAMADO_EQUIPE_ID,
            $request->EQUIPE_ID,
            $request->CHAMADO_SITUACAO_OBSERVACAO
        );

        return response(['cod' => 1, 'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)]);
    }

    public function cancelar(Request $request)
    {
        $this->autorizarAnalise();
        $request->validate([
            'CHAMADO_ID' => 'required|integer',
            'MOTIVO_CANCELAMENTO_ID' => 'required|integer',
            'CHAMADO_SITUACAO_OBSERVACAO' => 'required|string',
        ]);

        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->cancelarAnalise(
                $chamado,
                $request->MOTIVO_CANCELAMENTO_ID,
                $request->CHAMADO_SITUACAO_OBSERVACAO
            );

            return response(['cod' => 1, 'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)]);
        });
    }

    public function cancelarAtendimento(Request $request)
    {
        $this->autorizarAtendimento();
        $request->merge([
            'CHAMADO_SITUACAO_OBSERVACAO' => trim((string) $request->CHAMADO_SITUACAO_OBSERVACAO),
        ]);
        $request->validate([
            'CHAMADO_ID' => 'required|integer',
            'MOTIVO_CANCELAMENTO_ID' => 'required|integer',
            'CHAMADO_SITUACAO_OBSERVACAO' => 'required|string',
        ]);

        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->cancelarAtendimento(
                $chamado,
                $request->MOTIVO_CANCELAMENTO_ID,
                $request->CHAMADO_SITUACAO_OBSERVACAO
            );

            return response(['cod' => 1, 'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)]);
        });
    }

    public function confirmarCancelamento(Request $request)
    {
        $this->autorizarAtendimento();
        $request->merge(['COMPLEMENTO' => trim((string) $request->COMPLEMENTO)]);
        $request->validate([
            'CHAMADO_ID' => 'required|integer',
            'COMPLEMENTO' => 'required|string|max:2000',
        ]);

        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->confirmarCancelamento($chamado, $request->COMPLEMENTO);

            return response(['cod' => 1, 'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)]);
        });
    }

    public function concluir(Request $request)
    {
        $this->autorizarAtendimento();
        $request->validate(['CHAMADO_ID' => 'required|integer|exists:CHAMADO,CHAMADO_ID']);

        return DB::transaction(function () use ($request) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->fluxo->concluirAtendimento($chamado);

            return response(['cod' => 1, 'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)]);
        });
    }

    private function carregarChamado($id)
    {
        $chamado = Chamado::with([
            'paciente',
            'unidadeSolicitante',
            'unidadeDestino',
            'procedimentos',
            'diagnosticos',
            'situacoes.usuario',
            'atualizacoesClinicas.usuario',
            'etapasAtendimento.usuario',
            'situacaoAtual',
            'viagens.situacoes.usuario', 'viagens.etapasAtendimento.usuario', 'viagemAtual',
            'vinculosEquipe.equipe.veiculo',
            'vinculosEquipe.equipe.equipeProfissional.profissional',
        ])->findOrFail($id);

        $profissional = trim((string) $chamado->CHAMADO_PROFISSIONAL_SOLICITANTE);
        if (ctype_digit($profissional)) {
            $profissionalModel = Profissional::find((int) $profissional);
            $profissional = $profissionalModel ? $profissionalModel->PROFISSIONAL_NOME : $profissional;
        }

        $chamado->setAttribute('profissionalSolicitanteNome', $profissional ?: '-');

        return $chamado;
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

    private function podeAnalisar($perfis)
    {
        return $perfis->intersect([
            PerfilEnum::DESENVOLVEDOR,
            PerfilEnum::ADMINISTRADOR,
            PerfilEnum::REGULADOR_CIA,
        ])->isNotEmpty();
    }

    private function podeAtender($perfis)
    {
        return $this->podeAnalisar($perfis)
            || $perfis->contains(PerfilEnum::EQUIPE_ASSISTENCIAL);
    }

    private function autorizarVisualizacao()
    {
        abort_unless($this->podeAtender($this->perfisAtivos()), 403);
    }

    private function autorizarAnalise()
    {
        abort_unless($this->podeAnalisar($this->perfisAtivos()), 403);
    }

    private function autorizarAtendimento()
    {
        abort_unless($this->podeAnalisar($this->perfisAtivos()), 403);
    }

    private function autorizarConsultaChamado(Chamado $chamado)
    {
        $perfis = $this->perfisAtivos();
        if ($this->podeAnalisar($perfis)) {
            return;
        }

        abort_unless(
            $perfis->contains(PerfilEnum::EQUIPE_ASSISTENCIAL)
                && $chamado->situacaoAtual
                && in_array((int) $chamado->situacaoAtual->TG_SITUACAO_ID, [
                    SituacaoChamadoEnum::EM_FILA,
                    SituacaoChamadoEnum::EM_ATENDIMENTO,
                ], true)
                && $this->acessoEquipe->usuarioPodeConsultarChamado($chamado),
            403
        );
    }

    private function textoJson($valor)
    {
        if ($valor === null) {
            return null;
        }

        $texto = (string) $valor;
        if (mb_check_encoding($texto, 'UTF-8')) {
            return $texto;
        }

        return mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    }
}
