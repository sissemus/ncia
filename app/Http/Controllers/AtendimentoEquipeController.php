<?php

namespace App\Http\Controllers;

use App\Models\TabelaGenerica;
use App\Models\Chamado;
use App\Models\ChamadoEquipe;
use App\MyLibs\PerfilEnum;
use App\Services\AtendimentoEquipeService;
use App\Services\EquipeAssistencialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AtendimentoEquipeController extends Controller
{
    private $atendimento;
    private $acessoEquipe;

    public function __construct(AtendimentoEquipeService $atendimento, EquipeAssistencialService $acessoEquipe)
    {
        $this->middleware('auth');
        $this->atendimento = $atendimento;
        $this->acessoEquipe = $acessoEquipe;
    }

    public function view()
    {
        $this->autorizarAtendimentoEquipe();

        return view('atendimento_equipe.atendimento_equipe_view', [
            'prioridades' => TabelaGenerica::prioridadePaciente(),
            'tiposChamado' => TabelaGenerica::tipoChamado(),
            'sexos' => TabelaGenerica::sexo(),
            'tiposPrecaucao' => TabelaGenerica::tipoPrecaucao(),
            'suportesO2' => TabelaGenerica::suporteO2(),
            'suportesHemodinamicos' => TabelaGenerica::suporteHemodinamico(),
            // O motivo de prazo excedido é exclusivo da regulação.
            'motivosCancelamento' => collect(TabelaGenerica::motivoCancelamento())
                ->reject(function ($motivo) {
                    return strpos((string) $motivo->DESCRICAO, 'PRAZO DE') === 0;
                })->values(),
        ]);
    }

    public function chamado($id)
    {
        $this->autorizarAtendimentoEquipe();
        $chamado = Chamado::with([
            'paciente', 'unidadeSolicitante', 'unidadeDestino', 'procedimentos',
            'diagnosticos', 'situacaoAtual', 'situacoes.usuario',
            'atualizacoesClinicas.usuario', 'etapasAtendimento.usuario',
            'viagens.situacoes.usuario', 'viagens.etapasAtendimento.usuario',
            'viagemAtual', 'vinculosEquipe.equipe.veiculo',
            'vinculosEquipe.equipe.equipeProfissional.profissional',
        ])->findOrFail($id);

        if ($this->acessoEquipe->usuarioPodeOperarTodasEquipes()) {
            abort_unless(ChamadoEquipe::where('CHAMADO_ID', $chamado->CHAMADO_ID)
                ->where('CHAMADO_EQUIPE_ATIVO', 1)->exists(), 403);
        } else {
            abort_unless($this->acessoEquipe->vinculoAtivoDoUsuario($chamado), 403);
        }
        abort_unless($chamado->situacaoAtual && in_array((int) $chamado->situacaoAtual->TG_SITUACAO_ID, [
            \App\MyLibs\SituacaoChamadoEnum::EM_FILA,
            \App\MyLibs\SituacaoChamadoEnum::EM_ATENDIMENTO,
        ], true), 403);

        return response()->json($chamado);
    }

    public function fila()
    {
        $this->autorizarAtendimentoEquipe();
        $acessoGlobal = $this->acessoEquipe->usuarioPodeOperarTodasEquipes();

        return response()->json([
            'chamados' => $this->atendimento->listarFilaDoUsuario(),
            'acessoGlobal' => $acessoGlobal,
            'possuiVinculoProfissional' => $this->acessoEquipe->equipeIdsDoUsuario(true)->isNotEmpty(),
        ]);
    }

    public function avancar(Request $request)
    {
        $this->autorizarAtendimentoEquipe();
        $request->validate([
            'CHAMADO_ID' => 'required|integer|exists:CHAMADO,CHAMADO_ID',
            'ETAPA_ESPERADA_ID' => 'required|integer|between:1,9',
            'CHAMADO_EQUIPE_ID' => 'sometimes|required|integer',
        ]);

        $resultado = $this->atendimento->avancar(
            (int) $request->CHAMADO_ID,
            (int) $request->ETAPA_ESPERADA_ID,
            $request->input('CHAMADO_EQUIPE_ID')
        );

        return response()->json([
            'cod' => 1,
            'msg' => $resultado['descricao'] . ' registrado com sucesso.',
            'etapa' => $resultado,
        ]);
    }

    public function cancelar(Request $request)
    {
        $this->autorizarAtendimentoEquipe();
        $request->merge(['JUSTIFICATIVA' => trim((string) $request->JUSTIFICATIVA)]);
        $request->validate([
            'CHAMADO_ID' => 'required|integer|exists:CHAMADO,CHAMADO_ID',
            'MOTIVO_CANCELAMENTO_ID' => 'required|integer',
            'JUSTIFICATIVA' => 'required|string|max:2000',
        ]);

        $this->atendimento->solicitarCancelamento(
            (int) $request->CHAMADO_ID,
            (int) $request->MOTIVO_CANCELAMENTO_ID,
            $request->JUSTIFICATIVA
        );

        return response()->json([
            'cod' => 1,
            'msg' => 'Cancelamento solicitado. A ambulância foi liberada e a regulação fará a confirmação.',
        ]);
    }

    private function autorizarAtendimentoEquipe()
    {
        $possuiPerfil = DB::table('USUARIO_PERFIL')
            ->where('USUARIO_ID', Auth::id())
            ->whereIn('PERFIL_ID', [
                PerfilEnum::DESENVOLVEDOR,
                PerfilEnum::EQUIPE_ASSISTENCIAL,
                PerfilEnum::REGULADOR_CIA,
                PerfilEnum::ADMINISTRADOR,
            ])
            ->where('USUARIO_PERFIL_ATIVO', 1)
            ->exists();

        abort_unless($possuiPerfil, 403);
    }
}
