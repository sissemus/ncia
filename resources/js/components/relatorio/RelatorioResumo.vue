<template>
    <div>
        <v-card>
            <v-toolbar class="elevation-1">
                <v-icon class="mr-1">mdi-printer</v-icon>
                <v-toolbar-title>Relatório de Atendimento Geral</v-toolbar-title>
                <v-spacer></v-spacer>
            </v-toolbar>
            <tratar-erro-ajax id="msgRelatorioAtendimentoGeral"></tratar-erro-ajax>
            <div id="msgRelatorioAtendimentoGeralDebug"></div>
                <v-card-text>
                    <v-row>
                        <v-col cols="12" xs="cols" sm="cols" md="5" lg="md" xl="md">
                            <v-text-field
                                label="Data inicial"
                                type="date"
                                name="dataInicial"
                                :error="errors.dataInicial"
                                :error-messages="errors.dataInicial"
                            ></v-text-field>
                        </v-col>
                        <v-col cols="12" xs="cols" sm="cols" md="5" lg="md" xl="md">
                            <v-text-field
                                label="Data final"
                                type="date"
                                name="dataFinal"
                                :error="errors.dataFinal"
                                :error-messages="errors.dataFinal"
                            ></v-text-field>
                        </v-col>
                    </v-row>
                    <v-row>
                        <v-col cols="12">
                            <v-select
                                v-model="eventosSelecionados"
                                :items="eventos"
                                item-text="EVENTO_DESCRICAO"
                                item-value="EVENTO_ID"
                                chips
                                label="Situação"
                                multiple
                                clearable
                                name="eventoIds"
                            ></v-select>
                        </v-col>
                    </v-row>
                    <v-row>
                        <v-col cols="12">
                            <v-select
                                label="Formato de saída"
                                :items="formatosSaida"
                                item-value="id"
                                item-text="text"
                                v-model="formatoSaidaSelecionado"
                                name="formatoRelatorio"
                                :error="errors.formatoRelatorio"
                                :error-messages="errors.formatoRelatorio"
                            >
                            </v-select>
                        </v-col>
                    </v-row>
                    <v-row v-show="false">
                        <v-col>
                            <v-text-field
                                name="urlRelatorio"
                                value="/reports/builds/ChamadoEmAtendimento"
                            ></v-text-field>
                        </v-col>
                    </v-row>
                </v-card-text>
                <v-divider></v-divider>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn dark color="primary" tile outlined type="submit">
                        imprimir
                    </v-btn>
                </v-card-actions>
        </v-card>
    </div>
</template>

<script>
import TratarErroAjax from "../assets/TratarErroAjax";
import {mapGetters} from 'vuex';

export default {
    name: "RelatorioResumo",
    components: {TratarErroAjax},
    props: {
        errors: {
            required: false
        },
    },
    mounted() {

    },
    data() {
        return {
            formatoSaidaSelecionado: '',
            formatosSaida: [
                {id: 'pdf', text: 'PDF'},
                {id: 'xlsx', text: 'Excel'},
                {id: 'docx', text: 'Word'},
                {id: 'pptx', text: 'Power Point'},
            ],
        }
    },
    computed: {
        ...mapGetters({
            baseUrl: 'getBaseUrl'
        }),
    }
}
</script>

<style scoped>

</style>
