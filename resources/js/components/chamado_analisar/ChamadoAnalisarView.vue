<template>
    <div>
        <v-card class="elevation-2 rounded-lg">
            <v-toolbar flat dense>
                <v-icon color="primary" class="mr-2">mdi-clipboard-check-outline</v-icon>
                <v-toolbar-title>Analisar Chamado</v-toolbar-title>
                <v-spacer></v-spacer>
                <v-btn icon @click="buscar"><v-icon>mdi-refresh</v-icon></v-btn>
            </v-toolbar>

            <tratar-erro-ajax :id="msgId"></tratar-erro-ajax>

            <v-card-text v-if="chamado" class="analysis-content">
                <v-alert prominent outlined :type="tipoSituacao" class="mb-4">
                    <div class="status-content">
                        <span>Chamado Nº {{ chamado.CHAMADO_ID }}</span>
                        <v-chip small outlined color="primary" class="font-weight-medium">
                            {{ tipoChamadoDescricao }}
                        </v-chip>
                        <v-chip small dark :color="corSituacao">{{ situacaoAtual }}</v-chip>
                    </div>
                    <div class="body-2 mt-2">
                        <v-icon small class="mr-1">mdi-account</v-icon>
                        <strong>Aberto por:</strong> {{ valor(usuarioAbertura, 'USUARIO_NOME') }}
                        <span class="mx-2">·</span>
                        <strong>Unidade:</strong> {{ valor(unidadeSolicitante, 'UNIDADE_NOME') }}
                        <span class="mx-2">·</span>
                        <strong>Contato:</strong> {{ valor(usuarioAbertura, 'USUARIO_CONTATO') }}
                    </div>
                </v-alert>

                <v-alert v-if="chamadoEmFila || chamadoEmAtendimento" :type="encaminhadoAgora ? 'success' : 'info'" outlined class="mb-4">
                    <strong>{{ encaminhadoAgora ? 'Encaminhamento realizado.' : (chamadoEmFila ? 'Chamado em fila.' : 'Chamado em atendimento.') }}</strong>
                    O chamado está vinculado ao veículo e à equipe informados abaixo.
                </v-alert>
                <v-alert v-if="aguardandoEncerramento" type="success" outlined class="mb-4">
                    <strong>Ambulância liberada — aguardando encerramento.</strong>
                </v-alert>
                <v-alert v-if="cancelamentoSolicitado" type="warning" outlined class="mb-4">
                    <strong>Cancelamento solicitado pela equipe assistencial — aguardando confirmação.</strong>
                    A ambulância já foi liberada.
                    <div v-if="observacaoSituacaoAtual" class="mt-1">{{ observacaoSituacaoAtual }}</div>
                </v-alert>


                <v-card v-if="chamadoEmAnalise" outlined class="mb-4">
                    <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">Tipo de chamado definido pela Regula??o CIA</v-card-title>
                    <v-card-text class="pt-3">
                        <v-row dense align="center">
                            <v-col cols="12" md="5"><v-select label="Tipo de chamado" :items="tiposChamado"
                                item-value="COLUNA_ID" item-text="DESCRICAO" v-model="tipoRegulacao"
                                outlined dense hide-details /></v-col>
                            <v-col cols="12" md="3"><v-btn color="primary" :loading="processando"
                                :disabled="Number(tipoRegulacao) === Number(chamado.TG_CHAMADO_ID)"
                                @click="alterarTipo">Salvar tipo</v-btn></v-col>
                        </v-row>
                    </v-card-text>
                </v-card>

                <v-card outlined class="mb-4">
                    <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">Paciente</v-card-title>
                    <v-card-text class="pt-3">
                        <v-row dense>
                            <v-col cols="12" md="5"><v-text-field label="Paciente" readonly filled dense hide-details :value="valor(paciente, 'PACIENTE_NOME')" /></v-col>
                            <v-col cols="12" md="3"><v-text-field label="CPF" readonly filled dense hide-details :value="valor(paciente, 'PACIENTE_CPF')" /></v-col>
                            <v-col cols="6" md="2"><v-text-field label="Idade" readonly filled dense hide-details :value="idadePaciente" /></v-col>
                            <v-col cols="6" md="2"><v-text-field label="Sexo" readonly filled dense hide-details :value="descricao(sexos, paciente && paciente.TG_SEXO_ID)" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Vulnerabilidade social" readonly filled dense hide-details :value="simNao(paciente && paciente.PACIENTE_VULNERABILIDADE_SOCIAL)" /></v-col>
                        </v-row>
                    </v-card-text>
                </v-card>

                <v-card outlined class="mb-4">
                    <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">Dados do chamado</v-card-title>
                    <v-card-text class="pt-3">
                        <v-row dense>
                            <v-col cols="12" md="3"><v-text-field label="Tipo de chamado" readonly filled dense hide-details :value="descricao(tiposChamado, chamado.TG_CHAMADO_ID)" /></v-col>
                            <v-col cols="12" md="3"><v-text-field label="Prioridade" readonly filled dense hide-details :color="corPrioridade" :value="descricao(prioridades, chamado.TG_PRIORIDADE_ID)" /></v-col>
                            <v-col cols="12" md="3"><v-text-field label="Data/Hora de abertura" readonly filled dense hide-details :value="formatarDataHora(chamado.CHAMADO_DATA)" /></v-col>
                            <v-col cols="12" md="3"><v-text-field label="Horário agendado de atendimento" readonly filled dense hide-details :value="chamado.CHAMADO_HORARIO_ATENDIMENTO || '-'" /></v-col>

                            <v-col cols="12" md="6"><v-text-field label="Unidade de origem" readonly filled dense hide-details color="green" :value="valor(unidadeSolicitante, 'UNIDADE_NOME')" /></v-col>
                            <v-col cols="12" md="6"><v-text-field label="Unidade de destino" readonly filled dense hide-details color="deep-orange" :value="valor(unidadeDestino, 'UNIDADE_NOME')" /></v-col>

                            <v-col cols="12" md="4"><v-text-field label="Profissional solicitante" readonly filled dense hide-details :value="chamado.profissionalSolicitanteNome || chamado.CHAMADO_PROFISSIONAL_SOLICITANTE || '-'" /></v-col>
                            <v-col cols="6" md="4"><v-text-field label="Conselho" readonly filled dense hide-details :value="chamado.CHAMADO_CONSELHO_PROFISSIONAL || '-'" /></v-col>
                            <v-col cols="6" md="4"><v-text-field label="Nº do conselho" readonly filled dense hide-details :value="chamado.CHAMADO_NUMERO_CONSELHO || '-'" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Setor de origem" readonly filled dense hide-details :value="chamado.CHAMADO_SETOR_SOLICITANTE || '-'" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Leito de origem" readonly filled dense hide-details :value="chamado.CHAMADO_LEITO_SOLICITANTE || '-'" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Setor de destino" readonly filled dense hide-details :value="chamado.CHAMADO_SETOR_DESTINO || '-'" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Leito de destino" readonly filled dense hide-details :value="chamado.CHAMADO_LEITO_DESTINO || '-'" /></v-col>

                            <v-col cols="12" md="6"><v-textarea label="Procedimentos" readonly filled dense hide-details rows="2" :value="procedimentosNome" /></v-col>
                            <v-col cols="12" md="6"><v-textarea label="Diagnósticos" readonly filled dense hide-details rows="2" :value="diagnosticosNome" /></v-col>
                            <v-col cols="12" md="9"><v-textarea class="campo-detalhe-alinhado" label="Dispositivos" readonly filled dense hide-details rows="2" :value="chamado.CHAMADO_DISPOSITIVOS || '-'" /></v-col>
                            <v-col cols="6" md="1"><v-textarea class="campo-detalhe-alinhado" label="Peso" readonly filled dense hide-details rows="2" :value="peso" /></v-col>
                            <v-col cols="6" md="2"><v-textarea class="campo-detalhe-alinhado" label="Ambulância extra" readonly filled dense hide-details rows="2" :value="simNao(chamado.CHAMADO_AMBULANCIA_EXTRA)" /></v-col>
                        </v-row>
                    </v-card-text>
                </v-card>

                <v-card outlined class="mb-4">
                    <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">Suporte e sinais vitais</v-card-title>
                    <v-card-text class="pt-3">
                        <v-row dense>
                            <v-col cols="12" md="4"><v-text-field label="Precaução" readonly filled dense hide-details :value="descricao(tiposPrecaucao, chamado.TG_TIPO_PRECAUCAO_ID)" /></v-col>
                            <v-col cols="12" md="4"><v-text-field label="Suporte de O2" readonly filled dense hide-details :value="descricao(suportesO2, chamado.TG_SUPORTE_O2_ID)" /></v-col>
                            <v-col cols="12" md="4"><v-text-field label="Suporte hemodinâmico" readonly filled dense hide-details :value="descricao(suportesHemodinamicos, chamado.TG_SUPORTE_HEMODINAMICO_ID)" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Temperatura" readonly filled dense hide-details :value="chamado.CHAMADO_TEMPERATURA || '-'" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Frequência cardíaca" readonly filled dense hide-details :value="chamado.CHAMADO_FREQUENCIA_CARDIACA || '-'" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Pressão arterial" readonly filled dense hide-details :value="chamado.CHAMADO_PRESSAO_ARTERIAL || '-'" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Saturação de O2" readonly filled dense hide-details :value="chamado.CHAMADO_SATURACAO_O2 || '-'" /></v-col>
                            <v-col cols="6" md="3"><v-text-field label="Escala Glasgow" readonly filled dense hide-details :value="chamado.CHAMADO_ESCALA_GLASGOW || '-'" /></v-col>
                        </v-row>
                    </v-card-text>
                </v-card>

                <atualizacao-clinica />

                <v-card v-if="equipeVinculada" outlined class="mb-4">
                    <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">Veículo e equipe vinculados</v-card-title>
                    <v-card-text class="pt-3">
                        <v-row dense>
                            <v-col cols="12" md="4"><v-text-field label="Veículo" readonly filled dense hide-details :value="veiculoVinculado ? veiculoVinculado.VEICULO_IDENTIFICACAO : '-'" /></v-col>
                            <v-col cols="12" md="3"><v-text-field label="Equipe" readonly filled dense hide-details :value="descricaoEquipe(equipeVinculada)" /></v-col>
                            <v-col cols="12" md="5"><v-text-field label="Profissionais" readonly filled dense hide-details :value="profissionaisVinculados" /></v-col>
                        </v-row>
                    </v-card-text>
                </v-card>

                <v-textarea label="Observações" readonly filled rows="3" :value="chamado.CHAMADO_OBSERVACAO || '-'" />

                <v-divider class="my-3"></v-divider>
                <v-btn v-if="chamadoEmAnalise" color="primary" tile :disabled="!veiculos.length" @click="abrirEncaminhar">Encaminhar para atendimento</v-btn>
                <v-btn v-if="chamadoEmAnalise" color="error" dark tile class="ml-2" @click="abrirCancelar">Cancelar análise</v-btn>
                <v-btn v-if="podeCancelarAtendimento && aguardandoEncerramento" color="success" dark tile class="mr-2"
                    :disabled="processando" @click="abrirConcluir">Concluir Atendimento</v-btn>
                <v-btn v-if="podeCancelarAtendimento && cancelamentoSolicitado" color="error" dark tile class="mr-2"
                    :disabled="processando" @click="abrirConfirmarCancelamento">Confirmar cancelamento</v-btn>
                <v-btn v-if="podeCancelarAtendimento && (chamadoEmFila || chamadoEmAtendimento)" color="error" dark tile
                    :disabled="processando" @click="abrirCancelarAtendimento">Cancelar Atendimento</v-btn>
                <v-btn v-if="podeAlterarVinculo" color="primary" tile class="ml-2"
                    :disabled="processando" @click="abrirAlterarVinculo">Alterar veículo e equipe</v-btn>
                <v-alert v-if="chamadoEmAnalise && !veiculos.length" class="mt-3" type="warning" outlined>Não há veículo/equipe disponível para encaminhamento.</v-alert>
            </v-card-text>

            <v-card-text v-else>
                <v-alert type="info" outlined>Informe um chamado na URL ou selecione um chamado na Home.</v-alert>
            </v-card-text>
        </v-card>

        <v-dialog v-model="dialog" persistent width="800" scrollable :fullscreen="fullScreen">
            <v-card v-if="dialog">
                <v-toolbar color="primary" elevation="1" class="flex-grow-0" dark>
                    <v-toolbar-title>{{ tituloDialog }}</v-toolbar-title>
                    <v-spacer></v-spacer>
                    <v-btn icon @click="fullScreen = true" v-show="!fullScreen"><v-icon>mdi-window-maximize</v-icon></v-btn>
                    <v-btn icon @click="fullScreen = false" v-show="fullScreen"><v-icon>mdi-window-restore</v-icon></v-btn>
                    <v-btn icon :disabled="processando" @click="fecharDialog"><v-icon>mdi-close</v-icon></v-btn>
                </v-toolbar>
                <tratar-erro-ajax :id="msgId"></tratar-erro-ajax>
                <v-card-text class="mt-5">
                    <fieldset v-if="acao === 'encaminhar' || acao === 'alterar-vinculo'" class="custom-fieldset">
                        <legend class="custom-legend">VEÍCULO E EQUIPE</legend>
                        <p v-if="acao === 'alterar-vinculo'">Vínculo atual: {{ veiculoVinculado && veiculoVinculado.VEICULO_IDENTIFICACAO }} — {{ descricaoEquipe(equipeVinculada) }}</p>
                        <v-select label="Veículo / equipe*" :items="opcoesVeiculos" :item-text="descricaoVeiculoEquipe" item-value="equipe.EQUIPE_ID" return-object v-model="equipeSelecionada" :loading="carregandoVeiculos" :disabled="processando || carregandoVeiculos" outlined dense />
                        <p class="caption mb-0">Os horários orientam a ordem da lista. Selecione a equipe que efetivamente assumiu o plantão.</p>
                        <template v-if="acao === 'alterar-vinculo'">
                            <v-alert v-if="!carregandoVeiculos && !opcoesVeiculos.length" type="warning" outlined class="mt-3">Não há outro veículo/equipe disponível para transferência.</v-alert>
                            <v-textarea label="Motivo da transferência*" v-model="observacao" :disabled="processando" maxlength="2000" counter="2000" outlined rows="4" class="mt-3" />
                            <p class="caption">O chamado ficará Em Fila, aguardando recebimento pela nova equipe.</p>
                        </template>
                    </fieldset>
                    <v-alert v-if="acao === 'concluir'" type="info" outlined>
                        Confirme a conclusão do atendimento após a liberação da ambulância.
                    </v-alert>
                    <template v-if="acao === 'confirmar-cancelamento'">
                        <v-alert type="info" outlined dense>
                            O cancelamento usará o motivo informado pela equipe assistencial.
                            <div v-if="observacaoSituacaoAtual" class="mt-1">{{ observacaoSituacaoAtual }}</div>
                        </v-alert>
                        <v-textarea label="Informações complementares*" v-model="observacao" outlined rows="4"
                            maxlength="2000" counter="2000"
                            hint="Registre as informações posteriores à solicitação e eventuais ressalvas." persistent-hint />
                    </template>
                    <fieldset v-if="acao !== 'encaminhar' && acao !== 'concluir' && acao !== 'alterar-vinculo' && acao !== 'confirmar-cancelamento'" class="custom-fieldset">
                        <legend class="custom-legend">MOTIVAÇÃO DO CANCELAMENTO</legend>
                        <v-select label="Motivo*" :items="motivosCancelamento" item-text="DESCRICAO" item-value="COLUNA_ID" v-model="motivo" outlined dense />
                        <v-textarea label="Motivação*" v-model="observacao" outlined rows="4" />
                    </fieldset>
                </v-card-text>
                <v-divider class="ma-0"></v-divider>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn color="primary" dark tile :loading="processando" :disabled="!podeConfirmar" @click="confirmar">Confirmar</v-btn>
                    <v-btn color="red" dark outlined tile :disabled="processando" @click="fecharDialog">Fechar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<script>
import UtilsMixins from "../../mixins/UtilsMixins";
import moment from 'moment';
import TratarErroAjax from '../assets/TratarErroAjax';
import Swal from 'sweetalert2';
import { vinculoDaViagemAtual, etapasDoVinculoAtual, podeTransferirChamado } from '../../models/ChamadoVinculo';
import { getPrioridadeColor as obterCorPrioridade } from '../../enums/PrioridadePacienteEnum';
import SituacaoChamadoEnum, {
    getSituacaoChamadoAlertType,
    getSituacaoChamadoColor
} from '../../enums/SituacaoChamadoEnum';

export default {
    mixins: [UtilsMixins],
    name: 'ChamadoAnalisarView',
    components: { TratarErroAjax },
    props: {
        prioridades: { type: Array, default: () => [] },
        situacoesChamado: { type: Array, default: () => [] },
        motivosCancelamento: { type: Array, default: () => [] },
        sexos: { type: Array, default: () => [] },
        tiposChamado: { type: Array, default: () => [] },
        tiposPrecaucao: { type: Array, default: () => [] },
        suportesO2: { type: Array, default: () => [] },
        suportesHemodinamicos: { type: Array, default: () => [] },
        podeCancelarAtendimento: { type: Boolean, default: false }
    },
    data: () => ({
        msgId: 'msgChamadoAnalisar', veiculos: [], equipeSelecionada: null,
        dialog: false, fullScreen: false, acao: null, motivo: null, observacao: '', encaminhadoAgora: false,
        tipoRegulacao: null, processando: false, carregandoVeiculos: false, vinculoOrigemId: null, acaoInicialTratada: false
    }),
    created() {
        this.$store.dispatch('DominioModule/setAtualizacaoClinicaDominios', {
            prioridades: this.prioridades,
            tiposChamado: this.tiposChamado,
            tiposPrecaucao: this.tiposPrecaucao,
            suportesO2: this.suportesO2,
            suportesHemodinamicos: this.suportesHemodinamicos,
            sexos: this.sexos
        });
        this.$store.dispatch('AtualizacaoClinicaModule/clear');
    },
    computed: {
        baseUrl() { return this.$store.getters.getBaseUrl; },
        chamado() { return this.$store.getters['AtualizacaoClinicaModule/getChamado']; },
        paciente() { return this.chamado ? this.chamado.paciente : null; },
        unidadeSolicitante() { return this.chamado && (this.chamado.unidadeSolicitante || this.chamado.unidade_solicitante); },
        unidadeDestino() { return this.chamado && (this.chamado.unidadeDestino || this.chamado.unidade_destino); },
        // Usuário que abriu a viagem atual (ida ou retorno); se não houver, a primeira abertura do chamado.
        usuarioAbertura() {
            const situacoes = this.chamado && this.chamado.situacoes || [];
            const aberturas = situacoes.filter(item => Number(item.TG_SITUACAO_ID) === SituacaoChamadoEnum.ABERTO);
            const viagemId = this.chamado && this.chamado.viagemAtual && this.chamado.viagemAtual.CHAMADO_VIAGEM_ID;
            const abertura = aberturas.filter(item => viagemId && Number(item.CHAMADO_VIAGEM_ID) === Number(viagemId)).pop()
                || aberturas[0];
            return abertura && abertura.usuario || null;
        },
        statusId() {
            const situacao = this.chamado && (this.chamado.situacaoAtual || this.chamado.situacao_atual);
            return situacao ? Number(situacao.TG_SITUACAO_ID) : null;
        },
        tipoChamadoDescricao() {
            return this.chamado && this.chamado.TG_CHAMADO_ID
                ? this.descricao(this.tiposChamado, this.chamado.TG_CHAMADO_ID)
                : '-';
        },
        situacaoAtual() { return this.descricao(this.situacoesChamado, this.statusId); },
        chamadoEmAnalise() { return this.statusId === SituacaoChamadoEnum.EM_ANALISE; },
        chamadoEmFila() { return this.statusId === SituacaoChamadoEnum.EM_FILA; },
        chamadoEmAtendimento() { return this.statusId === SituacaoChamadoEnum.EM_ATENDIMENTO; },
        cancelamentoSolicitado() { return this.statusId === SituacaoChamadoEnum.CANCELAMENTO_SOLICITADO; },
        observacaoSituacaoAtual() {
            const situacao = this.chamado && (this.chamado.situacaoAtual || this.chamado.situacao_atual);
            return situacao && situacao.CHAMADO_SITUACAO_OBSERVACAO || '';
        },
        tipoSituacao() { return getSituacaoChamadoAlertType(this.statusId); },
        corSituacao() { return getSituacaoChamadoColor(this.statusId); },
        etapasAtendimento() {
            return this.chamado && (this.chamado.etapasAtendimento || this.chamado.etapas_atendimento) || [];
        },
        ambulanciaLiberada() {
            return etapasDoVinculoAtual(this.chamado).some(etapa => [5, 9].includes(Number(etapa.ATENDIMENTO_ETAPA_ID)));
        },
        aguardandoEncerramento() {
            return this.chamadoEmAtendimento && this.ambulanciaLiberada;
        },
        corPrioridade() {
            return obterCorPrioridade(this.chamado && this.chamado.TG_PRIORIDADE_ID);
        },
        idadePaciente() {
            const nascimento = this.paciente && this.paciente.PACIENTE_DT_NASCIMENTO;
            return this.formatarIdade(nascimento);
        },
        procedimentosNome() {
            const itens = this.chamado && this.chamado.procedimentos || [];
            return itens.map(item => item.PROCEDIMENTO_DESCRICAO).filter(Boolean).join(', ') || '-';
        },
        diagnosticosNome() {
            const itens = this.chamado && this.chamado.diagnosticos || [];
            return itens.map(item => item.DIAGNOSTICO_DESCRICAO).filter(Boolean).join(', ') || '-';
        },
        peso() { return this.chamado && this.chamado.CHAMADO_PESO ? `${this.chamado.CHAMADO_PESO} kg` : '-'; },
        vinculoEquipe() {
            return vinculoDaViagemAtual(this.chamado);
        },
        podeAlterarVinculo() {
            return podeTransferirChamado(this.chamado, this.podeCancelarAtendimento);
        },
        opcoesVeiculos() {
            if (this.acao !== 'alterar-vinculo') return this.veiculos;
            return this.veiculos.filter(item => this.veiculoVinculado
                && Number(item.VEICULO_ID) !== Number(this.veiculoVinculado.VEICULO_ID))
                .sort((a, b) => Number(a.ORDEM_PLANTAO) - Number(b.ORDEM_PLANTAO)
                    || Number(a.QUANTIDADE_EM_FILA) - Number(b.QUANTIDADE_EM_FILA)
                    || String(a.VEICULO_IDENTIFICACAO).localeCompare(String(b.VEICULO_IDENTIFICACAO), 'pt-BR')
                    || Number(a.equipe.EQUIPE_ID) - Number(b.equipe.EQUIPE_ID));
        },
        equipeVinculada() { return this.vinculoEquipe && this.vinculoEquipe.equipe; },
        veiculoVinculado() { return this.equipeVinculada && this.equipeVinculada.veiculo; },
        profissionaisVinculados() {
            const itens = this.equipeVinculada && (this.equipeVinculada.equipeProfissional || this.equipeVinculada.equipe_profissional) || [];
            return itens.filter(item => Number(item.EQUIPE_PROFISSIONAL_ATIVO) === 1)
                .map(item => item.profissional && item.profissional.PROFISSIONAL_NOME).filter(Boolean).join(', ') || '-';
        },
        podeConfirmar() {
            if (this.processando) return false;
            if (this.acao === 'alterar-vinculo') return !!this.podeAlterarVinculo && !this.carregandoVeiculos
                && !!this.equipeSelecionada && this.opcoesVeiculos.includes(this.equipeSelecionada)
                && !!String(this.observacao || '').trim();
            if (this.acao === 'concluir') return this.aguardandoEncerramento;
            if (this.acao === 'confirmar-cancelamento') return this.cancelamentoSolicitado && !!String(this.observacao || '').trim();
            if (this.acao === 'encaminhar') return !!this.equipeSelecionada;
            return !!this.motivo && !!String(this.observacao || '').trim();
        },
        tituloDialog() {
            if (this.acao === 'alterar-vinculo') return 'Alterar veículo e equipe';
            if (this.acao === 'concluir') return 'Concluir Atendimento';
            if (this.acao === 'confirmar-cancelamento') return 'Confirmar cancelamento';
            if (this.acao === 'encaminhar') return 'Encaminhar para atendimento';
            return this.acao === 'cancelar-atendimento' ? 'Cancelar Atendimento' : 'Cancelar análise';
        }
    },
    mounted() { this.buscar(); },
    methods: {
        buscar() {
            const id = new URLSearchParams(window.location.search).get('chamado');
            if (!id) return;
            return axios.get(`${this.baseUrl}/chamado_analisar/buscar/${id}`).then(async response => {
                await this.$store.dispatch('AtualizacaoClinicaModule/setChamado', {
                    chamado: response.data,
                    contexto: 'analise'
                });
                this.tipoRegulacao = this.chamado.TG_CHAMADO_ID;
                if (this.chamadoEmAnalise) this.carregarVeiculos();
                this.abrirAcaoInicial();
            }).catch(this.erro);
        },
        abrirAcaoInicial() {
            if (this.acaoInicialTratada) return;
            this.acaoInicialTratada = true;
            if (new URLSearchParams(window.location.search).get('acao') !== 'alterar-vinculo') return;
            if (this.podeAlterarVinculo) {
                this.abrirAlterarVinculo();
            } else {
                Swal.fire('Transferência indisponível', 'O chamado não está mais disponível para transferência ou seu perfil não possui permissão. Confira a situação atual.', 'warning');
            }
        },
        alterarTipo() {
            if (!this.chamado || !this.tipoRegulacao) return;
            this.executar('alterar-tipo', { TG_CHAMADO_ID: this.tipoRegulacao });
        },
        carregarVeiculos() {
            this.carregandoVeiculos = true;
            this.veiculos = [];
            return axios.get(`${this.baseUrl}/chamado_analisar/veiculos-disponiveis`)
                .then(response => { this.veiculos = response.data; }).catch(this.erro)
                .finally(() => { this.carregandoVeiculos = false; });
        },
        abrirAlterarVinculo() {
            if (!this.podeAlterarVinculo) return;
            this.acao = 'alterar-vinculo';
            this.vinculoOrigemId = this.vinculoEquipe.CHAMADO_EQUIPE_ID;
            this.equipeSelecionada = null;
            this.observacao = '';
            this.dialog = true;
            this.fullScreen = false;
            this.carregarVeiculos();
        },
        abrirEncaminhar() { this.carregarVeiculos(); this.acao = 'encaminhar'; this.equipeSelecionada = null; this.dialog = true; this.fullScreen = false; },
        abrirCancelar() { this.acao = 'cancelar'; this.motivo = null; this.observacao = ''; this.dialog = true; this.fullScreen = false; },
        abrirCancelarAtendimento() { this.acao = 'cancelar-atendimento'; this.motivo = null; this.observacao = ''; this.dialog = true; this.fullScreen = false; },
        abrirConcluir() { this.acao = 'concluir'; this.dialog = true; this.fullScreen = false; },
        abrirConfirmarCancelamento() { this.acao = 'confirmar-cancelamento'; this.observacao = ''; this.dialog = true; this.fullScreen = false; },
        confirmar() {
            if (!this.podeConfirmar) return;
            if (this.acao === 'alterar-vinculo') {
                this.executar('alterar-vinculo', {
                    CHAMADO_EQUIPE_ID: this.vinculoOrigemId,
                    EQUIPE_ID: this.equipeSelecionada.equipe.EQUIPE_ID,
                    CHAMADO_SITUACAO_OBSERVACAO: this.observacao.trim()
                });
                return;
            }
            if (this.acao === 'concluir') {
                this.executar('concluir');
                return;
            }
            if (this.acao === 'confirmar-cancelamento') {
                this.executar('confirmar-cancelamento', { COMPLEMENTO: this.observacao.trim() });
                return;
            }
            if (this.acao === 'encaminhar') {
                const equipe = this.equipeSelecionada && this.equipeSelecionada.equipe;
                this.executar('encaminhar', { EQUIPE_ID: equipe ? equipe.EQUIPE_ID : null });
                return;
            }
            this.executar(this.acao, { MOTIVO_CANCELAMENTO_ID: this.motivo, CHAMADO_SITUACAO_OBSERVACAO: this.observacao });
        },
        fecharDialog() { if (!this.processando) { this.dialog = false; this.fullScreen = false; } },
        executar(acao, dados) {
            if (this.processando) return;
            this.processando = true;
            let redirecionando = false;
            axios.post(`${this.baseUrl}/chamado_analisar/${acao}`, { CHAMADO_ID: this.chamado.CHAMADO_ID, ...(dados || {}) })
                .then(response => {
                    this.dialog = false;
                    this.fullScreen = false;
                    this.$store.dispatch('AtualizacaoClinicaModule/setChamado', {
                        chamado: response.data.retorno,
                        contexto: 'analise'
                    }).then(() => this.$store.dispatch('AtualizacaoClinicaModule/carregar'));
                    this.encaminhadoAgora = acao === 'encaminhar';
                    if (this.encaminhadoAgora) this.veiculos = [];
                    if (acao === 'encaminhar') {
                        redirecionando = true;
                        return Swal.fire({
                            title: 'Encaminhamento realizado',
                            text: 'Veículo e equipe vinculados. O chamado passou para Em Fila.',
                            icon: 'success',
                            confirmButtonText: 'Voltar para Home',
                            allowOutsideClick: false,
                            allowEscapeKey: false
                        }).then(() => {
                            window.location.href = `${this.baseUrl}/home`;
                        });
                    }
                    if (acao === 'concluir') {
                        Swal.fire('Sucesso', 'Atendimento concluído com sucesso.', 'success');
                    }
                    if (acao === 'alterar-vinculo') {
                        Swal.fire('Transferência realizada', 'O chamado está Em Fila, aguardando recebimento pela nova equipe.', 'success');
                    }
                    if (acao === 'confirmar-cancelamento') {
                        Swal.fire('Sucesso', 'Cancelamento confirmado.', 'success');
                    }
                    if (acao === 'cancelar-atendimento') {
                        Swal.fire('Sucesso', 'Atendimento cancelado com sucesso.', 'success');
                    }
                }).catch(this.erro).finally(() => {
                    if (!redirecionando) this.processando = false;
                });
        },
        descricaoVeiculoEquipe(veiculo) {
            if (!veiculo) return '-';
            const situacao = veiculo.OCUPADO_EM_ATENDIMENTO ? 'EM ATENDIMENTO' : 'DISPONÍVEL';
            const fila = Number(veiculo.QUANTIDADE_EM_FILA || 0);
            const data = veiculo.equipe && veiculo.equipe.EQUIPE_DATA
                ? moment(veiculo.equipe.EQUIPE_DATA).format('DD/MM/YYYY') : '';
            const plantao = veiculo.PLANTAO_DESCRICAO || 'Plantão cadastrado';
            return `${veiculo.VEICULO_IDENTIFICACAO || 'Veículo'} — ${this.descricaoEquipe(veiculo.equipe)} — ${data} — ${plantao} — ${situacao} — ${fila} em fila`;
        },
        descricaoEquipe(equipe) { return equipe ? `Equipe Nº ${equipe.EQUIPE_ID}${equipe.EQUIPE_TURNO ? ` - ${equipe.EQUIPE_TURNO}` : ''}` : '-'; },
        valor(obj, campo) { return obj && obj[campo] ? obj[campo] : '-'; },
        descricao(lista, id) { const item = (lista || []).find(atual => Number(atual.COLUNA_ID) === Number(id)); return item ? item.DESCRICAO : '-'; },
        formatarDataHora(data) { return this.formatarDataHoraFortaleza(data, true); },
        simNao(valor) { return valor === null || valor === undefined ? '-' : Number(valor) === 1 ? 'Sim' : 'Não'; },
        erro(error) {
            this.$store.dispatch('TratarErroAjaxModule/tratarErro', { id: this.msgId, response: error && error.response }, { root: true });
        }
    }
};
</script>

<style scoped>
.custom-fieldset { padding: 18px 16px 8px; border: 1px solid #bdbdbd; border-radius: 3px; }
.custom-legend { padding: 0 8px; color: #616161; font-size: 14px; font-style: italic; font-weight: 700; }
.analysis-content { padding: 18px 16px 22px; }
.status-content { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.status-content span { font-weight: 600; }
.campo-detalhe-alinhado { height: 80px; }
</style>
