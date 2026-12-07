<template>
    <div>
        <v-card class="elevation-2 rounded-lg">
            <v-toolbar flat dense class="elevation-1">
                <v-icon color="primary" class="mr-2">mdi-clipboard-check-outline</v-icon>
                <v-toolbar-title class="font-weight-bold">Filas de chamados</v-toolbar-title>
                <v-spacer></v-spacer>
                <v-btn icon color="primary" @click="carregar">
                    <v-icon>mdi-refresh</v-icon>
                </v-btn>
            </v-toolbar>

            <tratar-erro-ajax :id="msgId"></tratar-erro-ajax>

            <v-tabs v-model="abaAtiva" background-color="blue-grey lighten-5" color="primary">
                <v-tab v-for="aba in abasDisponiveis" :key="aba.id" :href="`#${aba.id}`">
                    <v-icon small left>{{ aba.icone }}</v-icon>
                    {{ aba.texto }}
                </v-tab>
            </v-tabs>

            <v-card-text>
                <v-progress-linear v-if="carregandoFilaAtual" indeterminate color="primary"
                    class="mb-3"></v-progress-linear>

                <v-alert v-if="!carregandoFilaAtual && !chamadosAtuais.length" type="info" outlined>
                    Nenhum chamado {{ descricaoFilaVazia }}.
                </v-alert>

                <v-simple-table v-if="chamadosAtuais.length" dense>
                    <thead>
                        <tr>
                            <th>Nº Chamado</th>
                            <th>Tipo de Chamado</th>
                            <th>Viagens</th>
                            <th>Paciente</th>
                            <th>Data/Hora</th>
                            <th>Unidade Solicitante</th>
                            <th>Unidade Destino</th>
                            <th>Prioridade</th>
                            <th v-if="exibeAcaoFila">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="chamado in chamadosAtuais" :key="chamado.CHAMADO_ID">
                            <td>{{ chamado.CHAMADO_ID }}</td>
                            <td>{{ tipoChamado(chamado) }}</td>
                            <td>{{ chamado.VIAGENS_CONTABILIZADAS }}</td>
                            <td>
                                <span :class="{ 'font-weight-bold': pacienteVulneravelSemNome(chamado) }">
                                    {{ nomePaciente(chamado) }}
                                </span>
                            </td>
                            <td>{{ formatarDataHora(chamado.CHAMADO_DATA) }}</td>
                            <td>{{ unidadeSolicitante(chamado) }}</td>
                            <td>{{ unidadeDestino(chamado) }}</td>
                            <td>
                                <v-chip x-small dark :color="corPrioridade(chamado.TG_PRIORIDADE_ID)">
                                    {{ descricao(prioridades, chamado.TG_PRIORIDADE_ID) }}
                                </v-chip>
                                <v-chip v-if="Number(chamado.TG_SITUACAO_ID) === situacaoCancelamentoSolicitado"
                                    x-small dark color="deep-orange darken-2" class="ml-1"
                                    title="Cancelamento solicitado pela equipe — aguardando confirmação">
                                    CANCELAMENTO SOLICITADO
                                </v-chip>
                            </td>
                            <td class="text-center" v-if="exibeAcaoFila">
                                <v-btn icon color="primary" :title="tituloAcaoFila"
                                    :loading="recepcionandoId === chamado.CHAMADO_ID"
                                    :disabled="recepcionandoId !== null"
                                    @click="abrirAcaoChamado(chamado)">
                                    <v-icon>{{ iconeAcaoFila }}</v-icon>
                                </v-btn>
                                <v-btn v-if="abaAtiva === 'fila'" icon color="primary"
                                    title="Baixar PDF do chamado"
                                    :loading="gerandoPdfId === chamado.CHAMADO_ID"
                                    :disabled="gerandoPdfId !== null"
                                    @click="baixarPdf(chamado)">
                                    <v-icon>mdi-printer</v-icon>
                                </v-btn>
                            </td>
                        </tr>
                    </tbody>
                </v-simple-table>

                <v-pagination v-if="paginacaoAtual.total" class="mt-4" v-model="paginaAtual"
                    :length="paginacaoAtual.last_page" @input="carregarAba"></v-pagination>
            </v-card-text>
        </v-card>

        <v-card v-if="podeCancelarPrazo" class="elevation-2 rounded-lg mt-4">
            <v-toolbar flat dense class="elevation-1">
                <v-icon color="orange darken-2" class="mr-2">mdi-clock-alert-outline</v-icon>
                <v-toolbar-title class="font-weight-bold">Chamados com prazo excedido</v-toolbar-title>
                <v-spacer></v-spacer>
                <v-btn icon color="orange darken-2" @click="carregarExpirados">
                    <v-icon>mdi-refresh</v-icon>
                </v-btn>
            </v-toolbar>

            <tratar-erro-ajax :id="msgExpiradosId"></tratar-erro-ajax>

            <v-card-text>
                <v-alert type="warning" dense outlined>
                    Chamados abertos há mais de 24 horas. Registre o atendimento posteriormente, caso tenha
                    sido realizado, ou cancele quando não houver continuidade do atendimento.
                </v-alert>

                <v-progress-linear v-if="carregandoExpirados" indeterminate color="orange darken-2"
                    class="mb-3"></v-progress-linear>

                <v-alert v-if="!carregandoExpirados && !chamadosExpirados.length" type="info" outlined>
                    Nenhum chamado aberto com prazo excedido.
                </v-alert>

                <v-simple-table v-if="chamadosExpirados.length" dense>
                    <thead>
                        <tr>
                            <th>Nº Chamado</th>
                            <th>Tipo de Chamado</th>
                            <th>Paciente</th>
                            <th>Data/Hora</th>
                            <th>Tempo em aberto</th>
                            <th>Situação</th>
                            <th>Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="chamado in chamadosExpirados" :key="chamado.CHAMADO_ID">
                            <td>{{ chamado.CHAMADO_ID }}</td>
                            <td>{{ tipoChamado(chamado) }}</td>
                            <td>
                                <span :class="{ 'font-weight-bold primary--text': pacienteVulneravelSemNome(chamado) }">
                                    {{ nomePaciente(chamado) }}
                                </span>
                            </td>
                            <td>{{ formatarDataHora(chamado.CHAMADO_DATA) }}</td>
                            <td>{{ tempoEmAberto(chamado.CHAMADO_DATA) }}</td>
                            <td>
                                <v-chip x-small dark color="orange darken-2">
                                    ABERTO HÁ MAIS DE 24H
                                </v-chip>
                            </td>
                            <td class="text-center text-no-wrap">
                                <v-btn icon color="primary" title="Registrar atendimento posterior"
                                    :disabled="cancelandoId !== null"
                                    @click="abrirRegistroPosterior(chamado)">
                                    <v-icon>mdi-clipboard-clock-outline</v-icon>
                                </v-btn>
                                <v-btn icon color="error" title="Cancelar por prazo excedido"
                                    :loading="cancelandoId === chamado.CHAMADO_ID"
                                    :disabled="cancelandoId !== null"
                                    @click="cancelarExpirado(chamado)">
                                    <v-icon>mdi-cancel</v-icon>
                                </v-btn>
                            </td>
                        </tr>
                    </tbody>
                </v-simple-table>

                <v-pagination v-if="paginacaoExpirados.total" class="mt-4"
                    v-model="paginacaoExpirados.current_page" :length="paginacaoExpirados.last_page"
                    @input="carregarExpirados"></v-pagination>
            </v-card-text>
        </v-card>

        <v-dialog v-model="registro.aberto" max-width="720" persistent scrollable>
            <v-card v-if="registro.chamado">
                <v-toolbar flat dense color="primary" dark>
                    <v-icon class="mr-2">mdi-clipboard-clock-outline</v-icon>
                    <v-toolbar-title>
                        Registrar atendimento posterior - Chamado Nº {{ registro.chamado.CHAMADO_ID }}
                    </v-toolbar-title>
                </v-toolbar>

                <v-card-text class="pt-4">
                    <tratar-erro-ajax :id="msgRegistroId"></tratar-erro-ajax>

                    <v-alert type="info" dense outlined>
                        Informe os horários reais do atendimento que não foi registrado no tempo devido.
                        O chamado será concluído e o histórico indicará que foi um registro posterior.
                        Aberto em {{ formatarDataHora(registro.chamado.CHAMADO_DATA) }}.
                    </v-alert>

                    <v-progress-linear v-if="registro.carregando" indeterminate class="mb-3"></v-progress-linear>

                    <v-row dense>
                        <v-col v-for="(etapa, indice) in registro.etapas" :key="etapa.ID" cols="12" sm="6">
                            <v-text-field v-model="registro.datas[etapa.ID]" type="datetime-local"
                                :label="`${indice + 1}. ${etapa.DESCRICAO}`" outlined dense
                                :min="dataInput(registro.chamado.CHAMADO_DATA)" :max="agoraInput"
                                @change="indice === 0 && carregarEquipesRegistro()"></v-text-field>
                        </v-col>
                    </v-row>

                    <v-autocomplete v-model="registro.equipeId" :items="registro.equipes"
                        item-text="DESCRICAO" item-value="EQUIPE_ID" outlined dense
                        label="Veículo / equipe de plantão no recebimento"
                        :disabled="!registro.datas[primeiraEtapaId]"
                        :hint="registro.datas[primeiraEtapaId]
                            ? 'Equipes cujo plantão cobria o horário de recebimento.'
                            : 'Informe primeiro o horário de recebimento.'"
                        persistent-hint
                        no-data-text="Nenhuma equipe de plantão nesse horário."></v-autocomplete>

                    <v-textarea v-model="registro.justificativa" class="mt-4" outlined dense rows="3"
                        counter="1500" maxlength="1500"
                        label="Justificativa do registro posterior"
                        hint="Mínimo de 10 caracteres." persistent-hint></v-textarea>
                </v-card-text>

                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn text :disabled="registro.salvando" @click="registro.aberto = false">Fechar</v-btn>
                    <v-btn color="primary" :loading="registro.salvando" :disabled="!registroValido"
                        @click="salvarRegistroPosterior">Registrar e concluir</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<script>
import TratarErroAjax from "../assets/TratarErroAjax";
import { mapGetters } from "vuex";
import Swal from "sweetalert2";
import { getPrioridadeColor as obterCorPrioridade } from "../../enums/PrioridadePacienteEnum";
import SituacaoChamadoEnum from "../../enums/SituacaoChamadoEnum";

export default {
    name: "Home",
    components: { TratarErroAjax },
    props: {
        usuario_logado: { type: Object },
        prioridades: { type: Array, default: () => [] },
        tiposChamado: { type: Array, default: () => [] },
        tipos_chamado: { type: Array, default: () => [] },
        alerta_analise: { type: Object },
    },
    data() {
        return {
            msgId: "msgHomeChamados",
            msgExpiradosId: "msgHomeChamadosExpirados",
            abaAtiva: null,
            situacaoCancelamentoSolicitado: SituacaoChamadoEnum.CANCELAMENTO_SOLICITADO,
            filas: { abertos: [], analise: [], fila: [], atendimento: [] },
            paginacoes: {
                abertos: { current_page: 1, total: 0, last_page: 1 },
                analise: { current_page: 1, total: 0, last_page: 1 },
                fila: { current_page: 1, total: 0, last_page: 1 },
                atendimento: { current_page: 1, total: 0, last_page: 1 },
            },
            carregandoFilas: { abertos: false, analise: false, fila: false, atendimento: false },
            chamadosExpirados: [],
            paginacaoExpirados: { current_page: 1, total: 0, last_page: 1 },
            carregandoExpirados: false,
            recepcionandoId: null,
            gerandoPdfId: null,
            cancelandoId: null,
            msgRegistroId: "msgHomeRegistroPosterior",
            agoraInput: "",
            registro: {
                aberto: false,
                chamado: null,
                etapas: [],
                datas: {},
                equipes: [],
                equipeId: null,
                justificativa: "",
                carregando: false,
                salvando: false,
            },
        };
    },
    computed: {
        ...mapGetters({ baseUrl: "getBaseUrl" }),
        listaTiposChamado() {
            return (this.tiposChamado && this.tiposChamado.length)
                ? this.tiposChamado
                : (this.tipos_chamado || []);
        },
        perfilIds() {
            const perfis = this.usuario_logado && this.usuario_logado.usuarioPerfis
                ? this.usuario_logado.usuarioPerfis : [];
            return perfis
                .filter(item => Number(item.USUARIO_PERFIL_ATIVO) === 1)
                .map(item => Number(item.PERFIL_ID || (item.perfil && item.perfil.PERFIL_ID)));
        },
        podeAnalisar() {
            return [1, 2, 3].some(id => this.perfilIds.includes(id));
        },
        podeVisualizarAbertos() {
            return [1, 2, 3, 4].some(id => this.perfilIds.includes(id));
        },
        podeVisualizarAnalise() {
            return [1, 2, 3].some(id => this.perfilIds.includes(id));
        },
        podeVisualizarAtendimento() {
            return [1, 2, 3].some(id => this.perfilIds.includes(id));
        },
        podeCancelarPrazo() {
            return [1, 2, 3].some(id => this.perfilIds.includes(id));
        },
        primeiraEtapaId() {
            return this.registro.etapas.length ? this.registro.etapas[0].ID : null;
        },
        registroValido() {
            return this.registro.etapas.length
                && this.registro.etapas.every(etapa => !!this.registro.datas[etapa.ID])
                && !!this.registro.equipeId
                && String(this.registro.justificativa || "").trim().length >= 10;
        },
        abasDisponiveis() {
            const abas = [];
            if (this.podeVisualizarAbertos) {
                abas.push({ id: "abertos", texto: "Abertos", icone: "mdi-inbox-arrow-down" });
            }
            if (this.podeVisualizarAnalise) {
                abas.push({ id: "analise", texto: "Em análise", icone: "mdi-clipboard-search-outline" });
                abas.push({ id: "fila", texto: "Em fila", icone: "mdi-timeline-clock-outline" });
            }
            if (this.podeVisualizarAtendimento) {
                abas.push({ id: "atendimento", texto: "Em atendimento", icone: "mdi-ambulance" });
            }
            return abas;
        },
        chamadosAtuais() {
            return this.abaAtiva ? this.filas[this.abaAtiva] : [];
        },
        paginacaoAtual() {
            return this.abaAtiva ? this.paginacoes[this.abaAtiva]
                : { current_page: 1, total: 0, last_page: 1 };
        },
        paginaAtual: {
            get() {
                return this.paginacaoAtual.current_page;
            },
            set(pagina) {
                if (this.abaAtiva) {
                    this.paginacoes[this.abaAtiva].current_page = pagina;
                }
            },
        },
        carregandoFilaAtual() {
            return this.abaAtiva ? this.carregandoFilas[this.abaAtiva] : false;
        },
        descricaoFilaVazia() {
            if (this.abaAtiva === "analise") return "em análise";
            if (this.abaAtiva === "fila") return "em fila";
            if (this.abaAtiva === "atendimento") return "em atendimento";
            return this.podeCancelarPrazo ? "aberto nas últimas 24 horas" : "aberto";
        },
        exibeAcaoFila() {
            return (this.abaAtiva === "abertos" && this.podeAnalisar)
                || (this.abaAtiva === "analise" && this.podeVisualizarAnalise)
                || (this.abaAtiva === "fila" && this.podeVisualizarAnalise)
                || (this.abaAtiva === "atendimento" && this.podeVisualizarAtendimento);
        },
        iconeAcaoFila() {
            if (this.abaAtiva === "atendimento") return "mdi-clipboard-list-outline";
            if (this.abaAtiva === "fila") return "mdi-timeline-clock-outline";
            return "mdi-clipboard-search-outline";
        },
        tituloAcaoFila() {
            if (this.abaAtiva === "atendimento") return "Visualizar atendimento";
            if (this.abaAtiva === "fila") return "Visualizar chamado em fila";
            return "Analisar chamado";
        },
    },
    watch: {
        abaAtiva(novaAba, abaAnterior) {
            if (novaAba && novaAba !== abaAnterior) {
                this.carregarAba();
            }
        },
    },
    mounted() {
        this.$store.dispatch("AuthModule/setUsuario", this.usuario_logado);
        this.abaAtiva = this.abasDisponiveis.length ? this.abasDisponiveis[0].id : null;
        if (this.podeCancelarPrazo) {
            this.carregarExpirados();
        }
    },
    methods: {
        carregar() {
            this.carregarAba();
            if (this.podeCancelarPrazo) {
                this.carregarExpirados();
            }
        },
        carregarAba() {
            if (!this.abaAtiva) return Promise.resolve();
            const aba = this.abaAtiva;
            const paginacao = this.paginacoes[aba];
            const url = aba === "abertos"
                ? `${this.baseUrl}/home/chamados-abertos`
                : `${this.baseUrl}/home/chamados-operacionais`;
            const params = { page: paginacao.current_page };
            if (aba !== "abertos") {
                params.situacao = aba === "analise" ? SituacaoChamadoEnum.EM_ANALISE
                    : (aba === "fila" ? SituacaoChamadoEnum.EM_FILA : SituacaoChamadoEnum.EM_ATENDIMENTO);
            }
            this.carregandoFilas[aba] = true;
            return axios.get(url, { params }).then(response => {
                this.filas[aba] = response.data.data;
                this.paginacoes[aba] = this.criarPaginacao(response.data);
            }).catch(error => this.erro(error, this.msgId)).finally(() => {
                this.carregandoFilas[aba] = false;
            });
        },
        carregarExpirados() {
            this.carregandoExpirados = true;
            return axios.get(`${this.baseUrl}/home/chamados-expirados`, {
                params: { page: this.paginacaoExpirados.current_page },
            }).then(response => {
                this.chamadosExpirados = response.data.data;
                this.paginacaoExpirados = this.criarPaginacao(response.data);
            }).catch(error => this.erro(error, this.msgExpiradosId)).finally(() => {
                this.carregandoExpirados = false;
            });
        },
        recepcionar(id) {
            if (this.recepcionandoId !== null) return;
            this.recepcionandoId = id;
            axios.post(`${this.baseUrl}/chamado_analisar/recepcionar`, { CHAMADO_ID: id })
                .then(() => {
                    window.location.href = `${this.baseUrl}/chamado_analisar?chamado=${id}`;
                })
                .catch(error => this.erro(error, this.msgId))
                .finally(() => {
                    this.recepcionandoId = null;
                });
        },
        abrirAcaoChamado(chamado) {
            if (this.abaAtiva === "analise" || this.abaAtiva === "fila") {
                window.location.href = `${this.baseUrl}/chamado_analisar?chamado=${chamado.CHAMADO_ID}`;
                return;
            }
            if (this.abaAtiva === "atendimento") {
                window.location.href = `${this.baseUrl}/chamado_analisar?chamado=${chamado.CHAMADO_ID}`;
                return;
            }
            this.recepcionar(chamado.CHAMADO_ID);
        },
        baixarPdf(chamado) {
            if (this.gerandoPdfId !== null) return;
            this.gerandoPdfId = chamado.CHAMADO_ID;

            axios.get(`${this.baseUrl}/relatorio/chamado-em-atendimento/${chamado.CHAMADO_ID}`, {
                responseType: "blob",
            }).then(response => {
                const url = window.URL.createObjectURL(new Blob([response.data], { type: "application/pdf" }));
                const link = document.createElement("a");
                link.href = url;
                link.setAttribute("download", `Chamado_Atendimento_${chamado.CHAMADO_ID}.pdf`);
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.URL.revokeObjectURL(url);
            }).catch(error => this.erro(error, this.msgId)).finally(() => {
                this.gerandoPdfId = null;
            });
        },
        cancelarExpirado(chamado) {
            if (this.cancelandoId !== null) return;
            Swal.fire({
                title: "Cancelar chamado por prazo excedido?",
                text: `O chamado Nº ${chamado.CHAMADO_ID} será cancelado com o motivo “Prazo de 24 horas excedido”.`,
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Sim, cancelar",
                cancelButtonText: "Não",
                confirmButtonColor: "#D32F2F",
                cancelButtonColor: "#757575",
            }).then(resultado => {
                if (!resultado.isConfirmed) return;
                this.cancelandoId = chamado.CHAMADO_ID;
                axios.post(`${this.baseUrl}/home/chamados-expirados/cancelar`, {
                    CHAMADO_ID: chamado.CHAMADO_ID,
                }).then(response => this.carregarExpirados().then(() => {
                    Swal.fire("Sucesso", response.data.msg, "success");
                })).catch(error => this.erro(error, this.msgExpiradosId)).finally(() => {
                    this.cancelandoId = null;
                });
            });
        },
        abrirRegistroPosterior(chamado) {
            this.agoraInput = this.dataInput(new Date());
            this.registro = {
                aberto: true,
                chamado,
                etapas: [],
                datas: {},
                equipes: [],
                equipeId: null,
                justificativa: "",
                carregando: false,
                salvando: false,
            };
            this.carregarEquipesRegistro();
        },
        carregarEquipesRegistro() {
            const chamado = this.registro.chamado;
            if (!chamado) return;
            const data = this.primeiraEtapaId ? this.registro.datas[this.primeiraEtapaId] : null;
            this.registro.carregando = true;
            axios.get(`${this.baseUrl}/home/chamados-expirados/equipes`, {
                params: { CHAMADO_ID: chamado.CHAMADO_ID, DATA: data || undefined },
            }).then(response => {
                this.registro.etapas = response.data.etapas;
                this.registro.equipes = response.data.equipes;
                if (!this.registro.equipes.some(e => e.EQUIPE_ID === this.registro.equipeId)) {
                    this.registro.equipeId = null;
                }
            }).catch(error => this.erro(error, this.msgRegistroId)).finally(() => {
                this.registro.carregando = false;
            });
        },
        salvarRegistroPosterior() {
            if (!this.registroValido || this.registro.salvando) return;
            this.registro.salvando = true;
            axios.post(`${this.baseUrl}/home/chamados-expirados/registrar-atendimento`, {
                CHAMADO_ID: this.registro.chamado.CHAMADO_ID,
                EQUIPE_ID: this.registro.equipeId,
                ETAPAS: this.registro.datas,
                JUSTIFICATIVA: this.registro.justificativa,
            }).then(response => {
                this.registro.aberto = false;
                return this.carregarExpirados().then(() => {
                    Swal.fire("Sucesso", response.data.msg, "success");
                });
            }).catch(error => this.erro(error, this.msgRegistroId)).finally(() => {
                this.registro.salvando = false;
            });
        },
        dataInput(data) {
            const d = data instanceof Date ? data : this.converterData(data);
            if (!d) return "";
            const p = n => String(n).padStart(2, "0");
            return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
        },
        criarPaginacao(dados) {
            return {
                current_page: dados.current_page,
                total: dados.total,
                last_page: dados.last_page,
            };
        },
        nomePaciente(chamado) {
            if (!chamado.paciente) return "-";

            const nome = String(chamado.paciente.PACIENTE_NOME || "").trim();
            if (nome) return nome;

            return Number(chamado.paciente.PACIENTE_VULNERABILIDADE_SOCIAL) === 1
                ? "PACIENTE EM VULNERABILIDADE SOCIAL"
                : "-";
        },
        pacienteVulneravelSemNome(chamado) {
            return !!chamado.paciente
                && !String(chamado.paciente.PACIENTE_NOME || "").trim()
                && Number(chamado.paciente.PACIENTE_VULNERABILIDADE_SOCIAL) === 1;
        },
        unidadeSolicitante(chamado) {
            if (!chamado) return "-";
            if (chamado.unidadeSolicitanteNome && chamado.unidadeSolicitanteNome !== "-") {
                return chamado.unidadeSolicitanteNome;
            }
            const u = chamado.unidadeSolicitante || chamado.unidade_solicitante;
            return (u && (u.UNIDADE_NOME || u.unidade_nome)) ? (u.UNIDADE_NOME || u.unidade_nome) : "-";
        },
        unidadeDestino(chamado) {
            if (!chamado) return "-";
            if (chamado.unidadeDestinoNome && chamado.unidadeDestinoNome !== "-") {
                return chamado.unidadeDestinoNome;
            }
            const u = chamado.unidadeDestino || chamado.unidade_destino;
            return (u && (u.UNIDADE_NOME || u.unidade_nome)) ? (u.UNIDADE_NOME || u.unidade_nome) : "-";
        },
        procedimento(chamado) {
            return chamado.procedimentos && chamado.procedimentos.length
                ? chamado.procedimentos[0].PROCEDIMENTO_DESCRICAO : "-";
        },
        tempoEmAberto(data) {
            if (!data) return "-";
            const dataAbertura = this.converterData(data);
            if (!dataAbertura) return "-";
            const horas = Math.max(0, Math.floor((Date.now() - dataAbertura.getTime()) / 3600000));
            const dias = Math.floor(horas / 24);
            const horasRestantes = horas % 24;
            return dias ? `${dias}d ${horasRestantes}h` : `${horas}h`;
        },
        tipoChamado(chamado) {
            if (!chamado || !chamado.TG_CHAMADO_ID) return "-";
            return this.descricao(this.listaTiposChamado, chamado.TG_CHAMADO_ID);
        },
        descricao(lista, id) {
            const item = (lista || []).find(x => Number(x.COLUNA_ID) === Number(id));
            return item ? item.DESCRICAO : "-";
        },
        corPrioridade(id) {
            return obterCorPrioridade(id);
        },
        formatarDataHora(data) {
            const dataConvertida = this.converterData(data);
            return dataConvertida ? dataConvertida.toLocaleString("pt-BR") : "-";
        },
        converterData(data) {
            if (!data) return null;
            const valor = String(data)
                .replace(" ", "T")
                .replace(/(\.\d{3})\d+$/, "$1");
            const dataConvertida = new Date(valor);
            return Number.isNaN(dataConvertida.getTime()) ? null : dataConvertida;
        },
        erro(error, id) {
            this.$store.dispatch("TratarErroAjaxModule/tratarErro", {
                id,
                response: error.response,
            }, { root: true });
        },
    },
};
</script>

<style scoped></style>
