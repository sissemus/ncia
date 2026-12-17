<?php

namespace App\Http\Controllers;

use App\Http\Requests\EquipeRegulacao\EquipeRegulacaoRequest;
use App\Models\EquipeRegulacao;
use App\Services\EquipeRegulacaoService;
use App\Services\PerfilConsultaService;
use App\Services\PlantaoEquipeService;
use Illuminate\Http\Request;

/**
 * Cadastro das equipes de regulação (Reguladores CIA e Administradores por dia e turno).
 * Acesso: aplicação "equipe_regulacao", liberada aos perfis na tela de Perfis.
 */
class EquipeRegulacaoController extends Controller
{
    /** @var EquipeRegulacaoService */
    private $servico;

    public function __construct(EquipeRegulacaoService $servico)
    {
        $this->servico = $servico;
    }

    public function view()
    {
        $plantaoVigente = PlantaoEquipeService::vigente();
        $podeEditar = !PerfilConsultaService::somenteConsulta();

        return view('equipe_regulacao.equipe_regulacao_view', compact('plantaoVigente', 'podeEditar'));
    }

    public function search(Request $request)
    {
        return response(EquipeRegulacao::pesquisar($request));
    }

    public function buscar($id)
    {
        return response(EquipeRegulacao::with(EquipeRegulacao::RELACOES)->findOrFail($id));
    }

    public function usuariosElegiveis()
    {
        return response($this->servico->usuariosElegiveis());
    }

    public function inserir(EquipeRegulacaoRequest $request)
    {
        $id = $this->servico->salvar($request->validated());

        return response(EquipeRegulacao::with(EquipeRegulacao::RELACOES)->findOrFail($id), 201);
    }

    public function alterar(EquipeRegulacaoRequest $request)
    {
        $dados = $request->validated();
        $id = $this->servico->salvar($dados, $dados['EQUIPE_REGULACAO_ID']);

        return response(EquipeRegulacao::with(EquipeRegulacao::RELACOES)->findOrFail($id));
    }

    public function repetir(Request $request)
    {
        $dados = $request->validate(['EQUIPE_REGULACAO_ID' => 'required|integer|min:1']);
        $id = $this->servico->repetirNoProximoPlantao($dados['EQUIPE_REGULACAO_ID']);
        $equipe = EquipeRegulacao::findOrFail($id);

        return response()->json([
            'EQUIPE_REGULACAO_ID' => $id,
            'mensagem' => "Equipe de regulação Nº {$id} criada para "
                . $equipe->EQUIPE_REGULACAO_DATA->format('d/m/Y') . " - {$equipe->EQUIPE_REGULACAO_TURNO}.",
        ], 201);
    }

    /** Desativação lógica (nunca exclui fisicamente). */
    public function deletar(Request $request)
    {
        $dados = $request->validate(['EQUIPE_REGULACAO_ID' => 'required|integer|min:1']);
        $equipe = $this->servico->desativar($dados['EQUIPE_REGULACAO_ID']);

        return response()->json([
            'sucesso' => true,
            'mensagem' => "Equipe de regulação Nº {$equipe->EQUIPE_REGULACAO_ID} desativada com sucesso.",
        ]);
    }
}
