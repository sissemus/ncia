
<template>
    <div>
        <v-card>
            <v-toolbar class="elevation-1">
                <v-icon class="mr-1">mdi-database</v-icon>
                <v-toolbar-title>Relatórios</v-toolbar-title>
            </v-toolbar>
            <!-- <tratar-erro-ajax :id="msgId"></tratar-erro-ajax>
            <div :id="msgIdDebug"></div> -->
            <v-simple-table dense class="mb-0">
                <template v-slot:default>
                    <thead>
                        <tr>
                            <th class="text-left">Id</th>
                            <th class="text-left">Relatório Descrição</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in lista" :key="r.id">
                            <td>{{ r.id }}</td>
                            <td>{{ r.descricao }}</td>
                            <td>
                                <v-btn icon :loading="idCarregando === r.id" @click="selecionar(r.id)">
                                    <v-icon>mdi-file-pdf-box</v-icon>
                                </v-btn>
                            </td>
                        </tr>
                    </tbody>
                </template>
            </v-simple-table>
        </v-card>
    </div>
</template>

<script>

import { mapGetters, mapState } from "vuex";
import TratarErroAjax from "../assets/TratarErroAjax";

export default {
    name: "RelatorioView",
    components: { TratarErroAjax },
    data() {
        return {
            dataIni: '2026-10-18',
            dataFim: '2026-11-25 23:59:59',
            idCarregando: null,
            lista: [
                { id: 1, descricao: 'Resumo de Atendimento - Prioridade', nome: 'nCiaPrioridadeQtdAtend' },
                { id: 2, descricao: 'Resumo de Atendimento - Veículo', nome: 'chamadosPorVeiculo' },
                { id: 3, descricao: 'Resumo de Atendimento - Unidade', nome: 'chamadosPorUnidade' }
            ] 
        }
    },
    mounted() {
        // Carga inicial
    },
    computed: {
        ...mapGetters({
            baseUrl: 'getBaseUrl'
        }),
         ...mapState('relatorio', ['erro']),
    },
    methods: {
        async selecionar(id) {
            const item = this.lista.find(r => r.id === id);

            
            let nomeRel = "";

            console.log(`${baseUrl}/relatorio/${nomeRel}`);

            if (!item) return;

            if (!this.dataIni || !this.dataFim) {
                this.$store.commit('relatorio/SET_ERRO', 'Informe o período.');
                return;
            }

            this.idCarregando = id;

            switch(id){
                case 1:
                    nomeRel = "nCiaPrioridadeQtdAtend";
                    break;
                case 2:
                    nomeRel = "nCiaVeiculoQtdAtend";
                    break;
                case 3:
                    nomeRel = "nCiaUnidadeQtdAtend";
                    break;

            }

            try {
                await this.$store.dispatch(`${baseUrl}/relatorio/${nomeRel}`, {
                    nome: item.nome,
                    params: { data_ini: this.dataIni, data_fim: this.dataFim }
                });
            } finally {
                this.idCarregando = null;
            }
        },
        truncateText(text, maxLength) {
            if (!text) return '';
            if (text.length <= maxLength) return text;
            return text.substring(0, maxLength) + '...';
        }
    }
}
</script>

<style></style>
