<template>
    <div>
        <v-card class="elevation-2 rounded-lg">
            <v-toolbar flat dense class="elevation-1">
                <v-icon class="mr-2" color="primary">mdi-clipboard-list-outline</v-icon>
                <v-toolbar-title class="font-weight-bold">Acompanhar Chamado</v-toolbar-title>
                <v-spacer></v-spacer>
            </v-toolbar>

            <tratar-erro-ajax :id="msgId"></tratar-erro-ajax>
            <div :id="msgIdDebug"></div>

            <v-card-text class="pt-4">
                <!-- Filtros de Pesquisa -->
                <v-card outlined class="mb-4">
                    <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">
                        <v-icon small left color="primary">mdi-filter</v-icon>
                        Filtros de Pesquisa
                    </v-card-title>
                    <v-card-text class="pt-3">
                        <v-row dense>
                            <v-col cols="12" md="3">
                                <v-text-field label="Nome do Paciente" autocomplete="off" hide-details outlined dense
                                    v-model="chamadoPesquisa.PACIENTE_NOME" @keyup.enter="pesquisar"></v-text-field>
                            </v-col>
                            <v-col cols="12" md="2">
                                <v-text-field label="Nº do Chamado" type="number" hide-details outlined dense
                                    v-model="chamadoPesquisa.CHAMADO_ID" @keyup.enter="pesquisar"></v-text-field>
                            </v-col>
                            <v-col cols="12" md="3">
                                <v-select label="Situação do Chamado" :items="situacoesChamado" item-value="COLUNA_ID"
                                    item-text="DESCRICAO" clearable hide-details outlined dense
                                    :disabled="somenteEmAtendimento"
                                    v-model="chamadoPesquisa.TG_SITUACAO_ID"></v-select>
                            </v-col>
                            <v-col cols="12" md="2">
                                <v-text-field label="Data Abertura" type="date" hide-details outlined dense
                                    v-model="chamadoPesquisa.CHAMADO_DATA"></v-text-field>
                            </v-col>
                            <v-col cols="12" md="2">
                                <v-select label="Prioridade" :items="prioridades" item-value="COLUNA_ID"
                                    item-text="DESCRICAO" clearable hide-details outlined dense
                                    v-model="chamadoPesquisa.TG_PRIORIDADE_ID"></v-select>
                            </v-col>
                        </v-row>

                        <v-row dense class="mt-2">
                            <v-col class="text-right">
                                <v-btn color="primary" tile @click="pesquisar">
                                    <v-icon left>mdi-magnify</v-icon>Pesquisar
                                </v-btn>
                                <v-btn color="red" dark tile @click="clear">
                                    <v-icon left>mdi-broom</v-icon>Limpar
                                </v-btn>
                            </v-col>
                        </v-row>
                    </v-card-text>
                </v-card>

                <!-- Tabela de Resultados -->
                <v-simple-table dense v-show="chamados.length" class="mb-0 border rounded">
                    <template v-slot:default>
                        <thead>
                            <tr>
                                <th class="text-left font-weight-bold">Nº Chamado</th>
                                <th class="text-left font-weight-bold">Paciente</th>
                                <th class="text-left font-weight-bold">Data/Hora Abertura</th>
                                <th class="text-left font-weight-bold">Origem/Destino</th>
                                <th class="text-left font-weight-bold">Prioridade</th>
                                <th class="text-left font-weight-bold">Situação</th>
                                <th class="text-left font-weight-bold">Etapa do atendimento</th>
                                <th class="text-center font-weight-bold">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="chamado in chamados" :key="chamado.CHAMADO_ID">
                                <td class="font-weight-medium">{{ chamado.CHAMADO_ID }}</td>
                                <td>
                                    <div>{{ chamado.paciente ? chamado.paciente.PACIENTE_NOME : '-' }}</div>
                                    <small class="grey--text">{{ chamado.paciente && chamado.paciente.PACIENTE_CPF ? chamado.paciente.PACIENTE_CPF : 'Sem CPF' }}</small>
                                </td>
                                <td>{{ formatarDataHora(chamado.CHAMADO_DATA) }}</td>
                                <td>
                                    <div><v-icon x-small color="green">mdi-arrow-up</v-icon> {{ getUnidadeSolicitanteNome(chamado) }}</div>
                                    <div><v-icon x-small color="red">mdi-arrow-down</v-icon> {{ getUnidadeDestinoNome(chamado) }}</div>
                                </td>
                                <td>
                                    <v-chip x-small :color="getPrioridadeColor(chamado.TG_PRIORIDADE_ID)" dark>
                                        {{ descricaoTabelaGenerica(prioridades, chamado.TG_PRIORIDADE_ID) }}
                                    </v-chip>
                                </td>
                                <td>
                                    <v-chip x-small :color="getSituacaoColor(chamado.TG_SITUACAO_ID)" dark class="font-weight-medium">
                                        {{ descricaoTabelaGenerica(situacoesChamado, chamado.TG_SITUACAO_ID) }}
                                    </v-chip>
                                </td>
                                <td>{{ etapaAtualDescricao(chamado) }}</td>
                                <td class="text-center">
                                    <v-btn icon color="primary" @click="verDetalhes(chamado.CHAMADO_ID)" title="Visualizar Detalhes">
                                        <v-icon>mdi-eye</v-icon>
                                    </v-btn>
                                    <v-btn v-if="podeTransferir(chamado)" icon color="primary"
                                        title="Alterar veículo e equipe" aria-label="Alterar veículo e equipe"
                                        :href="`${baseUrl}/chamado_analisar?chamado=${chamado.CHAMADO_ID}&acao=alterar-vinculo`">
                                        <v-icon>mdi-swap-horizontal</v-icon>
                                    </v-btn>
                                    <v-btn
                                        v-if="podeImprimir(chamado)"
                                        icon
                                        color="primary"
                                        title="Baixar PDF do chamado"
                                        :loading="gerandoPdfId === chamado.CHAMADO_ID"
                                        :disabled="gerandoPdfId !== null"
                                        @click="baixarPdf(chamado)">
                                        <v-icon>mdi-printer</v-icon>
                                    </v-btn>
                                </td>
                            </tr>
                        </tbody>
                    </template>
                </v-simple-table>

                <!-- Paginação -->
                <v-row class="mt-4" align="center" justify="center">
                    <v-col cols="12" sm="6" class="text-center">
                        <v-pagination v-show="pagination.total" v-model="pagination.current_page"
                            :length="pagination.last_page" total-visible="8" @input="onPageChange"></v-pagination>
                    </v-col>
                </v-row>

                <v-divider class="my-2"></v-divider>

                <v-row align="center" justify="center" class="text-center">
                    <v-col>
                        <v-chip outlined color="primary">
                            {{ pagination.total }} Chamado{{ pagination.total !== 1 ? 's' : '' }} Encontrado{{ pagination.total !== 1 ? 's' : '' }}
                        </v-chip>
                    </v-col>
                </v-row>
            </v-card-text>
        </v-card>

        <!-- Dialog de Detalhes (Read-Only) -->
        <v-dialog v-model="showDetailsModal" max-width="900" scrollable>
            <v-card v-if="showDetailsModal && chamadoSelecionado">
                <v-toolbar color="primary" dark flat dense>
                    <v-toolbar-title class="font-weight-bold">
                        Detalhes do Chamado Nº {{ chamadoSelecionado.CHAMADO_ID }}
                    </v-toolbar-title>
                    <v-spacer></v-spacer>
                    <v-chip color="white" class="primary--text font-weight-bold mr-2" small>
                        {{ descricaoTabelaGenerica(situacoesChamado, getSituacaoAtualId(chamadoSelecionado)) }}
                    </v-chip>
                    <v-btn icon @click="showDetailsModal = false">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </v-toolbar>

                <v-card-text class="pt-4">
                    <v-card v-if="viagens.length" outlined class="mb-4">
                        <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">
                            Viagens do chamado ({{ viagensContabilizadas }} contabilizadas)
                        </v-card-title>
                        <v-card-text class="pt-3">
                            <div v-for="viagem in viagens" :key="viagem.CHAMADO_VIAGEM_ID" class="mb-3">
                                <strong>{{ viagem.RETORNO ? 'Volta' : 'Ida' }} #{{ viagem.NUMERO }}</strong>
                                - {{ descricaoTabelaGenerica(tiposChamado, viagem.TG_CHAMADO_ID) }}
                                - {{ descricaoTabelaGenerica(situacoesChamado, viagem.TG_SITUACAO_ID) }}
                                <div class="caption">
                                    {{ nomeUnidadeViagem(viagem.DADOS && viagem.DADOS.UNIDADE_ID_SOLICITANTE) }}
                                    - {{ nomeUnidadeViagem(viagem.DADOS && viagem.DADOS.UNIDADE_ID_DESTINO) }}
                                </div>
                            </div>
                        </v-card-text>
                    </v-card>

                    <!-- Informações do Paciente -->
                    <v-card outlined class="mb-4">
                        <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">
                            <v-icon small left color="primary">mdi-account</v-icon>
                            Paciente
                        </v-card-title>
                        <v-card-text class="pt-3">
                            <v-row dense>
                                <v-col cols="12" md="4">
                                    <v-text-field label="Nome do Paciente" readonly filled dense hide-details
                                        :value="chamadoSelecionado.paciente ? chamadoSelecionado.paciente.PACIENTE_NOME : '-'"></v-text-field>
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-text-field label="CPF" readonly filled dense hide-details
                                        :value="chamadoSelecionado.paciente && chamadoSelecionado.paciente.PACIENTE_CPF ? chamadoSelecionado.paciente.PACIENTE_CPF : 'Não Informado'"></v-text-field>
                                </v-col>
                                <v-col cols="6" md="2">
                                    <v-text-field label="Idade" readonly filled dense hide-details
                                        :value="calcularIdade(chamadoSelecionado.paciente ? chamadoSelecionado.paciente.PACIENTE_DT_NASCIMENTO : null)"></v-text-field>
                                </v-col>
                                <v-col cols="6" md="3">
                                    <v-text-field label="Sexo" readonly filled dense hide-details
                                        :value="descricaoTabelaGenerica(sexos, chamadoSelecionado.paciente ? chamadoSelecionado.paciente.TG_SEXO_ID : null)"></v-text-field>
                                </v-col>
                                <v-col cols="6" md="3">
                                    <v-text-field label="Vulnerabilidade Social" readonly filled dense hide-details
                                        :value="simNao(chamadoSelecionado.paciente ? chamadoSelecionado.paciente.PACIENTE_VULNERABILIDADE_SOCIAL : null)"></v-text-field>
                                </v-col>
                            </v-row>
                        </v-card-text>
                    </v-card>

                    <!-- Dados do Chamado & Regulação -->
                    <v-card outlined class="mb-4">
                        <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">
                            <v-icon small left color="primary">mdi-clipboard-text</v-icon>
                            Dados do Atendimento e Regulação
                        </v-card-title>
                        <v-card-text class="pt-3">
                            <v-row dense class="mb-2">
                                <v-col cols="12" md="3">
                                    <v-text-field label="Tipo de Chamado" readonly filled dense hide-details
                                        :value="descricaoTabelaGenerica(tiposChamado, chamadoSelecionado.TG_CHAMADO_ID)"></v-text-field>
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-text-field label="Prioridade" readonly filled dense hide-details
                                        :value="descricaoTabelaGenerica(prioridades, chamadoSelecionado.TG_PRIORIDADE_ID)"></v-text-field>
                                </v-col>
                                <v-col cols="6" md="3">
                                    <v-text-field label="Data/Hora de abertura" readonly filled dense hide-details
                                        :value="formatarDataHora(chamadoSelecionado.CHAMADO_DATA)"></v-text-field>
                                </v-col>
                                <v-col cols="6" md="3">
                                    <v-text-field label="Horário agendado de atendimento" readonly filled dense hide-details
                                        :value="chamadoSelecionado.CHAMADO_HORARIO_ATENDIMENTO || '-'"></v-text-field>
                                </v-col>
                            </v-row>

                            <v-divider class="my-2"></v-divider>

                            <v-row dense class="mb-2">
                                <v-col cols="12" md="6">
                                    <v-card outlined class="pa-2">
                                        <div class="caption font-weight-bold green--text mb-1">ORIGEM</div>
                                        <div class="body-2 font-weight-bold">{{ getUnidadeSolicitanteNome(chamadoSelecionado) }}</div>
                                        <div class="caption grey--text">
                                            Profissional: {{ chamadoSelecionado.profissionalSolicitanteNome || chamadoSelecionado.CHAMADO_PROFISSIONAL_SOLICITANTE || '-' }} |
                                            Conselho: {{ chamadoSelecionado.CHAMADO_CONSELHO_PROFISSIONAL || '-' }}
                                            {{ chamadoSelecionado.CHAMADO_NUMERO_CONSELHO || '-' }} |
                                            Setor: {{ chamadoSelecionado.CHAMADO_SETOR_SOLICITANTE || '-' }} | 
                                            Leito: {{ chamadoSelecionado.CHAMADO_LEITO_SOLICITANTE || '-' }}
                                        </div>
                                    </v-card>
                                </v-col>
                                <v-col cols="12" md="6">
                                    <v-card outlined class="pa-2">
                                        <div class="caption font-weight-bold red--text mb-1">DESTINO</div>
                                        <div class="body-2 font-weight-bold">{{ getUnidadeDestinoNome(chamadoSelecionado) }}</div>
                                        <div class="caption grey--text">
                                            Setor: {{ chamadoSelecionado.CHAMADO_SETOR_DESTINO || '-' }} | 
                                            Leito: {{ chamadoSelecionado.CHAMADO_LEITO_DESTINO || '-' }}
                                        </div>
                                    </v-card>
                                </v-col>
                            </v-row>

                            <v-divider class="my-2"></v-divider>

                            <v-row dense>
                                <v-col cols="12" md="6">
                                    <v-textarea label="Procedimentos" readonly filled dense hide-details rows="2"
                                        :value="procedimentosSelecionados"></v-textarea>
                                </v-col>
                                <v-col cols="12" md="6">
                                    <v-textarea label="Diagnósticos" readonly filled dense hide-details rows="2"
                                        :value="diagnosticosSelecionados"></v-textarea>
                                </v-col>
                                <v-col cols="12" md="6">
                                    <v-text-field label="Dispositivos" readonly filled dense hide-details
                                        :value="chamadoSelecionado.CHAMADO_DISPOSITIVOS || '-'"></v-text-field>
                                </v-col>
                                <v-col cols="6" md="3">
                                    <v-text-field label="Peso (kg)" readonly filled dense hide-details
                                        :value="chamadoSelecionado.CHAMADO_PESO ? chamadoSelecionado.CHAMADO_PESO + ' kg' : '-'"></v-text-field>
                                </v-col>
                                <v-col cols="6" md="3">
                                    <v-text-field label="Ambulância Extra" readonly filled dense hide-details
                                        :value="simNao(chamadoSelecionado.CHAMADO_AMBULANCIA_EXTRA)"></v-text-field>
                                </v-col>
                                <v-col cols="12">
                                    <v-textarea label="Observações" readonly filled dense hide-details rows="2" auto-grow
                                        :value="chamadoSelecionado.CHAMADO_OBSERVACAO || '-'"></v-textarea>
                                </v-col>
                            </v-row>
                        </v-card-text>
                    </v-card>

                    <!-- Sinais Vitais & Suporte -->
                    <v-card outlined class="mb-4">
                        <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">
                            <v-icon small left color="primary">mdi-pulse</v-icon>
                            Suporte e Sinais Vitais
                        </v-card-title>
                        <v-card-text class="pt-3">
                            <v-row dense class="mb-2">
                                <v-col cols="12" md="4">
                                    <v-text-field label="Precaução" readonly filled dense hide-details
                                        :value="descricaoTabelaGenerica(tiposPrecaucao, chamadoSelecionado.TG_TIPO_PRECAUCAO_ID)"></v-text-field>
                                </v-col>
                                <v-col cols="12" md="4">
                                    <v-text-field label="Suporte Hemodinâmico" readonly filled dense hide-details
                                        :value="descricaoTabelaGenerica(suportesHemodinamicos, chamadoSelecionado.TG_SUPORTE_HEMODINAMICO_ID)"></v-text-field>
                                </v-col>
                                <v-col cols="12" md="4">
                                    <v-text-field label="Suporte O2" readonly filled dense hide-details
                                        :value="descricaoTabelaGenerica(suportesO2, chamadoSelecionado.TG_SUPORTE_O2_ID)"></v-text-field>
                                </v-col>
                            </v-row>
                            <v-row dense>
                                <v-col cols="12" sm="6">
                                    <v-textarea label="Temperatura" readonly filled dense hide-details rows="1" auto-grow
                                        :title="chamadoSelecionado.CHAMADO_TEMPERATURA || '-'"
                                        :value="chamadoSelecionado.CHAMADO_TEMPERATURA || '-'"></v-textarea>
                                </v-col>
                                <v-col cols="12" sm="6">
                                    <v-textarea label="Pressão Arterial" readonly filled dense hide-details rows="1" auto-grow
                                        :title="chamadoSelecionado.CHAMADO_PRESSAO_ARTERIAL || '-'"
                                        :value="chamadoSelecionado.CHAMADO_PRESSAO_ARTERIAL || '-'"></v-textarea>
                                </v-col>
                                <v-col cols="12" sm="6">
                                    <v-textarea label="Frequência Cardíaca" readonly filled dense hide-details rows="1" auto-grow
                                        :title="chamadoSelecionado.CHAMADO_FREQUENCIA_CARDIACA || '-'"
                                        :value="chamadoSelecionado.CHAMADO_FREQUENCIA_CARDIACA || '-'"></v-textarea>
                                </v-col>
                                <v-col cols="12" sm="6">
                                    <v-textarea label="Saturação O2" readonly filled dense hide-details rows="1" auto-grow
                                        :title="chamadoSelecionado.CHAMADO_SATURACAO_O2 || '-'"
                                        :value="chamadoSelecionado.CHAMADO_SATURACAO_O2 || '-'"></v-textarea>
                                </v-col>
                                <v-col cols="12" sm="6">
                                    <v-textarea label="Escala Glasgow" readonly filled dense hide-details rows="1" auto-grow
                                        :title="chamadoSelecionado.CHAMADO_ESCALA_GLASGOW || '-'"
                                        :value="chamadoSelecionado.CHAMADO_ESCALA_GLASGOW || '-'"></v-textarea>
                                </v-col>
                            </v-row>
                        </v-card-text>
                    </v-card>

                    <atualizacao-clinica />

                    <!-- Veículo, Equipe e Profissionais -->
                    <v-card outlined class="mb-4" v-if="equipeVinculada">
                        <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">
                            <v-icon small left color="primary">mdi-ambulance</v-icon>
                            Veículo e Equipe Vinculados
                        </v-card-title>
                        <v-card-text class="pt-3">
                            <v-row dense>
                                <v-col cols="12" md="4">
                                    <v-text-field label="Veículo" readonly filled dense hide-details
                                        :value="veiculoVinculado ? veiculoVinculado.VEICULO_IDENTIFICACAO : '-'"></v-text-field>
                                </v-col>
                                <v-col cols="12" md="3">
                                    <v-text-field label="Equipe" readonly filled dense hide-details
                                        :value="descricaoEquipe(equipeVinculada)"></v-text-field>
                                </v-col>
                                <v-col cols="12" md="5">
                                    <v-text-field label="Profissionais" readonly filled dense hide-details
                                        :value="profissionaisVinculados"></v-text-field>
                                </v-col>
                            </v-row>
                        </v-card-text>
                    </v-card>

                    <!-- Histórico de Situações -->
                    <v-card outlined>
                        <v-card-title class="subtitle-2 font-weight-bold blue-grey lighten-5 py-2">
                            <v-icon small left color="primary">mdi-history</v-icon>
                            Histórico do Chamado
                        </v-card-title>
                        <v-card-text class="pt-3">
                            <v-timeline dense align-top>
                                <v-timeline-item
                                    v-for="evento in historicoOrdenado"
                                    :key="evento.chave"
                                    :color="evento.tipo === 'atualizacao' ? 'purple' : (evento.tipo === 'etapa' ? 'primary' : getSituacaoColor(evento.item.TG_SITUACAO_ID))"
                                    small>
                                    <v-row dense>
                                        <v-col cols="12" sm="4" md="3">
                                            <div v-if="evento.tipo === 'atualizacao'" class="font-weight-bold purple--text">
                                                Atualização Clínica Nº {{ evento.item.ATUALIZACAO_CLINICA_ID }}
                                            </div>
                                            <div v-else-if="evento.tipo === 'etapa'" class="font-weight-bold primary--text">
                                                {{ evento.item.ATENDIMENTO_ETAPA_DESCRICAO }}
                                            </div>
                                            <div v-else class="font-weight-bold" :class="getSituacaoTextColor(evento.item.TG_SITUACAO_ID)">
                                                {{ descricaoTabelaGenerica(situacoesChamado, evento.item.TG_SITUACAO_ID) }}
                                            </div>
                                            <div class="caption grey--text text--darken-2">
                                                {{ nomeViagemEvento(evento.item.CHAMADO_VIAGEM_ID) }} -
                                                <v-icon x-small>mdi-clock-outline</v-icon>
                                                {{ formatarDataHora(evento.data) }}
                                            </div>
                                        </v-col>
                                        <v-col cols="12" sm="8" md="9">
                                            <template v-if="evento.tipo === 'atualizacao'">
                                                <div class="caption mb-1">
                                                    <v-icon x-small color="grey darken-2">mdi-account-check</v-icon>
                                                    <span class="font-weight-medium">Registrado por:</span>
                                                    {{ evento.item.usuario ? evento.item.usuario.USUARIO_NOME : '-' }}
                                                </div>
                                                <div class="body-2 text--secondary">
                                                    Prioridade: {{ descricaoTabelaGenerica(prioridades, evento.item.TG_PRIORIDADE_ANTERIOR_ID) }}
                                                    → {{ descricaoTabelaGenerica(prioridades, evento.item.TG_PRIORIDADE_ID) }} |
                                                    Profissional: {{ evento.item.ATUALIZACAO_CLINICA_PROFISSIONAL }}
                                                </div>
                                                <div class="caption mt-1 font-italic grey lighten-4 pa-2 rounded">
                                                    <v-icon x-small>mdi-information-outline</v-icon>
                                                    {{ evento.item.ATUALIZACAO_CLINICA_JUSTIFICATIVA_MEDICA }}
                                                </div>
                                            </template>
                                            <template v-else-if="evento.tipo === 'etapa'">
                                                <div class="caption mb-1">{{ descricaoVinculo(chamadoSelecionado, evento.item.CHAMADO_EQUIPE_ID) }}</div>
                                                <div class="caption mb-1">
                                                    <v-icon x-small color="grey darken-2">mdi-account-check</v-icon>
                                                    <span class="font-weight-medium">Registrado por:</span>
                                                    {{ evento.item.usuario ? evento.item.usuario.USUARIO_NOME : '-' }}
                                                </div>
                                            </template>
                                            <template v-else>
                                            <!-- Usuário responsável por cada mudança de situação -->
                                            <div class="caption mb-1">
                                                <v-icon x-small color="grey darken-2">mdi-account-check</v-icon>
                                                <span class="font-weight-medium">{{ rotuloUsuarioSituacao(evento.item.TG_SITUACAO_ID) }}:</span> {{ getNomeUsuarioRegistro(evento.item) }}
                                            </div>

                                            <!-- Detalhes para acompanhamento da etapa -->
                                            <div class="body-2 text--secondary">
                                                {{ getDetalheAcompanhamento(evento.item.TG_SITUACAO_ID) }}
                                            </div>

                                            <!-- Observações adicionais da fase (se houver, como motivo de cancelamento) -->
                                            <div v-if="evento.item.CHAMADO_SITUACAO_OBSERVACAO" class="caption mt-1 font-italic grey lighten-4 pa-2 rounded">
                                                <v-icon x-small>mdi-information-outline</v-icon>
                                                {{ evento.item.CHAMADO_SITUACAO_OBSERVACAO }}
                                            </div>
                                            </template>
                                        </v-col>
                                    </v-row>
                                </v-timeline-item>
                            </v-timeline>
                        </v-card-text>
                    </v-card>
                </v-card-text>

                <v-divider></v-divider>
                <v-card-actions>
                    <v-btn v-if="podeEncerrarSelecionado" color="error" dark tile
                        :disabled="processandoEncerramento" @click="abrirEncerramento('cancelar')">
                        Cancelar Atendimento
                    </v-btn>
                    <v-spacer></v-spacer>
                    <v-btn color="primary" outlined tile @click="showDetailsModal = false">
                        Fechar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Dialog de Encerramento -->
        <v-dialog v-model="showEncerramentoModal" persistent width="800" scrollable
            :fullscreen="fullScreen">
            <v-card v-if="showEncerramentoModal">
                <v-toolbar color="primary" dark>
                    <v-toolbar-title>
                        Cancelar Atendimento
                    </v-toolbar-title>
                    <v-spacer></v-spacer>
                    <v-btn icon v-if="!fullScreen" @click="fullScreen = true">
                        <v-icon>mdi-window-maximize</v-icon>
                    </v-btn>
                    <v-btn icon v-else @click="fullScreen = false">
                        <v-icon>mdi-window-restore</v-icon>
                    </v-btn>
                    <v-btn icon :disabled="processandoEncerramento" @click="fecharEncerramento">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </v-toolbar>

                <tratar-erro-ajax :id="msgEncerramentoId"></tratar-erro-ajax>

                <v-card-text class="pt-5">
                    <template>
                        <v-select label="Motivo*" :items="motivosCancelamento" item-text="DESCRICAO"
                            item-value="COLUNA_ID" v-model="motivoCancelamento" outlined dense></v-select>
                        <v-textarea label="Motivação*" v-model="motivacaoCancelamento"
                            outlined rows="4"></v-textarea>
                    </template>
                </v-card-text>

                <v-divider></v-divider>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn color="primary" dark tile :loading="processandoEncerramento"
                        :disabled="!podeConfirmarEncerramento"
                        @click="confirmarEncerramento">
                        Confirmar
                    </v-btn>
                    <v-btn color="red" dark outlined tile :disabled="processandoEncerramento"
                        @click="fecharEncerramento">
                        Fechar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<script>
import { mapGetters } from "vuex";
import { etapasDoVinculoAtual, descricaoVinculo, podeTransferirChamado } from "../../models/ChamadoVinculo";
import TratarErroAjax from "../assets/TratarErroAjax";
import UtilsMixins from "../../mixins/UtilsMixins";
import { getPrioridadeColor as obterCorPrioridade } from "../../enums/PrioridadePacienteEnum";
import SituacaoChamadoEnum, {
    getSituacaoChamadoColor as obterCorSituacao,
    getSituacaoChamadoTextColor as obterCorTextoSituacao
} from "../../enums/SituacaoChamadoEnum";

export default {
    name: "ChamadoAcompanhamentoView",
    components: { TratarErroAjax },
    mixins: [UtilsMixins],

    props: {
        sexos: { type: Array, default: () => [] },
        prioridades: { type: Array, default: () => [] },
        situacoesChamado: { type: Array, default: () => [] },
        tiposChamado: { type: Array, default: () => [] },
        tiposPrecaucao: { type: Array, default: () => [] },
        suportesO2: { type: Array, default: () => [] },
        suportesHemodinamicos: { type: Array, default: () => [] },
        motivosCancelamento: { type: Array, default: () => [] },
        podeEncerrar: { type: Boolean, default: false },
        podeAlterarVinculo: { type: Boolean, default: false },
        somenteEmAtendimento: { type: Boolean, default: false },
        unidades: { type: Array, default: () => [] }
    },

    data() {
        return {
            msgId: "msgChamadoAcompanhamentoView",
            msgIdDebug: "msgChamadoAcompanhamentoViewDebug",
            msgEncerramentoId: "msgChamadoAcompanhamentoEncerramento",
            showDetailsModal: false,
            showEncerramentoModal: false,
            fullScreen: false,
            acaoEncerramento: null,
            motivoCancelamento: null,
            motivacaoCancelamento: "",
            processandoEncerramento: false,
            gerandoPdfId: null
        };
    },

    created() {
        this.$store.dispatch("DominioModule/setAtualizacaoClinicaDominios", {
            prioridades: this.prioridades,
            tiposChamado: this.tiposChamado,
            tiposPrecaucao: this.tiposPrecaucao,
            suportesO2: this.suportesO2,
            suportesHemodinamicos: this.suportesHemodinamicos,
            sexos: this.sexos
        });
        this.$store.dispatch("AtualizacaoClinicaModule/clear");
    },

    mounted() {
        if (this.somenteEmAtendimento) {
            this.chamadoPesquisa.TG_SITUACAO_ID = SituacaoChamadoEnum.EM_ATENDIMENTO;
        }

        const chamadoId = new URLSearchParams(window.location.search).get("chamado");

        if (chamadoId) {
            this.chamadoPesquisa.CHAMADO_ID = chamadoId;
        }

        this.pesquisar().then(() => {
            if (chamadoId) {
                this.verDetalhes(chamadoId);
            }
        });
    },

    computed: {
        ...mapGetters({
            baseUrl: "getBaseUrl"
        }),

        chamados() {
            return this.$store.getters["ChamadoAcompanhamentoViewModule/getChamados"];
        },

        pagination: {
            get() {
                return this.$store.getters["ChamadoAcompanhamentoViewModule/getPagination"];
            },
            set(newValue) {
                this.$store.dispatch("ChamadoAcompanhamentoViewModule/setPagination", newValue);
            }
        },

        chamadoPesquisa: {
            get() {
                return this.$store.getters["ChamadoAcompanhamentoViewModule/getChamadoPesquisa"];
            },
            set(newValue) {
                this.$store.dispatch("ChamadoAcompanhamentoViewModule/setChamadoPesquisa", newValue);
            }
        },

        chamadoSelecionado() {
            return this.$store.getters["AtualizacaoClinicaModule/getChamado"];
        },

        statusSelecionado() {
            let situacao = this.chamadoSelecionado
                ? this.chamadoSelecionado.situacao_atual || this.chamadoSelecionado.situacaoAtual
                : null;

            return situacao ? Number(situacao.TG_SITUACAO_ID) : null;
        },

        podeEncerrarSelecionado() {
            return this.podeEncerrar
                && [SituacaoChamadoEnum.EM_FILA, SituacaoChamadoEnum.EM_ATENDIMENTO].includes(this.statusSelecionado);
        },

        procedimentosSelecionados() {
            let procedimentos = this.chamadoSelecionado && this.chamadoSelecionado.procedimentos
                ? this.chamadoSelecionado.procedimentos
                : [];

            return procedimentos
                .map(item => item.PROCEDIMENTO_DESCRICAO)
                .filter(Boolean)
                .join(", ") || "-";
        },

        diagnosticosSelecionados() {
            let diagnosticos = this.chamadoSelecionado && this.chamadoSelecionado.diagnosticos
                ? this.chamadoSelecionado.diagnosticos
                : [];

            return diagnosticos
                .map(item => item.DIAGNOSTICO_DESCRICAO)
                .filter(Boolean)
                .join(", ") || "-";
        },

        vinculoEquipe() {
            let vinculos = [];

            if (this.chamadoSelecionado) {
                vinculos = this.chamadoSelecionado.vinculos_equipe
                    || this.chamadoSelecionado.vinculosEquipe
                    || [];
            }

            return vinculos.find(item => Number(item.CHAMADO_EQUIPE_ATIVO) === 1)
                || vinculos[0]
                || null;
        },

        equipeVinculada() {
            return this.vinculoEquipe ? this.vinculoEquipe.equipe : null;
        },

        veiculoVinculado() {
            return this.equipeVinculada ? this.equipeVinculada.veiculo : null;
        },

        profissionaisVinculados() {
            let profissionais = [];

            if (this.equipeVinculada) {
                profissionais = this.equipeVinculada.equipe_profissional
                    || this.equipeVinculada.equipeProfissional
                    || [];
            }

            return profissionais
                .map(item => item.profissional ? item.profissional.PROFISSIONAL_NOME : null)
                .filter(Boolean)
                .join(", ") || "-";
        },

        viagens() {
            return this.chamadoSelecionado && this.chamadoSelecionado.viagens || [];
        },
        viagensContabilizadas() {
            return this.viagens.filter(viagem => Number(viagem.TG_SITUACAO_ID) !== 5).length;
        },
        situacoesOrdenadas() {
            if (!this.chamadoSelecionado || !this.chamadoSelecionado.situacoes) {
                return [];
            }

            return [...this.chamadoSelecionado.situacoes].sort((a, b) => {
                let dataA = new Date(a.CHAMADO_SITUACAO_DATA || 0).getTime();
                let dataB = new Date(b.CHAMADO_SITUACAO_DATA || 0).getTime();

                if (dataA !== dataB) {
                    return dataA - dataB;
                }

                return (a.CHAMADO_SITUACAO_ID || 0) - (b.CHAMADO_SITUACAO_ID || 0);
            });
        },

        historicoOrdenado() {
            // ordemTipo desempata eventos gravados no mesmo instante: ao "Receber", a situação
            // EM ATENDIMENTO e a etapa RECEBIDO são criadas juntas e a situação deve vir primeiro.
            // Já as situações de encerramento (CONCLUÍDO/CANCELADO) vêm por último: no registro
            // posterior a conclusão tem o mesmo horário da etapa "Ambulância liberada".
            const situacoesFinais = [SituacaoChamadoEnum.CONCLUIDO, SituacaoChamadoEnum.CANCELADO];
            let eventos = this.situacoesOrdenadas.map(item => ({
                tipo: "situacao",
                chave: `situacao-${item.CHAMADO_SITUACAO_ID}`,
                ordemTipo: situacoesFinais.includes(Number(item.TG_SITUACAO_ID)) ? 3 : 0,
                id: Number(item.CHAMADO_SITUACAO_ID) || 0,
                data: item.CHAMADO_SITUACAO_DATA,
                item
            }));
            let atualizacoes = this.chamadoSelecionado
                ? this.chamadoSelecionado.atualizacoesClinicas || this.chamadoSelecionado.atualizacoes_clinicas || []
                : [];

            atualizacoes.forEach(item => eventos.push({
                tipo: "atualizacao",
                chave: `atualizacao-${item.ATUALIZACAO_CLINICA_ID}`,
                ordemTipo: 2,
                id: Number(item.ATUALIZACAO_CLINICA_ID) || 0,
                data: item.ATUALIZACAO_CLINICA_DATA,
                item
            }));

            let etapas = this.chamadoSelecionado
                ? this.chamadoSelecionado.etapasAtendimento || this.chamadoSelecionado.etapas_atendimento || []
                : [];
            etapas.forEach(item => eventos.push({
                tipo: "etapa",
                chave: `etapa-${item.CHAMADO_ATENDIMENTO_ETAPA_ID}`,
                ordemTipo: 1,
                id: Number(item.CHAMADO_ATENDIMENTO_ETAPA_ID) || 0,
                data: item.ATENDIMENTO_ETAPA_DATA,
                item
            }));

            return eventos.sort((a, b) => {
                let dataA = new Date(a.data || 0).getTime();
                let dataB = new Date(b.data || 0).getTime();
                if (dataA !== dataB) return dataA - dataB;
                if (a.ordemTipo !== b.ordemTipo) return a.ordemTipo - b.ordemTipo;
                return a.id - b.id;
            });
        },

        podeConfirmarEncerramento() {
            if (this.processandoEncerramento) {
                return false;
            }

            return !!this.motivoCancelamento
                && !!String(this.motivacaoCancelamento || "").trim();
        }
    },

    methods: {
        formatarDataHora(valor) { return this.formatarDataHoraFortaleza(valor); },
        nomeViagemEvento(id) {
            const viagem = this.viagens.find(item => Number(item.CHAMADO_VIAGEM_ID) === Number(id));
            return viagem ? (viagem.RETORNO ? 'Volta' : 'Ida') + ' #' + viagem.NUMERO : 'Ida';
        },
        nomeUnidadeViagem(id) {
            const unidade = (this.unidades || []).find(item => Number(item.UNIDADE_ID) === Number(id));
            return unidade ? unidade.UNIDADE_NOME : '-';
        },

        pesquisar() {
            this.pagination.current_page = 1;
            return this.$store.dispatch("ChamadoAcompanhamentoViewModule/search", this.msgId);
        },

        clear() {
            this.$store.dispatch("ChamadoAcompanhamentoViewModule/setChamadoPesquisa", null)
                .then(() => {
                    if (this.somenteEmAtendimento) {
                        this.chamadoPesquisa.TG_SITUACAO_ID = SituacaoChamadoEnum.EM_ATENDIMENTO;
                    }

                    this.pesquisar();
                });
        },

        onPageChange() {
            this.$store.dispatch("ChamadoAcompanhamentoViewModule/search", this.msgId);
        },

        verDetalhes(id) {
            this.$store.dispatch("ChamadoAcompanhamentoViewModule/buscarChamado", { id, msgId: this.msgId })
                .then(() => {
                    this.showDetailsModal = true;
                });
        },

        abrirEncerramento(acao) {
            this.acaoEncerramento = acao;
            this.motivoCancelamento = null;
            this.motivacaoCancelamento = "";
            this.fullScreen = false;
            this.showEncerramentoModal = true;
        },

        fecharEncerramento() {
            if (this.processandoEncerramento) {
                return;
            }

            this.showEncerramentoModal = false;
            this.fullScreen = false;
        },

        confirmarEncerramento() {
            if (!this.podeConfirmarEncerramento || this.processandoEncerramento) {
                return;
            }

            this.processandoEncerramento = true;
            let acao = this.acaoEncerramento;

            let dados = {
                CHAMADO_ID: this.chamadoSelecionado.CHAMADO_ID
            };

            if (this.acaoEncerramento === "cancelar") {
                dados.MOTIVO_CANCELAMENTO_ID = this.motivoCancelamento;
                dados.CHAMADO_SITUACAO_OBSERVACAO = this.motivacaoCancelamento;
            }

            axios.post(
                `${this.baseUrl}/chamado_acompanhamento/${acao}`,
                dados
            ).then(response => {
                return this.$store.dispatch(
                    "AtualizacaoClinicaModule/setChamado",
                    {
                        chamado: response.data.retorno,
                        contexto: "acompanhamento"
                    }
                ).then(() => {
                    return this.$store.dispatch("AtualizacaoClinicaModule/carregar");
                }).then(() => {
                    this.showEncerramentoModal = false;
                    this.fullScreen = false;

                    return this.$store.dispatch("ChamadoAcompanhamentoViewModule/search", this.msgId);
                }).then(() => {
                    Swal.fire(
                        "Sucesso",
                        "Atendimento cancelado com sucesso.",
                        "success"
                    );
                });
            }).catch(this.erro).finally(() => {
                this.processandoEncerramento = false;
            });
        },

        descricaoEquipe(equipe) {
            if (!equipe) {
                return "-";
            }

            return `Equipe Nº ${equipe.EQUIPE_ID}${equipe.EQUIPE_TURNO ? ` - ${equipe.EQUIPE_TURNO}` : ""}`;
        },

        simNao(valor) {
            if (valor === null || valor === undefined) {
                return "-";
            }

            return Number(valor) === 1 ? "Sim" : "Não";
        },

        erro(error) {
            this.$store.dispatch("TratarErroAjaxModule/tratarErro", {
                id: this.msgEncerramentoId,
                response: error && error.response
            }, { root: true });
        },

        getSituacaoColor(situacaoId) {
            return obterCorSituacao(situacaoId);
        },

        getPrioridadeColor(prioridadeId) {
            return obterCorPrioridade(prioridadeId);
        },

        podeImprimir(chamado) {
            return !!chamado && [
                SituacaoChamadoEnum.EM_FILA,
                SituacaoChamadoEnum.EM_ATENDIMENTO,
                SituacaoChamadoEnum.CONCLUIDO,
                SituacaoChamadoEnum.CANCELADO,
                SituacaoChamadoEnum.CANCELAMENTO_SOLICITADO,
            ].includes(Number(this.getSituacaoAtualId(chamado)));
        },

        etapaAtualDescricao(chamado) {
            const etapas = etapasDoVinculoAtual(chamado);
            if (etapas.length) {
                const ultima = [...etapas].sort((a, b) => Number(b.ATENDIMENTO_ETAPA_ID) - Number(a.ATENDIMENTO_ETAPA_ID))[0];
                if ([5, 9].includes(Number(ultima.ATENDIMENTO_ETAPA_ID)) && Number(this.getSituacaoAtualId(chamado)) === SituacaoChamadoEnum.EM_ATENDIMENTO) {
                    return "Ambulância liberada — aguardando encerramento";
                }
                return ultima.ATENDIMENTO_ETAPA_DESCRICAO || "-";
            }
            return Number(this.getSituacaoAtualId(chamado)) === SituacaoChamadoEnum.EM_FILA ? "Aguardando recebimento" : "-";
        },

        podeTransferir(chamado) {
            return podeTransferirChamado(chamado, this.podeAlterarVinculo);
        },

        descricaoVinculo,

        baixarPdf(chamado) {
            if (!chamado || this.gerandoPdfId !== null) {
                return;
            }

            const id = chamado.CHAMADO_ID;
            this.gerandoPdfId = id;

            axios.get(`${this.baseUrl}/relatorio/chamado-em-atendimento/${id}`, {
                responseType: "blob"
            }).then(response => {
                const blob = new Blob([response.data], { type: "application/pdf" });
                const url = window.URL.createObjectURL(blob);
                const link = document.createElement("a");

                link.href = url;
                link.download = `Chamado_Atendimento_${id}.pdf`;
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.URL.revokeObjectURL(url);
            }).catch(error => {
                this.erro(error);
            }).finally(() => {
                this.gerandoPdfId = null;
            });
        },

        descricaoTabelaGenerica(lista, colunaId) {
            if (!lista || !colunaId) return "-";
            let item = lista.find(item => Number(item.COLUNA_ID) === Number(colunaId));
            return item ? item.DESCRICAO : "-";
        },

        calcularIdade(data) {
            return this.formatarIdade(data);
        },

        getUnidadeSolicitanteNome(item) {
            if (!item) return "-";
            if (item.unidadeSolicitanteNome && item.unidadeSolicitanteNome !== "-") {
                return item.unidadeSolicitanteNome;
            }
            let u = item.unidadeSolicitante || item.unidade_solicitante;
            if (u && (u.UNIDADE_NOME || u.unidade_nome)) {
                return u.UNIDADE_NOME || u.unidade_nome;
            }
            let id = item.UNIDADE_ID_SOLICITANTE || item.unidade_id_solicitante;
            if (id && this.unidades && this.unidades.length) {
                let found = this.unidades.find(x => Number(x.UNIDADE_ID) === Number(id));
                if (found) return found.UNIDADE_NOME || found.unidade_nome;
            }
            return "-";
        },

        getUnidadeDestinoNome(item) {
            if (!item) return "-";
            if (item.unidadeDestinoNome && item.unidadeDestinoNome !== "-") {
                return item.unidadeDestinoNome;
            }
            let u = item.unidadeDestino || item.unidade_destino;
            if (u && (u.UNIDADE_NOME || u.unidade_nome)) {
                return u.UNIDADE_NOME || u.unidade_nome;
            }
            let id = item.UNIDADE_ID_DESTINO || item.unidade_id_destino;
            if (id && this.unidades && this.unidades.length) {
                let found = this.unidades.find(x => Number(x.UNIDADE_ID) === Number(id));
                if (found) return found.UNIDADE_NOME || found.unidade_nome;
            }
            return "-";
        },

        getSituacaoAtualId(item) {
            if (!item) return null;
            let s = item.situacaoAtual || item.situacao_atual;
            return s ? s.TG_SITUACAO_ID : item.TG_SITUACAO_ID;
        },

        isSituacaoAberto(situacaoId) {
            return Number(situacaoId) === SituacaoChamadoEnum.ABERTO;
        },

        getNomeUsuarioRegistro(sit) {
            let usuario = sit && (sit.usuario || sit.USUARIO);
            return usuario && usuario.USUARIO_NOME ? usuario.USUARIO_NOME : "-";
        },

        rotuloUsuarioSituacao(situacaoId) {
            switch (Number(situacaoId)) {
                case SituacaoChamadoEnum.ABERTO: return "Aberto por";
                case SituacaoChamadoEnum.EM_ANALISE: return "Recebido para análise por";
                case SituacaoChamadoEnum.EM_FILA: return "Encaminhado para fila por";
                case SituacaoChamadoEnum.EM_ATENDIMENTO: return "Atendimento iniciado por";
                case SituacaoChamadoEnum.CONCLUIDO: return "Concluído por";
                case SituacaoChamadoEnum.CANCELADO: return "Cancelado por";
                case SituacaoChamadoEnum.CANCELAMENTO_SOLICITADO: return "Cancelamento solicitado por";
                default: return "Registrado por";
            }
        },

        getDetalheAcompanhamento(situacaoId) {
            switch (Number(situacaoId)) {
                case SituacaoChamadoEnum.ABERTO:
                    return "Chamado feito e salvo pela unidade, mas não validado pelo Regulador Cia.";
                case SituacaoChamadoEnum.EM_ANALISE:
                    return "Chamado recebido e sendo analisado pelo Regulador Cia.";
                case SituacaoChamadoEnum.EM_FILA:
                    return "Chamado vinculado à equipe assistencial e aguardando recebimento.";
                case SituacaoChamadoEnum.EM_ATENDIMENTO:
                    return "Equipe assistencial do veículo iniciou os procedimentos para o deslocamento do(s) paciente(s).";
                case SituacaoChamadoEnum.CONCLUIDO:
                    return "Deslocamento finalizado sem intercorrência.";
                case SituacaoChamadoEnum.CANCELAMENTO_SOLICITADO:
                    return "Equipe assistencial solicitou o cancelamento e liberou a ambulância; aguardando confirmação do Regulador CIA.";
                case SituacaoChamadoEnum.CANCELADO:
                    return "Chamado não aprovado na análise do Regulador Cia ou que teve alguma intercorrência que impossibilitou a conclusão satisfatória do chamado.";
                default:
                    return "";
            }
        },

        getSituacaoTextColor(situacaoId) {
            return obterCorTextoSituacao(situacaoId);
        }
    }
}
</script>

<style scoped>
.border {
    border: 1px solid #e0e0e0;
}
</style>
