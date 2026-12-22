<template>
    <div>
        <v-card>
            <v-toolbar class="elevation-1">
                <v-icon class="mr-1">mdi-printer</v-icon>
                <v-toolbar-title>Relatórios e Indicadores</v-toolbar-title>
                <v-spacer></v-spacer>
            </v-toolbar>

            <v-card-text>
                <div class="subtitle-2 mb-3">
                    <v-icon small class="mr-1">mdi-tune-variant</v-icon>
                    Filtros de Pesquisa
                </div>
                <v-row dense>
                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Período</div>
                        <v-menu
                            v-model="menuPeriodo"
                            :close-on-content-click="false"
                            offset-y
                            min-width="auto">
                            <template v-slot:activator="{ on, attrs }">
                                <v-text-field
                                    :value="periodoTexto"
                                    placeholder="Selecione o período"
                                    prepend-inner-icon="mdi-calendar"
                                    readonly outlined dense clearable hide-details
                                    v-bind="attrs"
                                    v-on="on"
                                    @click:clear="filtros.periodo = []">
                                </v-text-field>
                            </template>
                            <v-date-picker
                                v-model="filtros.periodo"
                                range
                                no-title
                                locale="pt-br">
                                <span class="text-caption grey--text">
                                    {{ filtros.periodo.length < 2 ? 'Selecione a data inicial e a final' : periodoTexto }}
                                </span>
                                <v-spacer></v-spacer>
                                <v-btn text color="primary" :disabled="filtros.periodo.length < 2" @click="menuPeriodo = false">OK</v-btn>
                            </v-date-picker>
                        </v-menu>
                    </v-col>
                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Situação</div>
                        <v-select
                            v-model="filtros.SITUACOES"
                            :items="situacoesLista"
                            item-value="COLUNA_ID"
                            item-text="DESCRICAO"
                            placeholder="Todas"
                            multiple outlined dense clearable hide-details>
                            <template v-slot:selection="{ item, index }">
                                <v-chip v-if="index < 2" x-small label class="mr-1">{{ item.DESCRICAO }}</v-chip>
                                <span v-else-if="index === 2" class="text-caption grey--text">
                                    +{{ filtros.SITUACOES.length - 2 }}
                                </span>
                            </template>
                        </v-select>
                    </v-col>
                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Prioridade</div>
                        <v-select
                            v-model="filtros.PRIORIDADES"
                            :items="prioridadesLista"
                            item-value="COLUNA_ID"
                            item-text="DESCRICAO"
                            placeholder="Todas"
                            multiple outlined dense clearable hide-details>
                            <!-- O slot item substitui o v-list-item inteiro: repassar attrs/on para o clique funcionar. -->
                            <template v-slot:item="{ item, attrs, on }">
                                <v-list-item v-bind="attrs" v-on="on" dense>
                                    <v-list-item-action class="my-0 mr-3">
                                        <v-icon :color="attrs.inputValue ? 'primary' : undefined">
                                            {{ attrs.inputValue ? 'mdi-checkbox-marked' : 'mdi-checkbox-blank-outline' }}
                                        </v-icon>
                                    </v-list-item-action>
                                    <v-list-item-content>
                                        <v-list-item-title>
                                            <v-icon x-small :color="item.cor" class="mr-1">mdi-circle</v-icon>
                                            {{ item.DESCRICAO }}
                                        </v-list-item-title>
                                    </v-list-item-content>
                                </v-list-item>
                            </template>
                            <template v-slot:selection="{ item }">
                                <v-chip x-small label class="mr-1" :color="`${coresPrioridade[item.COLUNA_ID] || 'grey'} lighten-4`">
                                    <v-icon x-small left :color="coresPrioridade[item.COLUNA_ID]">mdi-circle</v-icon>
                                    {{ item.DESCRICAO }}
                                </v-chip>
                            </template>
                        </v-select>
                    </v-col>

                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Unidade Solicitante</div>
                        <v-autocomplete
                            :items="unidadesLista"
                            item-value="UNIDADE_ID"
                            item-text="ROTULO"
                            v-model="filtros.UNIDADE_ID_SOLICITANTE"
                            placeholder="Todas"
                            outlined dense clearable hide-details>
                        </v-autocomplete>
                    </v-col>
                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Unidade Destino</div>
                        <v-autocomplete
                            :items="unidadesLista"
                            item-value="UNIDADE_ID"
                            item-text="ROTULO"
                            v-model="filtros.UNIDADE_ID_DESTINO"
                            placeholder="Todas"
                            outlined dense clearable hide-details>
                        </v-autocomplete>
                    </v-col>
                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Diagnóstico</div>
                        <v-autocomplete
                            :items="diagnosticosLista"
                            item-value="DIAGNOSTICO_ID"
                            item-text="ROTULO"
                            v-model="filtros.DIAGNOSTICO_ID"
                            placeholder="CID-10 / Descrição"
                            prepend-inner-icon="mdi-magnify"
                            outlined dense clearable hide-details>
                        </v-autocomplete>
                    </v-col>

                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Procedimento</div>
                        <v-autocomplete
                            :items="procedimentosLista"
                            item-value="PROCEDIMENTO_ID"
                            item-text="ROTULO"
                            v-model="filtros.PROCEDIMENTO_ID"
                            placeholder="Todos"
                            outlined dense clearable hide-details>
                        </v-autocomplete>
                    </v-col>
                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Paciente em vulnerabilidade</div>
                        <v-btn-toggle
                            v-model="filtros.PACIENTE_VULNERABILIDADE_SOCIAL"
                            class="toggle-campo"
                            color="primary"
                            mandatory>
                            <v-btn
                                v-for="item in vulnerabilidades"
                                :key="item.text"
                                :value="item.id"
                                height="40"
                                type="button">
                                {{ item.text }}
                            </v-btn>
                        </v-btn-toggle>
                    </v-col>
                    <v-col cols="12" md="4">
                        <div class="text-caption mb-1">Veículo</div>
                        <v-autocomplete
                            :items="veiculosLista"
                            item-value="VEICULO_ID"
                            item-text="ROTULO"
                            v-model="filtros.VEICULO_ID"
                            placeholder="Todos"
                            outlined dense clearable hide-details>
                        </v-autocomplete>
                    </v-col>
                </v-row>
                <v-alert v-if="mensagemErro" type="error" dense outlined dismissible class="mt-3 mb-0" @input="mensagemErro = ''">
                    {{ mensagemErro }}
                </v-alert>
            </v-card-text>
            <v-divider></v-divider>
            <v-card-actions>
                <v-spacer></v-spacer>
                <v-btn color="primary" tile @click="filtrar(1)" :loading="carregando">
                    <v-icon left small>mdi-filter</v-icon>
                    Filtrar
                </v-btn>
                <v-btn color="primary" tile outlined @click="limparFiltros">
                    Limpar Filtros
                </v-btn>
                <v-btn color="success" tile outlined :loading="exportando" @click="exportar">
                    <v-icon left small>mdi-microsoft-excel</v-icon>
                    Exportar Excel
                </v-btn>
            </v-card-actions>
        </v-card>

        <!-- Top 5 -->
        <v-row v-if="pesquisado" class="mt-2">
            <v-col v-for="card in cardsIndicadores" :key="card.chave" cols="12" md="6">
                <v-card class="fill-height">
                    <v-card-title class="subtitle-1 font-weight-bold">
                        <v-icon class="mr-2" small>{{ card.icone }}</v-icon>
                        {{ card.titulo }}
                    </v-card-title>
                    <v-card-text>
                        <v-progress-linear v-if="carregandoIndicadores" indeterminate color="primary"></v-progress-linear>
                        <div v-else-if="!indicadores[card.chave].length" class="text-center grey--text py-4">
                            Sem dados no período
                        </div>
                        <div v-else>
                            <div v-for="(item, i) in indicadores[card.chave]" :key="card.chave + i" class="mb-2">
                                <div class="d-flex justify-space-between text-body-2">
                                    <span class="text-truncate pr-2" :title="item.DESCRICAO">
                                        <strong>{{ i + 1 }}.</strong> {{ item.DESCRICAO || 'Não informado' }}
                                    </span>
                                    <strong>{{ item.TOTAL }}</strong>
                                </div>
                                <v-progress-linear
                                    :value="percentual(card.chave, item.TOTAL)"
                                    :color="card.cor"
                                    height="8"
                                    rounded>
                                </v-progress-linear>
                            </div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-card class="mt-2">
            <v-card-title class="subtitle-1 font-weight-bold">
                Resultados
                <span v-if="pesquisado && !carregando" class="ml-1">
                    ({{ pagination.total }} chamado{{ pagination.total !== 1 ? 's' : '' }} encontrado{{ pagination.total !== 1 ? 's' : '' }})
                </span>
            </v-card-title>

            <v-progress-linear v-if="carregando" indeterminate color="primary"></v-progress-linear>
            <v-simple-table dense class="tabela-resultados">
                <thead>
                    <tr>
                        <th v-for="coluna in colunas" :key="coluna" class="text-left text-no-wrap">{{ coluna }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!chamados.length">
                        <td :colspan="colunas.length" class="text-center grey--text">
                            {{ carregando ? 'Carregando...' : 'Nenhum chamado encontrado' }}
                        </td>
                    </tr>
                    <tr v-for="item in chamados" :key="item.CHAMADO_ID">
                        <td class="text-no-wrap">#{{ item.CHAMADO_ID }}</td>
                        <td class="text-no-wrap">{{ formatarDataHora(item.CHAMADO_DATA) }}</td>
                        <td>
                            <v-chip v-if="item.chamadoSituacao" x-small label
                                :color="`${coresSituacao[item.chamadoSituacao.TG_SITUACAO_ID] || 'grey'} lighten-4`"
                                :text-color="`${coresSituacao[item.chamadoSituacao.TG_SITUACAO_ID] || 'grey'} darken-4`">
                                {{ item.chamadoSituacao.situacao && item.chamadoSituacao.situacao.DESCRICAO }}
                            </v-chip>
                        </td>
                        <td>
                            <v-chip v-if="item.chamadoPrioridade" x-small label
                                :color="`${coresPrioridade[item.chamadoPrioridade.COLUNA_ID] || 'grey'} lighten-4`">
                                <v-icon x-small left :color="coresPrioridade[item.chamadoPrioridade.COLUNA_ID]">mdi-circle</v-icon>
                                {{ item.chamadoPrioridade.DESCRICAO }}
                            </v-chip>
                        </td>
                        <td>{{ item.unidadeSolicitante ? item.unidadeSolicitante.UNIDADE_NOME : '-' }}</td>
                        <td>{{ item.unidadeDestino ? item.unidadeDestino.UNIDADE_NOME : '-' }}</td>
                        <td>
                            {{ item.chamadoDiagnostico && item.chamadoDiagnostico.diagnostico
                                ? item.chamadoDiagnostico.diagnostico.DIAGNOSTICO_DESCRICAO : '-' }}
                        </td>
                        <td>
                            {{ item.chamadoProcedimento && item.chamadoProcedimento.procedimento
                                ? item.chamadoProcedimento.procedimento.PROCEDIMENTO_DESCRICAO : '-' }}
                        </td>
                        <td>
                            <v-chip v-if="item.paciente" x-small label
                                :color="item.paciente.PACIENTE_VULNERABILIDADE_SOCIAL ? 'red lighten-4' : 'grey lighten-3'">
                                {{ item.paciente.PACIENTE_VULNERABILIDADE_SOCIAL ? 'Sim' : 'Não' }}
                            </v-chip>
                        </td>
                        <td class="text-no-wrap">
                            {{ item.chamadoEquipe && item.chamadoEquipe.equipe && item.chamadoEquipe.equipe.veiculo
                                ? item.chamadoEquipe.equipe.veiculo.VEICULO_IDENTIFICACAO : '-' }}
                        </td>
                    </tr>
                </tbody>
            </v-simple-table>

            <v-card-actions>
                <v-row>
                    <v-col>
                        <v-pagination v-show="pagination.total" v-model="pagination.current_page"
                            :length="pagination.last_page" total-visible="10" @input="filtrar"></v-pagination>
                    </v-col>
                </v-row>
            </v-card-actions>

            <v-divider></v-divider>

            <v-card-actions class="text-center">
                <v-row>
                    <v-col>
                        <v-chip>
                            {{ pagination.total }} registro{{ pagination.total !== 1 ? "s" : "" }}
                        </v-chip>
                    </v-col>
                </v-row>
            </v-card-actions>
        </v-card>
    </div>
</template>

<script>
import {mapGetters} from 'vuex';

const filtrosIniciais = () => ({
    periodo: [],
    SITUACOES: [],
    PRIORIDADES: [],
    UNIDADE_ID_SOLICITANTE: null,
    UNIDADE_ID_DESTINO: null,
    DIAGNOSTICO_ID: null,
    PROCEDIMENTO_ID: null,
    PACIENTE_VULNERABILIDADE_SOCIAL: 'todos',
    VEICULO_ID: null,
});

const indicadoresIniciais = () => ({
    procedimentos: [],
    unidadesSolicitantes: [],
    unidadesDestino: [],
    veiculos: [],
});

const paginacaoInicial = () => ({ current_page: 1, last_page: 1, total: 0, from: 0, to: 0 });

const lista = valor => Object.values(valor?.data ?? valor ?? {});

// Acrescenta o campo ROTULO (nome + " (inativo)" quando for o caso) para os selects.
const comRotulo = (valor, campoNome, campoAtivo) => lista(valor)
    .filter(Boolean)
    .map(item => ({
        ...item,
        ROTULO: item[campoNome] + (Number(item[campoAtivo]) === 1 ? '' : ' (inativo)'),
    }));

export default {
    name: "RelatoriosEIndicadores",
    props: {
        unidades: { type: [Array, Object], default: () => [] },
        diagnosticos: { type: [Array, Object], default: () => [] },
        procedimentos: { type: [Array, Object], default: () => [] },
        veiculos: { type: [Array, Object], default: () => [] },
        prioridades: { type: [Array, Object], default: () => [] },
        situacoes: { type: [Array, Object], default: () => [] },
    },
    data() {
        return {
            filtros: filtrosIniciais(),
            chamados: [],
            indicadores: indicadoresIniciais(),
            pagination: paginacaoInicial(),
            menuPeriodo: false,
            carregando: false,
            carregandoIndicadores: false,
            exportando: false,
            pesquisado: false,
            mensagemErro: '',
            vulnerabilidades: [
                // Strings: no v-btn-toggle um value nulo vira o índice do botão.
                { id: 'todos', text: 'Todos' },
                { id: '1', text: 'Sim' },
                { id: '0', text: 'Não' },
            ],
            cardsIndicadores: [
                { chave: 'procedimentos', titulo: 'Top 5 procedimentos mais solicitados', icone: 'mdi-medical-bag', cor: 'primary' },
                { chave: 'unidadesSolicitantes', titulo: 'Top 5 unidades solicitantes com maior quantidade de chamados', icone: 'mdi-hospital-marker', cor: 'deep-purple' },
                { chave: 'unidadesDestino', titulo: 'Top 5 unidades destino mais utilizadas', icone: 'mdi-hospital-building', cor: 'teal' },
                { chave: 'veiculos', titulo: 'Top 5 veículos com mais chamados', icone: 'mdi-ambulance', cor: 'orange darken-2' },
            ],
            colunas: [
                'ID / Chamado', 'Data / Hora', 'Situação', 'Prioridade', 'Unidade Solicitante',
                'Unidade Destino', 'Diagnóstico', 'Procedimento', 'Vulnerabilidade', 'Veículo',
            ],
            // Chave: TG_SITUACAO_ID (SituacaoChamadoEnum)
            coresSituacao: {
                1: 'grey', 2: 'orange', 3: 'blue', 4: 'green', 5: 'red', 6: 'purple', 7: 'red',
            },
            coresPrioridade: {
                1: 'red', 2: 'orange', 3: 'amber', 4: 'green', 5: 'blue',
            },
        }
    },
    computed: {
        ...mapGetters({
            baseUrl: 'getBaseUrl'
        }),
        // Listas completas (incluindo inativos, pois o relatório cobre o histórico).
        unidadesLista() {
            return comRotulo(this.unidades, 'UNIDADE_NOME', 'UNIDADE_ATIVO');
        },
        diagnosticosLista() {
            return comRotulo(this.diagnosticos, 'DIAGNOSTICO_DESCRICAO', 'DIAGNOSTICO_ATIVO');
        },
        procedimentosLista() {
            return comRotulo(this.procedimentos, 'PROCEDIMENTO_DESCRICAO', 'PROCEDIMENTO_ATIVO');
        },
        veiculosLista() {
            return comRotulo(this.veiculos, 'VEICULO_IDENTIFICACAO', 'VEICULO_ATIVO');
        },
        prioridadesLista() {
            return lista(this.prioridades);
        },
        situacoesLista() {
            return lista(this.situacoes);
        },
        periodoTexto() {
            return [...(this.filtros.periodo || [])]
                .sort()
                .map(d => d.split('-').reverse().join('/'))
                .join(' a ');
        },
        parametros() {
            return { ...this.filtros };
        },
    },
    watch: {
        // Fechou o calendário com uma data só: considera o período daquele dia.
        menuPeriodo(aberto) {
            if (!aberto && this.filtros.periodo.length === 1) {
                this.filtros.periodo = [this.filtros.periodo[0], this.filtros.periodo[0]];
            }
        },
    },
    mounted() {
        // Abre a tela já com os chamados e indicadores, sem filtros.
        this.filtrar(1);
    },
    methods: {
        percentual(chave, total) {
            const maior = Math.max(...this.indicadores[chave].map(i => Number(i.TOTAL)), 1);
            return (Number(total) / maior) * 100;
        },
        formatarDataHora(valor) {
            if (!valor) return '-';
            const [data, hora = ''] = valor.replace('T', ' ').split(' ');
            return `${data.split('-').reverse().join('/')} - ${hora.slice(0, 5)}`;
        },
        mensagemDe(e, padrao) {
            return e?.response?.data?.message || padrao;
        },
        filtrar(pagina = 1) {
            this.carregando = true;
            this.mensagemErro = '';

            axios.post(`${this.baseUrl}/relatorio/chamadosListar?page=${pagina}`, {
                ...this.parametros,
            })
                .then(({ data }) => {
                    this.chamados = data.data;
                    this.pagination = data;
                    this.pesquisado = true;
                })
                .catch(e => this.mensagemErro = this.mensagemDe(e, 'Não foi possível carregar os chamados.'))
                .finally(() => this.carregando = false);

            // Indicadores só mudam com os filtros, não com a página.
            if (pagina === 1) {
                this.carregarIndicadores();
            }
        },
        carregarIndicadores() {
            this.carregandoIndicadores = true;
            axios.post(`${this.baseUrl}/relatorio/indicadores`, this.parametros)
                .then(({ data }) => this.indicadores = { ...indicadoresIniciais(), ...data })
                .catch(e => this.mensagemErro = this.mensagemDe(e, 'Não foi possível carregar os indicadores.'))
                .finally(() => this.carregandoIndicadores = false);
        },
        exportar() {
            this.exportando = true;
            this.mensagemErro = '';

            axios.post(`${this.baseUrl}/relatorio/exportar`, this.parametros, { responseType: 'blob' })
                .then(({ data }) => {
                    const link = document.createElement('a');
                    link.href = URL.createObjectURL(data);
                    link.download = 'RelatoriosEIndicadores.xlsx';
                    link.click();
                    URL.revokeObjectURL(link.href);
                })
                .catch(async e => {
                    // O interceptor do App.vue já converte o erro (Blob JSON) em objeto;
                    // se ainda vier como Blob, lê aqui.
                    let dados = e?.response?.data;
                    if (dados instanceof Blob) {
                        try { dados = JSON.parse(await dados.text()); } catch (_) { dados = null; }
                    }
                    this.mensagemErro = dados?.message || 'Não foi possível gerar o relatório.';
                })
                .finally(() => this.exportando = false);
        },
        limparFiltros() {
            this.filtros = filtrosIniciais();
            this.mensagemErro = '';
            this.filtrar(1);
        },
    },
}
</script>

<style scoped>
/* Toggle na mesma altura dos campos outlined dense (40px), largura compacta. */
.toggle-campo .v-btn {
    min-width: 72px !important;
}

.tabela-resultados td {
    font-size: 0.8rem !important;
    padding-top: 4px !important;
    padding-bottom: 4px !important;
}
</style>
