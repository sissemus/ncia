<?php

namespace App\Services;

use App\Models\Chamado;
use App\Models\ChamadoAtendimentoEtapa;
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
    /**
     * Horas que um chamado fica na aba "Abertos". Passado esse prazo ele vai para
     * "Chamados com prazo excedido" (sem limite de permanência), onde pode receber
     * registro posterior ou ser cancelado por prazo.
     */
    public const PRAZO_CHAMADO_ABERTO_HORAS = 24;

    private const MOTIVO_PRAZO_EXCEDIDO = 'PRAZO DE 24 HORAS EXCEDIDO';

    /** Descrições aceitas para o motivo (a de 72h pode existir em bancos ainda não atualizados). */
    private const MOTIVOS_PRAZO_EXCEDIDO = [self::MOTIVO_PRAZO_EXCEDIDO, 'PRAZO DE 72 HORAS EXCEDIDO'];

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

    /**
     * Solicitação de cancelamento pela equipe assistencial: registra motivo e
     * justificativa, libera a ambulância e deixa o chamado pendente de
     * confirmação pela regulação (Regulador CIA / Administrador).
     */
    public function solicitarCancelamento(Chamado $chamado, $motivoId, $justificativa)
    {
        $situacao = $this->situacaoAtualBloqueada($chamado);
        abort_unless($situacao && in_array((int) $situacao->TG_SITUACAO_ID, [
            SituacaoChamadoEnum::EM_FILA,
            SituacaoChamadoEnum::EM_ATENDIMENTO,
        ], true), 422, 'O chamado não está disponível para solicitação de cancelamento.');

        abort_if($chamado->etapasDoVinculoAtual()
            ->where('ATENDIMENTO_ETAPA_ID', EtapaAtendimentoEnum::liberacao(
                TipoChamadoService::retornoImediato($chamado->TG_CHAMADO_ID)
            ))
            ->exists(), 422, 'O cancelamento não pode ser solicitado após a liberação da ambulância.');

        $justificativa = trim((string) $justificativa);
        abort_if($justificativa === '', 422, 'A justificativa do cancelamento é obrigatória.');

        $motivo = DB::table('TABELA_GENERICA')
            ->where('TABELA_ID', RTG::MOTIVO_CANCELAMENTO)
            ->where('COLUNA_ID', $motivoId)
            ->where('COLUNA_ID', '>', 0)
            ->where('ATIVO', 1)
            ->whereNotIn('DESCRICAO', self::MOTIVOS_PRAZO_EXCEDIDO)
            ->value('DESCRICAO');
        abort_unless($motivo, 422, 'Motivo de cancelamento inválido.');

        $vinculos = $this->bloquearRecursosAtivos($chamado);

        Cancelamento::create([
            'CHAMADO_ID' => $chamado->CHAMADO_ID,
            'TG_CHAMADO_ID' => $motivoId,
        ]);

        $this->registrarSituacao(
            $chamado,
            SituacaoChamadoEnum::CANCELAMENTO_SOLICITADO,
            'Motivo: ' . $motivo . ' - Justificativa: ' . $justificativa
        );
        $this->liberarRecursos($vinculos);
    }

    /** Confirmação, pela regulação, do cancelamento solicitado pela equipe assistencial. */
    public function confirmarCancelamento(Chamado $chamado, $complemento)
    {
        $this->validarSituacao($chamado, [SituacaoChamadoEnum::CANCELAMENTO_SOLICITADO]);

        $complemento = trim((string) $complemento);
        abort_if($complemento === '', 422, 'Informe as informações complementares do cancelamento.');

        $motivoId = Cancelamento::where('CHAMADO_ID', $chamado->CHAMADO_ID)
            ->orderByDesc('CANCELAMENTO_ID')
            ->value('TG_CHAMADO_ID');
        $motivo = $motivoId ? DB::table('TABELA_GENERICA')
            ->where('TABELA_ID', RTG::MOTIVO_CANCELAMENTO)
            ->where('COLUNA_ID', $motivoId)
            ->value('DESCRICAO') : null;

        $this->registrarSituacao(
            $chamado,
            SituacaoChamadoEnum::CANCELADO,
            ($motivo ? 'Motivo: ' . $motivo . ' - ' : '')
                . 'Cancelamento confirmado pela regulação. Complemento: ' . $complemento
        );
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
            ->whereIn('DESCRICAO', self::MOTIVOS_PRAZO_EXCEDIDO)
            ->where('ATIVO', 1)
            ->orderByRaw("CASE WHEN DESCRICAO = ? THEN 0 ELSE 1 END", [self::MOTIVO_PRAZO_EXCEDIDO])
            ->value('COLUNA_ID');

        abort_unless($motivoId, 422, 'Motivo de cancelamento por prazo excedido não cadastrado.');

        $this->registrarCancelamento(
            $chamado,
            $motivoId,
            "Chamado cancelado manualmente por permanecer aberto por mais de {$horas} horas."
        );
    }

    /** Etapas que um atendimento completo percorre, de "Recebido" até a liberação. */
    public static function sequenciaEtapas($retornoImediato)
    {
        $etapas = [];
        $etapa = EtapaAtendimentoEnum::proxima(null, $retornoImediato);
        while ($etapa !== null) {
            $etapas[] = $etapa;
            if ($etapa === EtapaAtendimentoEnum::liberacao($retornoImediato)) {
                break;
            }
            $etapa = EtapaAtendimentoEnum::proxima($etapa, $retornoImediato);
        }

        return $etapas;
    }

    /**
     * Registro posterior: lança um atendimento já realizado (equipe e horários
     * informados) para um chamado que ficou ABERTO além do prazo.
     *
     * @param array $etapas [ATENDIMENTO_ETAPA_ID => 'Y-m-d H:i']
     */
    public function registrarAtendimentoPosterior(Chamado $chamado, $equipeId, array $etapas, $justificativa)
    {
        $this->validarSituacao($chamado, [SituacaoChamadoEnum::ABERTO]);

        $abertura = Carbon::parse($chamado->getRawOriginal('CHAMADO_DATA'));
        $horas = self::PRAZO_CHAMADO_ABERTO_HORAS;
        abort_if($abertura->gt(Carbon::now()->subHours($horas)), 422,
            "O chamado ainda não completou {$horas} horas em aberto.");

        $justificativa = trim((string) $justificativa);
        abort_if(mb_strlen($justificativa) < 10 || mb_strlen($justificativa) > 1500, 422,
            'Informe a justificativa do registro posterior (de 10 a 1500 caracteres).');

        $retornoImediato = TipoChamadoService::retornoImediato($chamado->TG_CHAMADO_ID);
        $sequencia = self::sequenciaEtapas($retornoImediato);
        $datas = [];
        $anterior = $abertura;
        $agora = Carbon::now();
        foreach ($sequencia as $etapaId) {
            $valor = $etapas[$etapaId] ?? null;
            $descricao = EtapaAtendimentoEnum::descricao($etapaId);
            abort_unless($valor, 422, "Informe a data/hora da etapa \"{$descricao}\".");
            try {
                $data = Carbon::parse($valor)->startOfMinute();
            } catch (\Exception $e) {
                abort(422, "Data/hora inválida na etapa \"{$descricao}\".");
            }
            abort_if($data->gt($agora), 422, "A etapa \"{$descricao}\" não pode estar no futuro.");
            abort_if($data->lt($abertura->copy()->startOfMinute()), 422,
                "A etapa \"{$descricao}\" não pode ser anterior à abertura do chamado.");
            abort_if($data->lt($anterior->copy()->startOfMinute()), 422,
                "A etapa \"{$descricao}\" não pode ser anterior à etapa anterior.");
            $datas[$etapaId] = $data;
            $anterior = $data;
        }
        $inicio = $datas[$sequencia[0]];
        $fim = $datas[end($sequencia)];

        $equipe = Equipe::with('veiculo')->lockForUpdate()->find($equipeId);
        abort_unless($equipe, 422, 'Equipe inválida. Atualize a lista.');
        abort_unless($equipe->EQUIPE_DATA && $equipe->EQUIPE_DATA_FIM
            && $inicio->between($equipe->EQUIPE_DATA, $equipe->EQUIPE_DATA_FIM), 422,
            'A equipe selecionada não estava de plantão na data/hora de recebimento informada.');

        $conflito = $this->atendimentoSobreposto($equipe->VEICULO_ID, $inicio, $fim);
        abort_if($conflito, 422, "O veículo já possui atendimento no período informado (chamado Nº {$conflito}).");

        $usuario = optional(Auth::user())->USUARIO_NOME ?? ('ID ' . Auth::id());
        $observacao = 'REGISTRO POSTERIOR por ' . $usuario . ' em ' . $agora->format('d/m/Y H:i')
            . ' - Veículo ' . optional($equipe->veiculo)->VEICULO_IDENTIFICACAO . ', equipe Nº ' . $equipe->EQUIPE_ID
            . '. Justificativa: ' . $justificativa;

        $viagemId = $chamado->viagemAtual()->value('CHAMADO_VIAGEM_ID');
        $vinculo = ChamadoEquipe::create([
            'CHAMADO_ID' => $chamado->CHAMADO_ID,
            'CHAMADO_VIAGEM_ID' => $viagemId,
            'EQUIPE_ID' => $equipe->EQUIPE_ID,
            'CHAMADO_EQUIPE_ATIVO' => 0,
        ]);

        // Mesma data para análise/fila/atendimento: a ordem é garantida pelo ID.
        $this->registrarSituacao($chamado, SituacaoChamadoEnum::EM_ANALISE, $observacao, $inicio);
        $this->registrarSituacao($chamado, SituacaoChamadoEnum::EM_FILA, null, $inicio);
        $this->registrarSituacao($chamado, SituacaoChamadoEnum::EM_ATENDIMENTO, null, $inicio);

        foreach ($datas as $etapaId => $data) {
            ChamadoAtendimentoEtapa::create([
                'CHAMADO_ID' => $chamado->CHAMADO_ID,
                'CHAMADO_VIAGEM_ID' => $viagemId,
                'CHAMADO_EQUIPE_ID' => $vinculo->CHAMADO_EQUIPE_ID,
                'ATENDIMENTO_ETAPA_ID' => $etapaId,
                'ATENDIMENTO_ETAPA_DATA' => $data,
                'USUARIO_ID' => Auth::id(),
            ]);
        }

        $this->registrarSituacao($chamado, SituacaoChamadoEnum::CONCLUIDO,
            'Deslocamento finalizado sem intercorrência (registro posterior).', $fim);
    }

    /** Retorna o Nº do chamado cujo atendimento do veículo cruza o período, ou null. */
    private function atendimentoSobreposto($veiculoId, Carbon $inicio, Carbon $fim)
    {
        $liberacoes = [EtapaAtendimentoEnum::AMBULANCIA_LIBERADA, EtapaAtendimentoEnum::AMBULANCIA_LIBERADA_RETORNO];
        $agora = Carbon::now()->format('Y-m-d H:i:s');

        return DB::table('CHAMADO_ATENDIMENTO_ETAPA as cae')
            ->join('CHAMADO_EQUIPE as ce', 'ce.CHAMADO_EQUIPE_ID', '=', 'cae.CHAMADO_EQUIPE_ID')
            ->join('EQUIPE as eq', 'eq.EQUIPE_ID', '=', 'ce.EQUIPE_ID')
            ->where('eq.VEICULO_ID', $veiculoId)
            ->groupBy('ce.CHAMADO_EQUIPE_ID', 'ce.CHAMADO_ID')
            ->havingRaw('MIN(cae.ATENDIMENTO_ETAPA_DATA) < ?', [$fim->format('Y-m-d H:i:s')])
            ->havingRaw('COALESCE(MAX(CASE WHEN cae.ATENDIMENTO_ETAPA_ID IN (' . implode(',', $liberacoes)
                . ') THEN cae.ATENDIMENTO_ETAPA_DATA END), ?) > ?', [$agora, $inicio->format('Y-m-d H:i:s')])
            ->value('ce.CHAMADO_ID');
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

    private function registrarSituacao(Chamado $chamado, $situacao, $observacao = null, $data = null)
    {
        ChamadoSituacao::create([
            'CHAMADO_ID' => $chamado->CHAMADO_ID,
            'TG_SITUACAO_ID' => $situacao,
            'CHAMADO_SITUACAO_DATA' => $data ?? Carbon::now(),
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
