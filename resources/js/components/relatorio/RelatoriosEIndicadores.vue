<template>
    <div>
        
        <v-card>
            <v-toolbar class="elevation-1">
                <v-icon class="mr-1">mdi-printer</v-icon>
                <v-toolbar-title>Relatórios e Indicadores</v-toolbar-title>
                <v-spacer></v-spacer>
            </v-toolbar>
            <tratar-erro-ajax id="msgRelatoriosEIndicadores"></tratar-erro-ajax>
            <div id="msgRelatoriosEIndicadoresDebug"></div>
            <v-card-text>
                <v-row>
                    <v-col cols="12" md="3">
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
                                    readonly outlined dense clearable
                                    :error-messages="errors.dataInicial || errors.dataFinal"
                                    v-bind="attrs"
                                    v-on="on"
                                    @click:clear="periodo = []">
                                </v-text-field>
                            </template>
                            <v-date-picker
                                v-model="periodo"
                                range
                                locale="pt-br"
                                @change="menuPeriodo = false">
                            </v-date-picker>
                        </v-menu>
                    </v-col>
                    <v-col cols="12" md="3">
                        <div class="text-caption mb-1">Situação</div>
                        <v-btn-toggle
                            v-model="errors.CHAMADO_SITUACAO_ID"
                            color="primary"
                            mandatory
                            dense
                            >
                            <v-btn
                                v-for="item in situacoes"
                                :key="item.id"
                                :value="item.id"
                                type="button">
                                {{ item.text }}
                            </v-btn>
                        </v-btn-toggle>
                    </v-col>
                    <v-col cols="12" md="6">
                        <div class="text-caption mb-1">Prioridade</div>
                        <v-btn-toggle v-model="TG_PRIORIDADE_ID" dense>
                            <v-btn
                                v-for="item in prioridadesLista"
                                :key="item.COLUNA_ID"
                                :value="item.COLUNA_ID"
                                :color="TG_PRIORIDADE_ID === item.COLUNA_ID ? item.cor : undefined"
                                :class="{ 'white--text': TG_PRIORIDADE_ID === item.COLUNA_ID && item.cor !== 'yellow' }"
                                type="button">
                                <v-icon v-if="TG_PRIORIDADE_ID !== item.COLUNA_ID" :color="item.cor" x-small left>
                                    mdi-circle
                                </v-icon>
                                {{ item.DESCRICAO }}
                            </v-btn>
                        </v-btn-toggle>
                    </v-col>
                </v-row>
                <v-row>
                    <v-col cols="12" md="6">
                        <v-select 
                            label="Unidade Solicitante" 
                            :items="unidadesSolicitantesAtivas"
                            item-value="UNIDADE_ID" 
                            item-text="UNIDADE_NOME"
                            v-model="errors.UNIDADE_ID_SOLICITANTE"
                        >
                        </v-select>
                    </v-col>                
                    <v-col cols="12" md="3">
                        <v-select 
                            label="Unidade Destino" 
                            :items="unidadesDestinoAtivas"
                            item-value="UNIDADE_ID" 
                            item-text="UNIDADE_NOME"
                            v-model="errors.UNIDADE_ID_DESTINO"
                        >
                        </v-select>
                    </v-col>                
                    <v-col cols="12" md="3">
                        <v-select label="Diagnóstico" :items="diagnosticosLista"
                            item-value="DIAGNOSTICO_ID" item-text="DIAGNOSTICO_DESCRICAO"
                            v-model="errors.DIAGNOSTICO_ID">
                        </v-select>
                    </v-col>                
                </v-row>
                <v-row>
                    <v-col cols="12" md="6">
                        <v-select label="Procedimento" :items="procedimentosLista"
                            item-value="PROCEDIMENTO_ID" item-text="PROCEDIMENTO_DESCRICAO"
                            v-model="errors.PROCEDIMENTO_ID">
                        </v-select>
                    </v-col>                
                    <v-col cols="12" md="3">
                        <div class="text-caption mb-1">Paciente em vulnerabilidade</div>
                        <v-btn-toggle
                            v-model="errors.PACIENTE_VULNERABILIDADE_SOCIAL"
                            color="primary"
                            mandatory
                            dense>
                            <v-btn
                                v-for="item in pacientesVulnerabilidades"
                                :key="item.id"
                                :value="item.id"
                                type="button">
                                {{ item.text }}
                            </v-btn>
                        </v-btn-toggle>
                    </v-col>
                    <v-col cols="12" md="3">
                        <v-select 
                            label="Veículos" 
                            :items="veiculosLista"
                            item-value="VEICULO_ID" 
                            item-text="VEICULO_IDENTIFICACAO"
                            v-model="errors.VEICULO_ID"
                        >
                        </v-select>
                    </v-col>                
                </v-row>
                <v-row>
                    <v-col cols="12">
                        <v-radio-group
                            v-model="formatoSaidaSelecionado"
                            class="mt-0 pt-0"
                            row dense hide-details="auto"
                            name="formatoRelatorio"
                            :error="!!errors.formatoRelatorio"
                            :error-messages="errors.formatoRelatorio"
                            label="Formato Saída:">
                            <v-radio label="PDF" value="pdf"></v-radio>
                            <v-radio label="XLSX" value="xlsx"></v-radio>
                        </v-radio-group>
                    </v-col>
                </v-row>
                <v-row v-show="false">
                    <v-text-field
                        label="Nome do Relatório"
                        type="text"
                        name="relatorioNome"
                        :error="errors.relatorioNome"
                        :error-messages="errors.relatorioNome"
                        v-model = "relatorioSaidaSelecionado"
                    ></v-text-field>
                </v-row>
            </v-card-text>
            <v-divider></v-divider>
            <v-card-actions>
                <v-spacer></v-spacer>
                <v-btn color="primary" tile outlined :loading="carregando" @click="filtrar(1)">
                    Filtrar
                </v-btn>
                <v-btn color="primary" tile outlined @click="limparFiltros">
                    Limpar Filtros
                </v-btn>
                <v-btn color="primary" tile outlined :loading="exportando" @click="exportar">
                    Exportar
                </v-btn>
            </v-card-actions>
        </v-card>
        <v-card class="mp4">
            <v-card-title class="subtitle-1 font-weight-bold">
                Resultados ({{ pagination.total }} chamados encontrados)
            </v-card-title>

            <v-data-table
                :headers="colunas"
                :items="chamados"
                item-key="CHAMADO_ID"
                :items-per-page="-1"
                hide-default-footer
                dense
                no-data-text="Nenhum chamado encontrado">

                <template v-slot:item.CHAMADO_ID="{ item }">
                    #{{ item.CHAMADO_ID }}
                </template>

                <template v-slot:item.CHAMADO_DATA="{ item }">
                    {{ formatarDataHora(item.CHAMADO_DATA) }}
                </template>

                <template v-slot:item.chamadoSituacao.TG_SITUACAO_ID="{ item }">
                    <v-chip v-if="item.chamadoSituacao" small label
                        :color="`${coresSituacao[item.chamadoSituacao.TG_SITUACAO_ID] || 'grey'} lighten-4`"
                        :text-color="`${coresSituacao[item.chamadoSituacao.TG_SITUACAO_ID] || 'grey'} darken-4`">
                        {{ item.chamadoSituacao.situacao && item.chamadoSituacao.situacao.DESCRICAO }}
                    </v-chip>
                </template>

                <template v-slot:item.chamadoPrioridade.COLUNA_ID="{ item }">
                    <v-chip small label
                        :color="`${coresPrioridade[item.chamadoPrioridade.COLUNA_ID] || 'grey'} lighten-4`">
                        <v-icon x-small left :color="coresPrioridade[item.chamadoPrioridade.COLUNA_ID]">mdi-circle</v-icon>
                        {{ item.chamadoPrioridade.DESCRICAO }}
                    </v-chip>
                </template>

                <template v-slot:item.chamadoDiagnostico.DIAGNOSTICO_ID="{ item }">
                    {{ item.chamadoDiagnostico.diagnostico.DIAGNOSTICO_DESCRICAO }}
                </template>

                <template v-slot:item.chamadoProcedimento.PROCEDIMENTO_ID="{ item }">
                    {{ item.chamadoProcedimento && item.chamadoProcedimento.procedimento.PROCEDIMENTO_DESCRICAO }}
                </template>

                <template v-slot:item.paciente.PACIENTE_VULNERABILIDADE_SOCIAL="{ item }">
                    <v-chip small label :color="item.paciente.PACIENTE_VULNERABILIDADE_SOCIAL === 1 ? 'red lighten-4' : 'grey lighten-3'">
                        {{ item.paciente.PACIENTE_VULNERABILIDADE_SOCIAL }}
                    </v-chip>
                </template>

                <template v-slot:item.acoes="{ item }">
                    <div class="text-no-wrap">
                        <v-btn icon small title="Visualizar" @click="visualizar(item)">
                            <v-icon small>mdi-eye-outline</v-icon>
                        </v-btn>
                        <v-btn icon small title="Baixar" @click="baixar(item)">
                            <v-icon small>mdi-download</v-icon>
                        </v-btn>
                        <v-btn icon small title="Editar" @click="editar(item)">
                            <v-icon small>mdi-pencil-outline</v-icon>
                        </v-btn>
                    </div>
                </template>
            </v-data-table>

            <v-pagination
                v-if="pagination.last_page > 1"
                v-model="pagination.current_page"
                :length="pagination.last_page"
                total-visible="10"
                class="py-3"
                @input="onPageChange">
            </v-pagination>
        </v-card>
         
    </div>
</template>

<script>
import TratarErroAjax from "../assets/TratarErroAjax";
import {mapGetters} from 'vuex';
const filtrosIniciais = () => ({
    periodo: [],
    CHAMADO_SITUACAO_ID: null,
    TG_PRIORIDADE_ID: null,
    UNIDADE_ID_SOLICITANTE: null,
    UNIDADE_ID_DESTINO: null,
    DIAGNOSTICO_ID: null,
    PROCEDIMENTO_ID: null,
    PACIENTE_VULNERABILIDADE_SOCIAL: 'Todos',
    VEICULO_ID: null,
});
export default {
    name: "RelatoriosEIndicadores",
    components: {TratarErroAjax},
    props: {
        errors: { required: false },
        unidades: { type: [Array, Object], default: () => [] },
        diagnosticos: { type: [Array, Object], default: () => [] },
        procedimentos: { type: [Array, Object], default: () => [] },
        veiculos: { type: [Array, Object], default: () => [] },
        prioridades: { type: [Array, Object], default: () => [] },
    },
    mounted() {
        // console.log(this.errors);
    },
    data() {
        return {
            chamados:[],
            formatosSaida: [
                {id: 'pdf', text: 'PDF'},
                {id: 'xlsx', text: 'Excel'},
                {id: 'docx', text: 'Word'},
                {id: 'pptx', text: 'Power Point'},
            ],
            periodo: [],
            eventosSelecionados: [],
            dataDemanda: 0,
            formatoSaidaSelecionado: 'pdf',
            relatorioSaidaSelecionado: 'RelatoriosEIndicadores',
            TG_PRIORIDADE_ID: null,
            pacientesVulnerabilidades:[
                {id: null, text:'Todos'},
                {id: 1, text:'Sim'},
                {id: 0, text:'Não'},
            ],
            situacoes:[
                {id: '1', text:'Em análise'},
                {id: '2', text:'Em atendimento'},
            ],
            menuPeriodo: false,
            carregando: false,
            exportando: false, 
            pagination: { current_page: 1, last_page: 1, total: 0 },
            colunas: [
                { text: 'ID / Chamado', value: 'CHAMADO_ID' },
                { text: 'Data / Hora', value: 'CHAMADO_DATA' },
                { text: 'Situação', value: 'chamadoSituacao.TG_SITUACAO_ID' },
                { text: 'Prioridade', value: 'chamadoPrioridade.COLUNA_ID' },
                { text: 'Unidade Solicitante', value: 'unidadeSolicitante.UNIDADE_NOME' },
                { text: 'Unidade Destino', value: 'unidadeDestino.UNIDADE_NOME' },
                { text: 'Diagnóstico', value: 'chamadoDiagnostico.diagnostico.DIAGNOSTICO_DESCRICAO' },
                { text: 'Procedimento', value: 'chamadoProcecimento.procedimento.PROCEDIMENTO_DESCRICAO' },
                { text: 'Vulnerabilidade', value: 'paciente.PACIENTE_VULNERABILIDADE_SOCIAL' },
                { text: 'Veículo', value: 'equipe.veiculo.VEICULO_IDENTIFICACAO' },
                { text: 'Ações', value: 'acoes', sortable: false },
            ],
            coresSituacao: {
                'Em atendimento': 'blue'
                , 'Em análise': 'orange'
                , 'Concluído': 'green'
                , 'Em fila': 'purple'
                , 'Aberto': 'grey',
            },
            coresPrioridade: {
                1: 'red', 2: 'orange', 3: 'amber', 4: 'green', 5: 'blue',
            },            
            // coresPrioridade: {
            //     Vermelho: 'red', Laranja: 'orange', Amarelo: 'amber', Verde: 'green', Azul: 'blue',
            // },            
        }
    },
    computed: {
        ...mapGetters({
            baseUrl: 'getBaseUrl'
        }),
        // chamados() {
        //     return this.$store.getters['ChamadoViewModule/getChamados'] || [];
        // },
        unidadesSolicitantesAtivas() {

            const lista = Object.values(this.unidades?.data ?? this.unidades ?? {});

            return lista.filter(u =>
                u && Number(u.UNIDADE_ATIVO) === 1 && Number(u.UNIDADE_SOLICITANTE) === 1
            );
        },

        unidadesDestinoAtivas() {

            const lista = Object.values(this.unidades?.data ?? this.unidades ?? {});

            return lista.filter(u =>
                u && Number(u.UNIDADE_ATIVO) === 1 && Number(u.UNIDADE_SOLICITANTE) === 0
            );
        },

        diagnosticosLista() {

            const lista = Object.values(this.diagnosticos?.data ?? this.diagnosticos ?? {});

            return lista.filter(u =>
                u && Number(u.DIAGNOSTICO_ATIVO) === 1
            );
        },
        procedimentosLista() {

            const lista = Object.values(this.procedimentos?.data ?? this.procedimentos ?? {});

            return lista.filter(u =>
                u && Number(u.PROCEDIMENTO_ATIVO) === 1
            );
        },
        veiculosLista() {

            const lista = Object.values(this.veiculos?.data ?? this.veiculos ?? {});

            return lista.filter(u =>
                u && Number(u.VEICULO_ATIVO) === 1
            );
        },
        periodoTexto() {
            return [...this.periodo]
                .sort()
                .map(d => d.split('-').reverse().join('/'))
                .join(' a ');
        },
        prioridadesLista() {
            return Object.values(this.prioridades?.data ?? this.prioridades ?? {});
        },        
    },
    created() {
        this.limparCampos();
    },
    methods:{
        formatarDataHora(valor) {
            if (!valor) return '-';
            const [data, hora = ''] = valor.replace('T', ' ').split(' ');
            return `${data.split('-').reverse().join('/')} - ${hora.slice(0, 5)}`;
        },            
        onPageChange(pagina) {
            this.filtrar(pagina);   // estava this.errors(pagina)
        },
        exportar() {
            this.exportando = true;
            const formato = this.formatoSaidaSelecionado;

            axios.post(`${this.baseUrl}/relatorio/exportar`,
                { ...this.errors, periodo: this.periodo, TG_PRIORIDADE_ID: this.TG_PRIORIDADE_ID, formato },
                { responseType: 'blob' })
                .then(({ data }) => {
                    const link = document.createElement('a');
                    link.href = URL.createObjectURL(data);
                    link.download = `chamados.${formato}`;
                    link.click();
                    URL.revokeObjectURL(link.href);
                })
                .catch(e => console.error(e))
                .finally(() => this.exportando = false);
        },            
        limparCampos() {
            Object.entries(filtrosIniciais()).forEach(([campo, valor]) => {
                this.$set(this.errors, campo, valor);
            });
        },
        filtrar(pagina = 1) {
            this.carregando = true;

            axios.post(`${this.baseUrl}/relatorio/chamadosListar?page=${pagina}`, {
                ...this.errors,
                CHAMADO_DATA_PERIODO: this.periodo,
                TG_PRIORIDADE_ID: this.TG_PRIORIDADE_ID,
            })
            .then(({ data }) => {
                console.log('resposta:', data);   // para conferir o formato
                this.chamados = data.data;
                this.pagination = data;
            })
            .catch(e => console.error(e.response || e))
            .finally(() => this.carregando = false);
        },
        limparFiltros() {

            this.limparCampos();
            this.chamados = [];
            this.pagination = { current_page: 1, last_page: 1, total: 0 };
            this.$store.commit('ChamadoViewModule/setChamados', []);
            this.pagination = { current_page: 1, last_page: 1, total: 0 };
            this.periodo = [];
            this.TG_PRIORIDADE_ID = null;
            this.unidadeSolicitante = null;
            this.unidadeDestino = null;
            this.diagnostico = null;
            this.procedimento = null;
            this.veiculo = null;
            this.errors.CHAMADO_SITUACAO_ID = null;
        },
    },
}
</script>

<style scoped>
.chamado-card {
    border-left: 4px solid #546e7a !important;
}

.chamado-desativada {
    border-left-color: #bdbdbd !important;
    background-color: #fafafa;
    opacity: 0.85;
}

.chamado-numero {
    font-size: 1.15rem;
    font-weight: 700;
    color: #263238;
}

</style>