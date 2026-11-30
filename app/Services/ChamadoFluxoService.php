<?php

namespace App\Services;

use App\Models\Chamado;
use App\Models\ChamadoEquipe;
use App\Models\ChamadoSituacao;
use App\Models\Cancelamento;
use App\Models\Equipe;
use App\Models\Veiculo;
use App\MyLibs\EtapaAtendimentoEnum;
use App\MyLibs\RTG;
use App\MyLibs\SituacaoChamadoEnum;
use App\Services\TipoChamadoService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ChamadoFluxoService
{
    /** Horas que um chamado pode ficar ABERTO antes de ir para "Expirados" e poder ser cancelado por prazo. */
    public const PRAZO_CHAMADO_ABERTO_HORAS = 72;

    private const MOTIVO_PRAZO_EXCEDIDO = 'PRAZO DE 72 HORAS EXCEDIDO';

    public function recepcionar(Chamado $chamado)
    {
        $this->validarSituacao($chamado, [SituacaoChamadoEnum::ABERTO]);
        $this->registrarSituacao($chamado, SituacaoChamadoEnum::EM_ANALISE);
    }

    public function encaminhar(Chamado $chamado, $equipeId)
    {
        $this->validarSituacao($chamado, [SituacaoChamadoEnum::EM_ANALISE]);
        $queryEquipe = Equipe::where('EQUIPE_ID', $equipeId)
            ->where('EQUIPE_ATIVO', 1)
            ->whereHas('equipeProfissional', function ($query) {
                $query->where('EQUIPE_PROFISSIONAL_ATIVO', 1);
            });
        PlantaoEquipeService::filtrarEncaminhamento($queryEquipe);
        $equipe = $queryEquipe->lockForUpdate()->first();
        abort_unless($equipe, 422, 'Selecione uma equipe ativa de hoje, SN do dia anterior ou SD do dia seguinte. Atualize a lista.');

        $veiculo = Veiculo::lockForUpdate()->findOrFail($equipe->VEICULO_ID);
        abort_unless((int) $veiculo->VEICULO_ATIVO === 1, 422, 'Veículo inativo.');
        abort_unless(
            (int) $veiculo->TG_SITUACAO_VEICULO_ID === 1,
            422,
            'Veículo indisponível.'
        );

        ChamadoEquipe::create([
            'CHAMADO_ID' => $chamado->CHAMADO_ID,
            'EQUIPE_ID' => $equipe->EQUIPE_ID,
            'CHAMADO_EQUIPE_ATIVO' => 1,
        ]);

        $this->registrarSituacao($chamado, SituacaoChamadoEnum::EM_FILA);
    }

    public function alterarVinculo($chamadoId, $vinculoId, $equipeId, $motivo)
    {
        return DB::transaction(function () use ($chamadoId, $vinculoId, $equipeId, $motivo) {
            $motivo = trim((string) $motivo);
            abort_if($motivo === '' || mb_strlen($motivo) > 2000, 422, 'Informe o motivo da transferência (até 2000 caracteres).');
            $chamado = Chamado::lockForUpdate()->findOrFail($chamadoId);
            $this->validarSituacao($chamado, [SituacaoChamadoEnum::EM_FILA, SituacaoChamadoEnum::EM_ATENDIMENTO]);
            $viagemId = $chamado->viagemAtual()->value('CHAMADO_VIAGEM_ID');
            $vinculos = $chamado->vinculosEquipe()->where('CHAMADO_EQUIPE_ATIVO', 1)->lockForUpdate()->get();
            $origem = $vinculos->first();
            $atual = $chamado->vinculoDaViagemAtual();
            abort_unless($vinculos->count() === 1 && $origem && $atual
                && (int) $origem->CHAMADO_EQUIPE_ID === (int) $vinculoId
                && (int) $atual->CHAMADO_EQUIPE_ID === (int) $vinculoId
                && (int) $origem->CHAMADO_VIAGEM_ID === (int) $viagemId,
                422, 'O vínculo do chamado foi alterado ou não está ativo. Atualize o chamado.');
            abort_if($chamado->etapasDoVinculoAtual()->where('ATENDIMENTO_ETAPA_ID',
                EtapaAtendimentoEnum::liberacao(TipoChamadoService::retornoImediato($chamado->TG_CHAMADO_ID)))
                ->exists(), 422, 'A ambulância já foi liberada. Encerre o atendimento.');

            // Ordem estável também nas transferências simultâneas entre os mesmos recursos.
            $equipes = Equipe::whereIn('EQUIPE_ID', [$origem->EQUIPE_ID, $equipeId])
                ->orderBy('EQUIPE_ID')->lockForUpdate()->get()->keyBy('EQUIPE_ID');
            $equipeOrigem = $equipes->get($origem->EQUIPE_ID);
            $equipeDestino = $equipes->get($equipeId);
            abort_unless($equipeOrigem && $equipeDestino, 422, 'Equipe inválida. Atualize a lista.');
            abort_if((int) $equipeOrigem->VEICULO_ID === (int) $equipeDestino->VEICULO_ID,
                422, 'Selecione outro veículo e equipe.');

            $elegivel = Equipe::where('EQUIPE_ID', $equipeId)->where('EQUIPE_ATIVO', 1)
                ->whereHas('equipeProfissional', function ($query) {
                    $query->where('EQUIPE_PROFISSIONAL_ATIVO', 1);
                });
            abort_unless(PlantaoEquipeService::filtrarEncaminhamento($elegivel)->exists(),
                422, 'A equipe de destino não está disponível para encaminhamento. Atualize a lista.');
            $veiculos = Veiculo::whereIn('VEICULO_ID', [$equipeOrigem->VEICULO_ID, $equipeDestino->VEICULO_ID])
                ->orderBy('VEICULO_ID')->lockForUpdate()->get()->keyBy('VEICULO_ID');
            $veiculoOrigem = $veiculos->get($equipeOrigem->VEICULO_ID);
            $veiculoDestino = $veiculos->get($equipeDestino->VEICULO_ID);
            abort_unless($veiculoOrigem && $veiculoDestino
                && (int) $veiculoDestino->VEICULO_ATIVO === 1
                && (int) $veiculoDestino->TG_SITUACAO_VEICULO_ID === 1
                && $veiculoDestino->vinculoAtivo()->lockForUpdate()->first(),
                422, 'O veículo de destino não está disponível ou não possui unidade vinculada.');

            $origem->CHAMADO_EQUIPE_ATIVO = 0;
            $origem->save();
            ChamadoEquipe::create([
                'CHAMADO_ID' => $chamado->CHAMADO_ID,
                'CHAMADO_VIAGEM_ID' => $viagemId,
                'EQUIPE_ID' => $equipeDestino->EQUIPE_ID,
                'CHAMADO_EQUIPE_ATIVO' => 1,
            ]);
            $this->registrarSituacao($chamado, SituacaoChamadoEnum::EM_FILA,
                'Vínculo alterado: veículo ' . $veiculoOrigem->VEICULO_IDENTIFICACAO
                . ' (ID ' . $veiculoOrigem->VEICULO_ID . '), equipe Nº ' . $equipeOrigem->EQUIPE_ID
                . ' para veículo ' . $veiculoDestino->VEICULO_IDENTIFICACAO
                . ' (ID ' . $veiculoDestino->VEICULO_ID . '), equipe Nº ' . $equipeDestino->EQUIPE_ID
                . '. Motivo: ' . $motivo);

            return $chamado;
        }, 3);
    }

    public function cancelarAnalise(Chamado $chamado, $motivoId, $motivacao)
    {
        $this->validarSituacao($chamado, [SituacaoChamadoEnum::EM_ANALISE]);
        $this->registrarCancelamento($chamado, $motivoId, $motivacao);
    }

    public function cancelarAtendimento(Chamado $chamado, $motivoId, $motivacao)
    {
        $situacao = $this->situacaoAtualBloqueada($chamado);
        abort_unless($situacao && in_array((int) $situacao->TG_SITUACAO_ID, [
            SituacaoChamadoEnum::EM_FILA,
            SituacaoChamadoEnum::EM_ATENDIMENTO,
        ], true), 422, 'A situação do chamado foi alterada.');
        $vinculos = $this->bloquearRecursosAtivos($chamado, false);
        if ($vinculos->isEmpty()) {
            abort_unless(
                $chamado->etapasDoVinculoAtual()
                    ->where('ATENDIMENTO_ETAPA_ID', EtapaAtendimentoEnum::liberacao(
                        TipoChamadoService::retornoImediato($chamado->TG_CHAMADO_ID)
                    ))
                    ->exists(),
                422,
                'O chamado não possui equipe e veículo vinculados.'
            );
        }
        $this->registrarCancelamento($chamado, $motivoId, $motivacao);
        $this->liberarRecursos($vinculos);
    }

    public function concluirAtendimento(Chamado $chamado)
    {
        $this->validarSituacao($chamado, [SituacaoChamadoEnum::EM_ATENDIMENTO]);

        abort_unless(
            $chamado->etapasDoVinculoAtual()
                ->where('ATENDIMENTO_ETAPA_ID', EtapaAtendimentoEnum::liberacao(
                    TipoChamadoService::retornoImediato($chamado->TG_CHAMADO_ID)
                ))
                ->lockForUpdate()->exists(),
            422,
            'O atendimento somente pode ser concluído após a liberação da ambulância.'
        );

        $this->registrarSituacao(
            $chamado,
            SituacaoChamadoEnum::CONCLUIDO,
            'Deslocamento finalizado sem intercorrência.'
        );
    }

    public function cancelarPorPrazoExcedido(Chamado $chamado)
    {
        $this->validarSituacao($chamado, [SituacaoChamadoEnum::ABERTO]);

        $abertura = Carbon::parse($chamado->getRawOriginal('CHAMADO_DATA'));
        $horas = self::PRAZO_CHAMADO_ABERTO_HORAS;
        $limite = Carbon::now()->subHours($horas);

        abort_if($abertura->gt($limite), 422, "O chamado ainda não completou {$horas} horas em aberto.");

        $motivoId = DB::table('TABELA_GENERICA')
            ->where('TABELA_ID', RTG::MOTIVO_CANCELAMENTO)
            ->where('DESCRICAO', self::MOTIVO_PRAZO_EXCEDIDO)
            ->where('ATIVO', 1)
            ->value('COLUNA_ID');

        abort_unless($motivoId, 422, 'Motivo de cancelamento por prazo excedido não cadastrado.');

        $this->registrarCancelamento(
            $chamado,
            $motivoId,
            "Chamado cancelado manualmente por permanecer aberto por mais de {$horas} horas."
        );
    }

    public function validarSituacao(Chamado $chamado, array $situacoesPermitidas)
    {
        $situacaoAtual = ChamadoSituacao::where('CHAMADO_ID', $chamado->CHAMADO_ID)
            ->orderByDesc('CHAMADO_SITUACAO_DATA')
            ->orderByDesc('CHAMADO_SITUACAO_ID')
            ->lockForUpdate()
            ->first();

        abort_unless(
            $situacaoAtual && in_array((int) $situacaoAtual->TG_SITUACAO_ID, $situacoesPermitidas, true),
            422,
            'A situação do chamado foi alterada.'
        );
    }

    private function registrarCancelamento(Chamado $chamado, $motivoId, $motivacao)
    {
        $motivacao = trim((string) $motivacao);
        abort_if($motivacao === '', 422, 'A motivação do cancelamento é obrigatória.');

        $motivo = DB::table('TABELA_GENERICA')
            ->where('TABELA_ID', RTG::MOTIVO_CANCELAMENTO)
            ->where('COLUNA_ID', $motivoId)
            ->value('DESCRICAO');

        abort_unless($motivo, 422, 'Motivo de cancelamento inválido.');

        Cancelamento::create([
            'CHAMADO_ID' => $chamado->CHAMADO_ID,
            'TG_CHAMADO_ID' => $motivoId,
        ]);

        $this->registrarSituacao(
            $chamado,
            SituacaoChamadoEnum::CANCELADO,
            'Motivo: ' . $motivo . ' - Motivação: ' . $motivacao
        );
    }

    private function registrarSituacao(Chamado $chamado, $situacao, $observacao = null)
    {
        ChamadoSituacao::create([
            'CHAMADO_ID' => $chamado->CHAMADO_ID,
            'TG_SITUACAO_ID' => $situacao,
            'CHAMADO_SITUACAO_DATA' => Carbon::now(),
            'CHAMADO_SITUACAO_OBSERVACAO' => $observacao,
            'USUARIO_ID' => Auth::id(),
        ]);
    }

    private function bloquearRecursosAtivos(Chamado $chamado, $obrigatorio = true)
    {
        $vinculos = ChamadoEquipe::where('CHAMADO_ID', $chamado->CHAMADO_ID)
            ->where('CHAMADO_EQUIPE_ATIVO', 1)
            ->lockForUpdate()
            ->get();

        if ($obrigatorio) {
            abort_if($vinculos->isEmpty(), 422, 'O chamado não possui equipe e veículo vinculados.');
        }
        foreach ($vinculos as $vinculo) {
            $equipe = Equipe::lockForUpdate()->findOrFail($vinculo->EQUIPE_ID);
            Veiculo::lockForUpdate()->findOrFail($equipe->VEICULO_ID);
        }

        return $vinculos;
    }

    private function liberarRecursos($vinculos)
    {
        foreach ($vinculos as $vinculo) {
            $vinculo->CHAMADO_EQUIPE_ATIVO = 0;
            $vinculo->save();
        }
    }

    private function situacaoAtualBloqueada(Chamado $chamado)
    {
        return ChamadoSituacao::where('CHAMADO_ID', $chamado->CHAMADO_ID)
            ->orderByDesc('CHAMADO_SITUACAO_DATA')
            ->orderByDesc('CHAMADO_SITUACAO_ID')
            ->lockForUpdate()
            ->first();
    }
}
