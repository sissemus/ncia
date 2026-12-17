<?php

namespace App\Http\Controllers;

use App\Models\Chamado;
use App\Models\Profissional;
use App\Models\TabelaGenerica;
use App\MyLibs\PerfilEnum;
use App\MyLibs\SituacaoChamadoEnum;
use App\Services\ChamadoFluxoService;
use App\Services\EquipeAssistencialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ChamadoAcompanhamentoController extends Controller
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
        $perfis = $this->perfisAtivos();
        $this->autorizarVisualizacao($perfis);

        $prioridades = TabelaGenerica::prioridadePaciente();
        $situacoesChamado = TabelaGenerica::situacaoChamado();
        $sexos = TabelaGenerica::sexo();
        $tiposChamado = TabelaGenerica::tipoChamado();
        $tiposPrecaucao = TabelaGenerica::tipoPrecaucao();
        $suportesO2 = TabelaGenerica::suporteO2();
        $suportesHemodinamicos = TabelaGenerica::suporteHemodinamico();
        $motivosCancelamento = TabelaGenerica::motivoCancelamento();
        $podeEncerrar = false;
        $podeAlterarVinculo = $this->podeVisualizarTodos($perfis);
        $somenteEmAtendimento = false;
        $unidades = \App\Models\Unidade::all();

        return view("chamado_acompanhamento.chamado_acompanhamento_view", compact(
            'prioridades',
            'situacoesChamado',
            'sexos',
            'tiposChamado',
            'tiposPrecaucao',
            'suportesO2',
            'suportesHemodinamicos',
            'motivosCancelamento',
            'podeEncerrar',
            'podeAlterarVinculo',
            'somenteEmAtendimento',
            'unidades'
        ));
    }

    public function search(Request $request)
    {
        $perfis = $this->perfisAtivos();
        $this->autorizarVisualizacao($perfis);

        $userUnidades = null;
        $equipeIds = null;

        if ($this->podeConsultarTodos($perfis)) {
            $userUnidades = null;
        } elseif ($perfis->contains(PerfilEnum::EQUIPE_ASSISTENCIAL)) {
            $equipeIds = $this->acessoEquipe->equipeIdsDoUsuario(false)->all();
        } elseif ($perfis->contains(PerfilEnum::UNIDADE)) {
            $userUnidades = $this->unidadesDoUsuario();

            if (empty($userUnidades)) {
                return response()->json([
                    'current_page' => 1,
                    'data' => [],
                    'total' => 0,
                    'last_page' => 1
                ]);
            }
        }

        $chamados = Chamado::pesquisarAcompanhamento($request, $userUnidades, $equipeIds);

        return response($chamados);
    }

    public function buscar($id)
    {
        $perfis = $this->perfisAtivos();
        $this->autorizarVisualizacao($perfis);

        $chamado = $this->carregarChamado($id);
        $this->autorizarChamado($chamado, $perfis);

        return response($chamado);
    }

    public function cancelar(Request $request)
    {
        $perfis = $this->perfisAtivos();
        abort_unless($this->podeEncerrar($perfis), 403);

        $request->merge([
            'CHAMADO_SITUACAO_OBSERVACAO' => trim((string) $request->CHAMADO_SITUACAO_OBSERVACAO),
        ]);

        $request->validate([
            'CHAMADO_ID' => 'required|integer',
            'MOTIVO_CANCELAMENTO_ID' => 'required|integer',
            'CHAMADO_SITUACAO_OBSERVACAO' => 'required|string',
        ]);

        return DB::transaction(function () use ($request, $perfis) {
            $chamado = Chamado::lockForUpdate()->findOrFail($request->CHAMADO_ID);
            $this->autorizarChamado($chamado, $perfis);

            $this->fluxo->cancelarAtendimento(
                $chamado,
                $request->MOTIVO_CANCELAMENTO_ID,
                $request->CHAMADO_SITUACAO_OBSERVACAO
            );

            return response([
                'cod' => 1,
                'retorno' => $this->carregarChamado($chamado->CHAMADO_ID)
            ]);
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
            'situacoes' => function ($query) {
                $query->orderBy('CHAMADO_SITUACAO_DATA', 'asc')
                      ->orderBy('CHAMADO_SITUACAO_ID', 'asc');
            },
            'situacoes.usuario',
            'atualizacoesClinicas.usuario',
            'etapasAtendimento.usuario',
            'situacaoAtual',
            'viagens.situacoes.usuario', 'viagens.etapasAtendimento.usuario', 'viagemAtual',
            'vinculosEquipe.equipe.veiculo',
            'vinculosEquipe.equipe.equipeProfissional.profissional'
        ])->findOrFail($id);

        $profissional = trim((string) $chamado->CHAMADO_PROFISSIONAL_SOLICITANTE);

        if (ctype_digit($profissional)) {
            $profissionalModel = Profissional::find((int) $profissional);
            $profissional = $profissionalModel ? $profissionalModel->PROFISSIONAL_NOME : $profissional;
        }

        $chamado->setAttribute('profissionalSolicitanteNome', $profissional ?: '-');

        $unidadeSol = $chamado->unidadeSolicitante;
        if (!$unidadeSol && $chamado->UNIDADE_ID_SOLICITANTE) {
            $unidadeSol = \App\Models\Unidade::find($chamado->UNIDADE_ID_SOLICITANTE);
        }
        $chamado->setAttribute('unidadeSolicitanteNome', $unidadeSol ? $unidadeSol->UNIDADE_NOME : '-');

        $unidadeDest = $chamado->unidadeDestino;
        if (!$unidadeDest && $chamado->UNIDADE_ID_DESTINO) {
            $unidadeDest = \App\Models\Unidade::find($chamado->UNIDADE_ID_DESTINO);
        }
        $chamado->setAttribute('unidadeDestinoNome', $unidadeDest ? $unidadeDest->UNIDADE_NOME : '-');

        return $chamado;
    }

    private function autorizarChamado(Chamado $chamado, $perfis)
    {
        if ($this->podeConsultarTodos($perfis)) {
            return;
        }

        if ($perfis->contains(PerfilEnum::EQUIPE_ASSISTENCIAL)) {
            abort_unless($this->acessoEquipe->usuarioPodeConsultarChamado($chamado), 403);

            return;
        }

        if ($perfis->contains(PerfilEnum::UNIDADE)) {
            abort_unless(
                (in_array((int) $chamado->UNIDADE_ID_SOLICITANTE, $this->unidadesDoUsuario(), true)
                    || $chamado->viagens()->where('NUMERO', 1)
                        ->whereIn('UNIDADE_ID_SOLICITANTE', $this->unidadesDoUsuario())->exists()),
                403
            );

            return;
        }

        abort(403);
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

    private function unidadesDoUsuario()
    {
        return DB::table("USUARIO_UNIDADE")
            ->where("USUARIO_ID", Auth::id())
            ->pluck("UNIDADE_ID")
            ->map(function ($unidade) {
                return (int) $unidade;
            })
            ->all();
    }

    private function podeVisualizarTodos($perfis)
    {
        return $perfis->intersect([
            PerfilEnum::DESENVOLVEDOR,
            PerfilEnum::ADMINISTRADOR,
            PerfilEnum::REGULADOR_CIA,
        ])->isNotEmpty();
    }

    /** Visualiza chamados de todas as unidades (inclui o perfil somente consulta). */
    private function podeConsultarTodos($perfis)
    {
        return $this->podeVisualizarTodos($perfis)
            || $perfis->contains(PerfilEnum::COORDENACAO_CIA);
    }

    private function podeEncerrar($perfis)
    {
        return $perfis->intersect([
            PerfilEnum::DESENVOLVEDOR,
            PerfilEnum::ADMINISTRADOR,
            PerfilEnum::REGULADOR_CIA,
        ])->isNotEmpty();
    }

    private function autorizarVisualizacao($perfis)
    {
        abort_unless($perfis->intersect([
            PerfilEnum::DESENVOLVEDOR,
            PerfilEnum::ADMINISTRADOR,
            PerfilEnum::REGULADOR_CIA,
            PerfilEnum::UNIDADE,
            PerfilEnum::EQUIPE_ASSISTENCIAL,
            PerfilEnum::COORDENACAO_CIA,
        ])->isNotEmpty(), 403);
    }
}
