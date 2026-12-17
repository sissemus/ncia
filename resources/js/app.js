/**
 * First we will load all of this project's JavaScript dependencies which
 * includes Vue and other libraries. It is a great starting point when
 * building robust, powerful web applications using Vue and Laravel.
 */
import Vue from "vue";
require('./bootstrap');
import store from './store/store';
import Vuetify from "../plugins/vuetify";
import 'vuetify/dist/vuetify.min.css'
import "../plugins/vuetify-money.js";
import VueTheMask from 'vue-the-mask';
import UUID from "vue-uuid";

Vue.use(VueTheMask)
Vue.use(UUID);
// window.Vue = require('vue').default;

/**
 * The following block of code may be used to automatically register your
 * Vue components. It will recursively scan this directory for the Vue
 * components and automatically register them with their "basename".
 *
 * Eg. ./components/ExampleComponent.vue -> <example-component></example-component>
 */

// const files = require.context('./', true, /\.vue$/i)
// files.keys().map(key => Vue.component(key.split('/').pop().split('.')[0], files(key).default))

Vue.component('login', require('./components/auth/Login').default);
Vue.component('app', require('./components/App').default);
Vue.component('home', require('./components/home/Home').default);
Vue.component('chamado-analisar-view', require('./components/chamado_analisar/ChamadoAnalisarView.vue').default);
Vue.component('atualizacao-clinica', require('./components/atualizacao_clinica/AtualizacaoClinica.vue').default);
Vue.component('tabela-generica-view', require('./components/tabela_generica/TabelaGenericaView').default);
Vue.component('usuario-view', require('./components/usuario/UsuarioView').default);
Vue.component('usuario-alterar-senha-view', require('./components/usuario/UsuarioAlterarSenhaView').default);
Vue.component('aplicacao-view', require('./components/aplicacao/AplicacaoView').default);
Vue.component('perfil-view', require('./components/perfil/PerfilView').default);
Vue.component('procedimento-view', require('./components/procedimento/ProcedimentoView.vue').default);
Vue.component('diagnostico-view', require('./components/diagnostico/DiagnosticoView.vue').default);
Vue.component('unidade-view', require('./components/unidade/UnidadeView.vue').default);
Vue.component('profissional-view', require('./components/profissional/ProfissionalView.vue').default);
Vue.component('paciente-view', require('./components/paciente/PacienteView.vue').default);
Vue.component('veiculo-view', require('./components/veiculo/VeiculoView.vue').default);
Vue.component('chamado-view', require('./components/chamado/ChamadoView.vue').default);
Vue.component('chamado-acompanhamento-view', require('./components/chamado_acompanhamento/ChamadoAcompanhamentoView.vue').default);
Vue.component('atendimento-equipe-view', require('./components/atendimento_equipe/AtendimentoEquipeView.vue').default);
Vue.component('equipe-view', require('./components/equipe/EquipeView.vue').default);
Vue.component('chamado-view', require('./components/chamado/ChamadoView.vue').default);
Vue.component('equipe-view', require('./components/equipe/EquipeView.vue').default);
Vue.component('equipe-regulacao-view', require('./components/equipe_regulacao/EquipeRegulacaoView.vue').default);
Vue.component('relatorio-veiculo-qtd-atend', require('./components/relatorio/RelatorioVeiculoQtdAtend.vue').default);
// Vue.component('relatorio-resumos', require('./components/relatorio/RelatorioResumos.vue').default);
Vue.component('relatorio-unidade-qtd-atendimentos', require('./components/relatorio/RelatorioNCiaUnidadeQtdAtendConcCanc.vue').default);
Vue.component('relatorio-veiculo-qtd-atendimentos', require('./components/relatorio/RelatorioNCiaVeicQtdAtend.vue').default);
Vue.component('relatorio-prioridade-qtd-atendimentos', require('./components/relatorio/RelatorioNCiaPrioridadeQtdAtend.vue').default);
Vue.component('relatorios-e-indicadores', require('./components/relatorio/RelatoriosEIndicadores.vue').default);
// Vue.component('equipe-profissional-view', require('./components/equipeProfissional/EquipeProfissionalView.vue').default);


/**
 * Next, we will create a fresh Vue application instance and attach it to
 * the page. Then, you may begin adding components to this application
 * or customize the JavaScript scaffolding to fit your unique needs.
 */

const vm = new Vue({
    el: '#app',
    vuetify: Vuetify,
    uuid: UUID,
    store
});

export default vm;
