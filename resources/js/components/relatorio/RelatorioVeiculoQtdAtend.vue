<template>
    <div>
        
        <v-card>
            <v-toolbar class="elevation-1">
                <v-icon class="mr-1">mdi-printer</v-icon>
                <v-toolbar-title>Relatório de Veiculo - Quantidade de Atendimentos</v-toolbar-title>
                <v-spacer></v-spacer>
            </v-toolbar>
            <tratar-erro-ajax id="msgRelatorioVeiculoQtdAtend"></tratar-erro-ajax>
            <div id="msgRelatorioVeiculoQtdAtendDebug"></div>
            <v-card-text>
                <v-row>
                    <v-col cols="12" md="5">
                        <v-text-field
                            label="Data inicial"
                            type="date"
                            name="dataInicial"
                            :error="errors.dataInicial"
                            :error-messages="errors.dataInicial"
                        ></v-text-field>
                    </v-col>
                    <v-col cols="12" md="5">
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
                    <v-col cols="12" md="10">
                        <v-select
                            label="Relatórios"
                            :items="relatorios"
                            item-value="id"
                            item-text="text"
                            v-model="relatorioSaidaSelecionado"
                            name="relatorioNome"
                            :error="errors.relatorioNome"
                            :error-messages="errors.relatorioNome"
                        >
                        </v-select>
                    </v-col>
                </v-row>
                <v-row>
                    <v-col cols="12" md="10">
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
                            value="/reports/NCIA/NCiaVeicQtdAtend"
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
    name: "RelatorioVeiculoQtdAtend",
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
            eventosSelecionados: [],
            dataDemanda: 0,
            relatorioSaidaSelecionado: '',
            relatorios:[
                {id: 'NCiaUnidadeQtdAtendConcCanc', text: 'Unidade - Quantidade Concluídos / Cancelados'},
                {id: 'NCiaUnidadeQtdAtendConcCancSC', text: 'Prioridade - Quantidade Atendida (sem cabeçalho)'},
                {id: 'NCiaVeicQtdAtend', text: 'Veículos - Quantidade Atendida'},
                {id: 'NCiaVeicQtdAtendSC', text: 'Veículos - Quantidade Atendida (sem cabeçalho)'},
                {id: 'NCiaPrioridadeQtdAtend', text: 'Prioridade - Quantidade Atendida'},
                {id: 'NCiaPrioridadeQtdAtendSC', text: 'Prioridade - Quantidade Atendida (sem cabeçalho)'},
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