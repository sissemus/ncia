<template>
    <div>
        <v-card>
            <v-toolbar flat class="elevation-1">
                <v-icon color="primary" class="mr-2">mdi-headset</v-icon>
                <v-toolbar-title>Equipes de Regulação</v-toolbar-title>
                <v-spacer></v-spacer>
                <v-tooltip v-if="podeEditar" bottom>
                    <template v-slot:activator="{ on, attrs }">
                        <v-btn fab small elevation="2" color="primary" dark v-bind="attrs" v-on="on" @click="nova">
                            <v-icon>mdi-plus</v-icon>
                        </v-btn>
                    </template>
                    <span>Nova equipe de regulação</span>
                </v-tooltip>
            </v-toolbar>

            <!-- Filtros -->
            <v-card-text class="pb-0">
                <v-row dense align="center">
                    <v-col cols="12" sm="4" md="2">
                        <v-text-field label="Data" type="date" prepend-inner-icon="mdi-calendar" outlined dense
                            hide-details clearable v-model="filtro.DATA"></v-text-field>
                    </v-col>
                    <v-col cols="12" sm="4" md="2">
                        <v-select label="Turno" prepend-inner-icon="mdi-weather-sunset" outlined dense hide-details
                            :items="opcoesTurno" v-model="filtro.TURNO"></v-select>
                    </v-col>
                    <v-col cols="12" sm="4" md="4">
                        <v-text-field label="Integrante" prepend-inner-icon="mdi-account-search" outlined dense
                            hide-details clearable autocomplete="off" placeholder="Nome do integrante"
                            v-model="filtro.USUARIO_NOME" @keyup.enter="pesquisar"></v-text-field>
                    </v-col>
                    <v-col cols="12" md="4" class="d-flex flex-wrap justify-end align-center">
                        <v-btn color="primary" depressed class="mr-2" @click="pesquisar">
                            <v-icon left>mdi-magnify</v-icon> Pesquisar
                        </v-btn>
                        <v-btn outlined color="grey darken-1" @click="limpar">
                            <v-icon left>mdi-eraser</v-icon> Limpar
                        </v-btn>
                    </v-col>
                </v-row>
                <v-row dense align="center" class="mt-1">
                    <v-col cols="12" sm="4" md="2">
                        <v-select label="Situação" prepend-inner-icon="mdi-filter-variant" outlined dense hide-details
                            :items="opcoesSituacao" v-model="filtro.SITUACAO"></v-select>
                    </v-col>
                    <v-col cols="12" sm="4" md="3">
                        <v-select label="Plantão" prepend-inner-icon="mdi-clock-outline" outlined dense hide-details
                            :items="opcoesPlantao" v-model="filtro.SITUACAO_PLANTAO"></v-select>
                    </v-col>
                </v-row>
            </v-card-text>

            <!-- Lista de equipes -->
            <v-card-text>
                <v-progress-linear v-if="carregando" indeterminate color="primary" class="mb-2"></v-progress-linear>

                <v-card v-for="eqp in equipes" :key="eqp.EQUIPE_REGULACAO_ID" outlined class="mb-3 equipe-card"
                    :class="{ 'equipe-desativada': !ativa(eqp) }">
                    <v-row no-gutters align="center" class="px-4 py-3">
                        <!-- Identificação, turno, período e status -->
                        <v-col cols="12" md="4" class="pr-md-4 mb-2 mb-md-0">
                            <div class="d-flex align-center flex-wrap">
                                <span class="equipe-numero mr-3">Nº {{ eqp.EQUIPE_REGULACAO_ID }}</span>
                                <v-chip small dark :color="corTurno(eqp.EQUIPE_REGULACAO_TURNO)" class="font-weight-bold mr-2">
                                    <v-icon small left>{{ iconeTurno(eqp.EQUIPE_REGULACAO_TURNO) }}</v-icon>
                                    {{ eqp.EQUIPE_REGULACAO_TURNO }}
                                </v-chip>
                            </div>
                            <div class="body-2 grey--text text--darken-2 mt-1">
                                <v-icon small class="mr-1">mdi-clock-outline</v-icon>{{ formatarPeriodo(eqp) }}
                            </div>
                            <div class="mt-1">
                                <v-chip x-small label class="mr-1 mb-1" :color="statusEquipe(eqp).cor" text-color="white">
                                    <v-icon x-small left>{{ statusEquipe(eqp).icone }}</v-icon>
                                    {{ statusEquipe(eqp).texto }}
                                </v-chip>
                            </div>
                        </v-col>

                        <!-- Integrantes (Regulador CIA / Administrador) e presença -->
                        <v-col cols="12" md="6">
                            <div v-for="itg in (eqp.integrantes || [])" :key="itg.EQUIPE_REGULACAO_USUARIO_ID"
                                class="d-flex align-center integrante">
                                <v-icon small color="grey" class="mr-2">mdi-account</v-icon>
                                <span class="body-2 font-weight-medium mr-2">
                                    {{ itg.usuario ? itg.usuario.USUARIO_NOME : '-' }}
                                </span>
                                <v-chip v-if="itg.PERFIL_ESCALA" x-small outlined class="mr-2"
                                    :color="corPerfil(itg.PERFIL_ESCALA)">
                                    {{ textoPerfil(itg.PERFIL_ESCALA) }}
                                </v-chip>
                                <v-chip x-small label :color="presenca(eqp, itg).cor" text-color="white">
                                    <v-icon x-small left>{{ presenca(eqp, itg).icone }}</v-icon>
                                    {{ presenca(eqp, itg).texto }}
                                </v-chip>
                            </div>
                            <div v-if="!(eqp.integrantes || []).length" class="caption grey--text">
                                Nenhum integrante ativo
                            </div>
                        </v-col>

                        <!-- Ações (ocultas no perfil somente consulta) -->
                        <v-col v-if="podeEditar" cols="12" md="2" class="text-md-right mt-2 mt-md-0">
                            <v-tooltip bottom>
                                <template v-slot:activator="{ on, attrs }">
                                    <v-btn icon v-bind="attrs" v-on="on" color="primary" aria-label="Repetir no próximo plantão"
                                        :loading="processandoId === eqp.EQUIPE_REGULACAO_ID && acao === 'repetir'"
                                        :disabled="processandoId !== null || !(eqp.integrantes || []).length"
                                        @click="repetir(eqp)">
                                        <v-icon>mdi-content-duplicate</v-icon>
                                    </v-btn>
                                </template>
                                <span>Repetir no próximo plantão ({{ descricaoSeguinte(eqp) }})</span>
                            </v-tooltip>
                            <template v-if="editavel(eqp)">
                                <v-tooltip bottom>
                                    <template v-slot:activator="{ on, attrs }">
                                        <v-btn icon v-bind="attrs" v-on="on" aria-label="Editar equipe"
                                            :disabled="processandoId !== null" @click="editar(eqp)">
                                            <v-icon>mdi-pencil</v-icon>
                                        </v-btn>
                                    </template>
                                    <span>Editar equipe</span>
                                </v-tooltip>
                            </template>
                            <template v-if="ativa(eqp)">
                                <v-tooltip bottom>
                                    <template v-slot:activator="{ on, attrs }">
                                        <v-btn icon v-bind="attrs" v-on="on" color="error" aria-label="Desativar equipe"
                                            :loading="processandoId === eqp.EQUIPE_REGULACAO_ID && acao === 'desativar'"
                                            :disabled="processandoId !== null" @click="desativar(eqp)">
                                            <v-icon>mdi-account-cancel</v-icon>
                                        </v-btn>
                                    </template>
                                    <span>Desativar equipe</span>
                                </v-tooltip>
                            </template>
                        </v-col>
                    </v-row>
                </v-card>

                <v-alert v-if="!carregando && !equipes.length" type="info" outlined dense class="mb-0">
                    Nenhuma equipe de regulação encontrada.
                </v-alert>
            </v-card-text>

            <v-divider></v-divider>
            <v-card-actions class="flex-column py-3">
                <v-pagination v-show="pagination.total" v-model="pagination.current_page"
                    :length="pagination.last_page" total-visible="10" @input="buscar"></v-pagination>
                <v-chip small class="mt-2">
                    {{ pagination.total }} equipe{{ pagination.total !== 1 ? 's' : '' }}
                </v-chip>
            </v-card-actions>
        </v-card>

        <md-novo-equipe-regulacao v-model="modal" :equipe="equipeSelecionada" :plantao-vigente="plantaoVigente"
            @salvo="aoSalvar"></md-novo-equipe-regulacao>
    </div>
</template>

<script>
import Swal from 'sweetalert2';
import { mapGetters } from "vuex";
import MdNovoEquipeRegulacao from "./MdNovoEquipeRegulacao";
import utils from "./utils";

const FILTRO_PADRAO = () => ({
    DATA: null,
    TURNO: null,
    USUARIO_NOME: null,
    SITUACAO: 'ATIVAS',
    SITUACAO_PLANTAO: 'ATUAIS',
});

export default {
    name: "EquipeRegulacaoView",
    components: { MdNovoEquipeRegulacao },
    props: {
        plantaoVigente: { type: Object, default: () => ({}) },
        podeEditar: { type: Boolean, default: true },
    },
    data() {
        return {
            equipes: [],
            pagination: { current_page: 1, last_page: 1, total: 0 },
            filtro: FILTRO_PADRAO(),
            carregando: false,
            processandoId: null,
            acao: null,
            modal: false,
            equipeSelecionada: null,
            agora: new Date(),
            relogio: null,

            opcoesSituacao: [
                { text: 'Ativas', value: 'ATIVAS' },
                { text: 'Desativadas', value: 'DESATIVADAS' },
                { text: 'Todas', value: 'TODAS' },
            ],
            opcoesTurno: [
                { text: 'Todos', value: null },
                { text: 'SD (07h às 19h)', value: 'SD' },
                { text: 'SN (19h às 07h)', value: 'SN' },
            ],
            opcoesPlantao: [
                { text: 'Todos', value: null },
                { text: 'Atuais (em plantão e futuros)', value: 'ATUAIS' },
                { text: 'Em plantão', value: 'VIGENTE' },
                { text: 'Plantão futuro', value: 'FUTURO' },
                { text: 'Plantão encerrado', value: 'ENCERRADO' },
            ],
        };
    },
    computed: {
        ...mapGetters({ baseUrl: 'getBaseUrl' }),
    },
    mounted() {
        this.pesquisar();
        // Atualiza status de plantão e presença sem recarregar a página.
        this.relogio = setInterval(() => { this.agora = new Date(); }, 60000);
    },
    beforeDestroy() {
        clearInterval(this.relogio);
    },
    methods: {
        ...utils,

        pesquisar() {
            this.pagination.current_page = 1;
            this.buscar();
        },

        limpar() {
            this.filtro = FILTRO_PADRAO();
            this.pesquisar();
        },

        async buscar() {
            this.carregando = true;
            try {
                const { data } = await axios.get(`${this.baseUrl}/equipe_regulacao/search`, {
                    params: { ...this.filtro, page: this.pagination.current_page },
                });
                this.equipes = data.data || [];
                this.pagination = {
                    current_page: data.current_page,
                    last_page: data.last_page,
                    total: data.total,
                };
            } catch (error) {
                Swal.fire('Não foi possível carregar as equipes', this.mensagemErro(error), 'error');
            } finally {
                this.carregando = false;
            }
        },

        ativa(eqp) {
            return Number(eqp.EQUIPE_REGULACAO_ATIVO) === 1;
        },

        encerrada(eqp) {
            const fim = this.paraData(eqp.EQUIPE_REGULACAO_DATA_FIM);
            return !!fim && this.agora >= fim;
        },

        editavel(eqp) {
            return this.ativa(eqp) && !this.encerrada(eqp);
        },

        statusEquipe(eqp) {
            if (!this.ativa(eqp)) {
                return {
                    texto: eqp.UPDATED_AT ? `Desativada em ${this.formatarData(eqp.UPDATED_AT)}` : 'Desativada',
                    cor: 'grey darken-1', icone: 'mdi-account-cancel',
                };
            }
            const inicio = this.paraData(eqp.EQUIPE_REGULACAO_DATA);
            if (this.encerrada(eqp)) {
                return { texto: 'Plantão encerrado', cor: 'blue-grey', icone: 'mdi-clock-check-outline' };
            }
            if (inicio && this.agora < inicio) {
                return { texto: 'Aguardando início', cor: 'blue-grey lighten-1', icone: 'mdi-clock-start' };
            }
            return { texto: 'Em plantão', cor: 'green darken-1', icone: 'mdi-check-circle' };
        },

        presenca(eqp, itg) {
            if (itg.EQUIPE_REGULACAO_USUARIO_PRESENCA) {
                return {
                    texto: `Presente ${this.formatarData(itg.EQUIPE_REGULACAO_USUARIO_PRESENCA)}`,
                    cor: 'green darken-1', icone: 'mdi-account-check',
                };
            }
            if (this.encerrada(eqp)) {
                return { texto: 'Ausente', cor: 'red darken-1', icone: 'mdi-account-remove' };
            }
            const inicio = this.paraData(eqp.EQUIPE_REGULACAO_DATA);
            if (inicio && this.agora < inicio) {
                return { texto: 'Escalado', cor: 'blue-grey lighten-1', icone: 'mdi-account-clock' };
            }
            return { texto: 'Aguardando login', cor: 'grey', icone: 'mdi-account-clock' };
        },

        descricaoSeguinte(eqp) {
            const seguinte = this.plantaoSeguinte(eqp.EQUIPE_REGULACAO_TURNO, eqp.EQUIPE_REGULACAO_DATA);
            return seguinte ? `${this.formatarData(seguinte.data)} - ${seguinte.turno}` : '-';
        },

        nova() {
            this.equipeSelecionada = null;
            this.modal = true;
        },

        editar(eqp) {
            this.equipeSelecionada = eqp;
            this.modal = true;
        },

        aoSalvar() {
            this.buscar();
        },

        repetir(eqp) {
            if (this.processandoId !== null) return;
            Swal.fire({
                icon: 'question',
                title: 'Repetir no próximo plantão',
                text: `Criar a equipe de ${this.descricaoSeguinte(eqp)} com os mesmos integrantes da equipe Nº ${eqp.EQUIPE_REGULACAO_ID}?`,
                showDenyButton: true,
                confirmButtonText: 'Repetir',
                denyButtonText: 'Cancelar',
            }).then(result => {
                if (!result.isConfirmed) return;
                this.processandoId = eqp.EQUIPE_REGULACAO_ID;
                this.acao = 'repetir';
                axios.post(`${this.baseUrl}/equipe_regulacao/repetir`, { EQUIPE_REGULACAO_ID: eqp.EQUIPE_REGULACAO_ID })
                    .then(({ data }) => Swal.fire('Equipe criada', data.mensagem || '', 'success').then(() => this.buscar()))
                    .catch(error => Swal.fire('Não foi possível repetir a equipe', this.mensagemErro(error), 'warning'))
                    .finally(() => { this.processandoId = null; this.acao = null; });
            });
        },

        desativar(eqp) {
            if (this.processandoId !== null) return;
            Swal.fire({
                icon: 'warning',
                title: 'Desativar equipe',
                text: `Deseja desativar a equipe de regulação Nº ${eqp.EQUIPE_REGULACAO_ID}?`,
                showDenyButton: true,
                confirmButtonText: 'Desativar',
                denyButtonText: 'Cancelar',
            }).then(result => {
                if (!result.isConfirmed) return;
                this.processandoId = eqp.EQUIPE_REGULACAO_ID;
                this.acao = 'desativar';
                axios.delete(`${this.baseUrl}/equipe_regulacao/deletar`, { params: { EQUIPE_REGULACAO_ID: eqp.EQUIPE_REGULACAO_ID } })
                    .then(({ data }) => Swal.fire('Equipe desativada', data.mensagem || '', 'success').then(() => this.buscar()))
                    .catch(error => Swal.fire('Desativação não permitida', this.mensagemErro(error), 'warning'))
                    .finally(() => { this.processandoId = null; this.acao = null; });
            });
        },
    },
};
</script>

<style scoped>
.equipe-card {
    border-left: 4px solid #546e7a !important;
}

.equipe-desativada {
    border-left-color: #bdbdbd !important;
    background-color: #fafafa;
    opacity: 0.85;
}

.equipe-numero {
    font-size: 1.15rem;
    font-weight: 700;
    color: #263238;
}

.integrante + .integrante {
    margin-top: 4px;
}
</style>
