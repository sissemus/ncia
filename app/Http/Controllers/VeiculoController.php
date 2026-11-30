<?php

namespace App\Http\Controllers;

use App\Http\Requests\Veiculo\VeiculoCreateRequest;
use App\Http\Requests\Veiculo\VeiculoUpdateRequest;
use App\Models\Veiculo;
use App\Models\VeiculoUnidade;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VeiculoController extends Controller
{
    public function view()
    {
        $tiposVeiculo = \App\Models\TabelaGenerica::tipoVeiculo();
        $situacoesVeiculo = \App\Models\TabelaGenerica::situacaoVeiculo();
        $unidades = \App\Models\Unidade::where('UNIDADE_ATIVO', 1)
            ->where('UNIDADE_SOLICITANTE', 1)
            ->orderBy('UNIDADE_NOME')
            ->get();
        return view("veiculo.veiculo_view", compact('tiposVeiculo', 'situacoesVeiculo', 'unidades'));
    }

    public function inserir(VeiculoCreateRequest $request)
    {
        $veiculo = DB::transaction(function () use ($request) {
            $veiculo = new Veiculo($request->validated());
            $veiculo->save();

            VeiculoUnidade::create([
                'VEICULO_ID' => $veiculo->VEICULO_ID,
                'UNIDADE_ID' => $request->UNIDADE_ID,
                'VEICULO_UNIDADE_DT_INI' => Carbon::parse($request->VEICULO_UNIDADE_DT_INI),
                'VEICULO_UNIDADE_DT_FIM' => null
            ]);
            return $veiculo;
        });

        return response($veiculo->load(Veiculo::relacionamento()), 201);
    }

    public function listar()
    {
        $veiculos = Veiculo::where("VEICULO_ATIVO", 1)
            ->orderBy("VEICULO_IDENTIFICACAO")
            ->get();

        return response($veiculos);
    }

    public function pesquisar(Request $request)
    {
        return response(Veiculo::pesquisar($request));
    }

    public function pesquisarCadastrar(Request $request)
    {
        return response(Veiculo::pesquisarCadastrar($request));
    }

    public function search(Request $request)
    {
        // dd(now()->startOfDay(), now()->addDay()->endOfDay());
        return response(Veiculo::pesquisar($request));
    }

    public function searchCadastrar(Request $request)
    {
        return response(Veiculo::pesquisarCadastrar($request));
    }

    public function buscar($id)
    {
        return response(Veiculo::buscar($id));
    }

    public function alterar(VeiculoUpdateRequest $request)
    {
        $veiculo = DB::transaction(function () use ($request) {
            $veiculo = Veiculo::lockForUpdate()->findOrFail($request->VEICULO_ID);
            $this->validarSemEquipeAtiva($veiculo, $request->VEICULO_ATIVO, $request->TG_SITUACAO_VEICULO_ID);
            $veiculo->fill($request->validated());
            $veiculo->VEICULO_IDENTIFICACAO = mb_strtoupper($veiculo->VEICULO_IDENTIFICACAO, 'UTF-8');
        
            $vinculoAtivo = VeiculoUnidade::ondeAtivo($veiculo->VEICULO_ID)->first();

            $novaUnidadeId = (int) $request->UNIDADE_ID;
            $dtIni = Carbon::parse($request->VEICULO_UNIDADE_DT_INI);

            if ($vinculoAtivo && (int) $vinculoAtivo->UNIDADE_ID !== $novaUnidadeId) {
                $novaData = $dtIni->format('Y-m-d');
                $dataAntiga = $vinculoAtivo->VEICULO_UNIDADE_DT_INI ? Carbon::parse($vinculoAtivo->VEICULO_UNIDADE_DT_INI)->format('Y-m-d') : null;

                if ($dataAntiga && $novaData === $dataAntiga) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'VEICULO_UNIDADE_DT_INI' => ['A data do vínculo deve ser alterada quando a unidade vinculada ao veículo for alterada.']
                    ]);
                }

                if ($dataAntiga && $novaData < $dataAntiga) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'VEICULO_UNIDADE_DT_INI' => ['A data do novo vínculo não pode ser anterior à data do vínculo anterior.']
                    ]);
                }

                // Unidade alterada: encerrar o vínculo anterior e criar o novo
                $dataIniAntiga = Carbon::parse($vinculoAtivo->VEICULO_UNIDADE_DT_INI);
                $dtFimAnterior = $dtIni->copy()->subDay();
                $vinculoAtivo->VEICULO_UNIDADE_DT_FIM = $dataIniAntiga->isAfter($dtFimAnterior) ? $dataIniAntiga : $dtFimAnterior;
                $vinculoAtivo->save();

                VeiculoUnidade::create([
                    'VEICULO_ID' => $veiculo->VEICULO_ID,
                    'UNIDADE_ID' => $novaUnidadeId,
                    'VEICULO_UNIDADE_DT_INI' => $dtIni,
                    'VEICULO_UNIDADE_DT_FIM' => null
                ]);
            } else if (!$vinculoAtivo) {
                // Nenhum vínculo ativo: criar novo
                VeiculoUnidade::create([
                    'VEICULO_ID' => $veiculo->VEICULO_ID,
                    'UNIDADE_ID' => $novaUnidadeId,
                    'VEICULO_UNIDADE_DT_INI' => $dtIni,
                    'VEICULO_UNIDADE_DT_FIM' => null
                ]);
            } else {
                // Mesma unidade: apenas atualiza data se tiver sido alterada
                $vinculoAtivo->VEICULO_UNIDADE_DT_INI = $dtIni;
                $vinculoAtivo->save();
            }

            $veiculo->save();
            return $veiculo;
        });

        return response($veiculo->load(Veiculo::relacionamento()));
    }

    public function deletar(Request $request)
    {
        $veiculo = Veiculo::findOrFail($request->id);
        $this->validarSemEquipeAtiva($veiculo, 0, $veiculo->TG_SITUACAO_VEICULO_ID);
        $veiculo->VEICULO_ATIVO = 0;
        $veiculo->save();

        return response($veiculo);
    }

    public function alterarSituacao(Request $request)
    {
        $request->validate([
            'VEICULO_ID' => 'required|integer|exists:VEICULO,VEICULO_ID',
            'TG_SITUACAO_VEICULO_ID' => 'required|integer'
        ]);

        $veiculo = Veiculo::findOrFail($request->VEICULO_ID);
        $this->validarSemEquipeAtiva($veiculo, $veiculo->VEICULO_ATIVO, $request->TG_SITUACAO_VEICULO_ID);
        $veiculo->TG_SITUACAO_VEICULO_ID = $request->TG_SITUACAO_VEICULO_ID;
        $veiculo->save();

        return response($veiculo);
    }

    /**
     * Impede que o veículo seja desativado ou fique inoperante enquanto houver
     * equipe ativa vinculada a ele. Só bloqueia quando há mudança de fato
     * (estava ativo/operante e passaria a inativo/inoperante).
     */
    private function validarSemEquipeAtiva(Veiculo $veiculo, $novoAtivo, $novaSituacao)
    {
        $desativando = (int) $veiculo->VEICULO_ATIVO === 1 && (int) $novoAtivo === 0;
        $tornandoInoperante = (int) $veiculo->TG_SITUACAO_VEICULO_ID === 1 && (int) $novaSituacao !== 1;

        if (!$desativando && !$tornandoInoperante) {
            return;
        }

        $equipes = $veiculo->equipesAtivas()->orderBy('EQUIPE_DATA')->get();
        if ($equipes->isEmpty()) {
            return;
        }

        $lista = $equipes->map(function ($equipe) {
            $data = $equipe->EQUIPE_DATA ? Carbon::parse($equipe->EQUIPE_DATA)->format('d/m/Y') : '-';
            return "Equipe #{$equipe->EQUIPE_ID} ({$equipe->EQUIPE_TURNO} - {$data})";
        })->implode(', ');

        $acao = $desativando ? 'desativar' : 'deixar inoperante';
        $campo = $desativando ? 'VEICULO_ATIVO' : 'TG_SITUACAO_VEICULO_ID';

        throw \Illuminate\Validation\ValidationException::withMessages([
            $campo => ["Não é possível {$acao} o veículo {$veiculo->VEICULO_IDENTIFICACAO}: há equipe(s) ativa(s) vinculada(s) a ele: {$lista}. Desative a equipe primeiro."]
        ]);
    }
}
