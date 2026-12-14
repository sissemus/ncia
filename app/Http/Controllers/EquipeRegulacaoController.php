<?php

namespace App\Http\Controllers;

use App\Http\Requests\EquipeRegulacao\EquipeRegulacaoRequest;
use App\Models\EquipeRegulacao;
use App\Services\EquipeRegulacaoService;
use App\Services\PlantaoEquipeService;
use Illuminate\Http\Request;

/**
 * Cadastro das equipes de regulação (Reguladores CIA por dia e turno).
 * Acesso: aplicação "equipe_regulacao" + perfil Regulador CIA ou Desenvolvedor.
 */
class EquipeRegulacaoController extends Controller
{
    /** @var EquipeRegulacaoService */
    private $servico;

    public function __construct(EquipeRegulacaoService $servico)
    {
        $this->servico = $servico;
        $this->middleware(function ($request, $next) {
            abort_unless($this->servico->usuarioPodeGerenciar(), 403);
            return $next($request);
        });
    }

    public function view()
    {
        $plantaoVigente = PlantaoEquipeService::vigente();

        return view('equipe_regulacao.equipe_regulacao_view', compact('plantaoVigente'));
    }

    public function search(Request $request)
    {
        return response(EquipeRegulacao::pesquisar($request));
    }

    public function buscar($id)
    {
        return response(EquipeRegulacao::with('integrantes.usuario')->findOrFail($id));
    }

    public function usuariosElegiveis()
    {
        return response($this->servico->usuariosElegiveis());
    }

    public function inserir(EquipeRegulacaoRequest $request)
    {
        $id = $this->servico->salvar($request->validated());

        return response(EquipeRegulacao::with('integrantes.usuario')->findOrFail($id), 201);
    }

    public function alterar(EquipeRegulacaoRequest $request)
    {
        $dados = $request->validated();
        $id = $this->servico->salvar($dados, $dados['EQUIPE_REGULACAO_ID']);

        return response(EquipeRegulacao::with('integrantes.usuario')->findOrFail($id));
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
