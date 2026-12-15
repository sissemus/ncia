<template>
    <v-dialog :value="value" persistent :retain-focus="false" width="720" scrollable @input="$emit('input', $event)">
        <v-card>
            <v-toolbar color="primary" elevation="1" class="flex-grow-0" dark>
                <v-toolbar-title>
                    {{ editando ? `Equipe de Regulação Nº ${equipe.EQUIPE_REGULACAO_ID}` : 'Nova Equipe de Regulação' }}
                </v-toolbar-title>
                <v-spacer></v-spacer>
                <v-btn icon :disabled="salvando" @click="fechar">
                    <v-icon>mdi-close</v-icon>
                </v-btn>
            </v-toolbar>

            <v-card-text class="mt-5">
                <v-alert v-if="bloqueioPlantao" type="info" outlined dense>
                    Equipe com presença registrada: a data e o turno não podem ser alterados.
                </v-alert>
                <v-row>
                    <v-col cols="12" sm="6">
                        <v-text-field label="Data do plantão*" type="date" prepend-inner-icon="mdi-calendar"
                            v-model="form.EQUIPE_REGULACAO_DATA" :disabled="bloqueioPlantao"></v-text-field>
                    </v-col>
                    <v-col cols="12" sm="6">
                        <v-select label="Turno*" prepend-inner-icon="mdi-weather-sunset" :items="opcoesTurno"
                            v-model="form.EQUIPE_REGULACAO_TURNO" :disabled="bloqueioPlantao"></v-select>
                    </v-col>
                </v-row>
                <div class="caption grey--text text--darken-1 mb-4">
                    <v-icon small class="mr-1">mdi-clock-outline</v-icon>Plantão: {{ descricaoPeriodo }}
                </div>

                <v-row>
                    <v-col cols="12" sm="9">
                        <v-autocomplete label="Integrante" prepend-inner-icon="mdi-account-search"
                            :items="disponiveis" item-value="USUARIO_ID" item-text="USUARIO_NOME"
                            v-model="usuarioSelecionado" :loading="carregandoUsuarios"
                            no-data-text="Nenhum usuário ativo com perfil Regulador CIA ou Administrador disponível.">
                            <template v-slot:item="{ item }">
                                <v-list-item-content>
                                    <v-list-item-title>{{ item.USUARIO_NOME }}</v-list-item-title>
                                    <v-list-item-subtitle>{{ item.USUARIO_LOGIN }} · {{ textoPerfil(item.PERFIL_ESCALA) }}</v-list-item-subtitle>
                                </v-list-item-content>
                            </template>
                        </v-autocomplete>
                    </v-col>
                    <v-col cols="12" sm="3" class="d-flex align-center">
                        <v-btn color="primary" block depressed :disabled="!usuarioSelecionado" @click="adicionar">
                            <v-icon left>mdi-plus</v-icon> Adicionar
                        </v-btn>
                    </v-col>
                </v-row>

                <v-simple-table dense>
                    <thead>
                        <tr>
                            <th>Integrante</th>
                            <th>Login</th>
                            <th>Perfil</th>
                            <th class="text-right">Remover</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="itg in integrantes" :key="itg.USUARIO_ID">
                            <td>{{ itg.USUARIO_NOME }}</td>
                            <td>{{ itg.USUARIO_LOGIN }}</td>
                            <td>
                                <v-chip v-if="itg.PERFIL_ESCALA" x-small outlined :color="corPerfil(itg.PERFIL_ESCALA)">
                                    {{ textoPerfil(itg.PERFIL_ESCALA) }}
                                </v-chip>
                            </td>
                            <td class="text-right">
                                <v-btn icon small color="error" @click="remover(itg)">
                                    <v-icon small>mdi-delete</v-icon>
                                </v-btn>
                            </td>
                        </tr>
                        <tr v-if="!integrantes.length">
                            <td colspan="4" class="caption grey--text">Nenhum integrante adicionado.</td>
                        </tr>
                    </tbody>
                </v-simple-table>
            </v-card-text>

            <v-divider></v-divider>
            <v-card-actions>
                <v-spacer></v-spacer>
                <v-btn text :disabled="salvando" @click="fechar">Cancelar</v-btn>
                <v-btn color="primary" :loading="salvando" :disabled="!podeSalvar" @click="salvar">Salvar</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script>
import Swal from 'sweetalert2';
import { mapGetters } from "vuex";
import utils from "./utils";

export default {
    name: "MdNovoEquipeRegulacao",
    props: {
        value: { type: Boolean, default: false },
        equipe: { type: Object, default: null },
        plantaoVigente: { type: Object, default: () => ({}) },
    },
    data() {
        return {
            form: { EQUIPE_REGULACAO_DATA: null, EQUIPE_REGULACAO_TURNO: null },
            integrantes: [],
            usuarios: [],
            usuarioSelecionado: null,
            carregandoUsuarios: false,
            salvando: false,
            opcoesTurno: [
                { text: 'SD (07h às 19h)', value: 'SD' },
                { text: 'SN (19h às 07h)', value: 'SN' },
            ],
        };
    },
    computed: {
        ...mapGetters({ baseUrl: 'getBaseUrl' }),
        editando() {
            return !!(this.equipe && this.equipe.EQUIPE_REGULACAO_ID);
        },
        bloqueioPlantao() {
            return this.editando && (this.equipe.integrantes || [])
                .some(itg => !!itg.EQUIPE_REGULACAO_USUARIO_PRESENCA);
        },
        disponiveis() {
            const escolhidos = this.integrantes.map(itg => itg.USUARIO_ID);
            return this.usuarios.filter(u => !escolhidos.includes(u.USUARIO_ID));
        },
        descricaoPeriodo() {
            const { EQUIPE_REGULACAO_DATA: data, EQUIPE_REGULACAO_TURNO: turno } = this.form;
            if (!data || !turno) return '-';
            const fim = turno === 'SD' ? { data } : this.plantaoSeguinte('SN', data);
            return `${this.formatarData(data)} ${turno === 'SD' ? '07:00' : '19:00'} → `
                + `${this.formatarData(fim.data)} ${turno === 'SD' ? '19:00' : '07:00'}`;
        },
        podeSalvar() {
            return !this.salvando && this.form.EQUIPE_REGULACAO_DATA && this.form.EQUIPE_REGULACAO_TURNO
                && this.integrantes.length > 0;
        },
    },
    watch: {
        value(aberto) {
            if (aberto) this.abrir();
        },
    },
    methods: {
        ...utils,

        abrir() {
            this.usuarioSelecionado = null;
            if (this.editando) {
                this.form = {
                    EQUIPE_REGULACAO_DATA: String(this.equipe.EQUIPE_REGULACAO_DATA).substring(0, 10),
                    EQUIPE_REGULACAO_TURNO: this.equipe.EQUIPE_REGULACAO_TURNO,
                };
                this.integrantes = (this.equipe.integrantes || []).map(itg => ({
                    USUARIO_ID: itg.USUARIO_ID,
                    USUARIO_NOME: itg.usuario ? itg.usuario.USUARIO_NOME : `Usuário ${itg.USUARIO_ID}`,
                    USUARIO_LOGIN: itg.usuario ? itg.usuario.USUARIO_LOGIN : '',
                    PERFIL_ESCALA: itg.PERFIL_ESCALA,
                }));
            } else {
                // Padrão: plantão em curso (SN de madrugada pertence ao dia anterior).
                this.form = {
                    EQUIPE_REGULACAO_DATA: this.plantaoVigente.data || null,
                    EQUIPE_REGULACAO_TURNO: this.plantaoVigente.turno || null,
                };
                this.integrantes = [];
            }
            this.carregarUsuarios();
        },

        async carregarUsuarios() {
            this.carregandoUsuarios = true;
            try {
                const { data } = await axios.get(`${this.baseUrl}/equipe_regulacao/usuarios-elegiveis`);
                this.usuarios = data || [];
            } catch (error) {
                Swal.fire('Não foi possível carregar os integrantes', this.mensagemErro(error), 'error');
            } finally {
                this.carregandoUsuarios = false;
            }
        },

        adicionar() {
            const usuario = this.usuarios.find(u => u.USUARIO_ID === this.usuarioSelecionado);
            if (usuario && !this.integrantes.some(itg => itg.USUARIO_ID === usuario.USUARIO_ID)) {
                this.integrantes.push({ ...usuario });
            }
            this.usuarioSelecionado = null;
        },

        remover(itg) {
            this.integrantes = this.integrantes.filter(i => i.USUARIO_ID !== itg.USUARIO_ID);
        },

        fechar() {
            this.$emit('input', false);
        },

        async salvar() {
            if (!this.podeSalvar) return;
            this.salvando = true;
            const dados = {
                ...this.form,
                integrantes: this.integrantes.map(itg => ({ USUARIO_ID: itg.USUARIO_ID })),
            };
            if (this.editando) dados.EQUIPE_REGULACAO_ID = this.equipe.EQUIPE_REGULACAO_ID;

            try {
                await axios({
                    method: this.editando ? 'PUT' : 'POST',
                    url: `${this.baseUrl}/equipe_regulacao/${this.editando ? 'alterar' : 'inserir'}`,
                    data: dados,
                });
                this.fechar();
                this.$emit('salvo');
                Swal.fire('Sucesso', 'Equipe de regulação salva com sucesso.', 'success');
            } catch (error) {
                Swal.fire('Não foi possível salvar', this.mensagemErro(error), 'warning');
            } finally {
                this.salvando = false;
            }
        },
    },
};
</script>
