// Funções compartilhadas pela tela e pelo modal de Equipes de Regulação.
export default {
    corTurno(turno) {
        return turno === 'SN' ? 'indigo' : 'amber darken-2';
    },

    iconeTurno(turno) {
        return turno === 'SN' ? 'mdi-weather-night' : 'mdi-weather-sunny';
    },

    // "2026-12-14 07:00:00" → Date (hora local)
    paraData(valor) {
        if (!valor) return null;
        const data = new Date(String(valor).replace(' ', 'T'));
        return isNaN(data.getTime()) ? null : data;
    },

    // "2026-12-14" ou "2026-12-14 07:00:00" → "14/12/2026" ou "14/12/2026 07:00"
    formatarData(valor) {
        if (!valor) return '';
        const [dataParte, horaParte] = String(valor).replace('T', ' ').split(' ');
        const partes = dataParte.split('-');
        if (partes.length !== 3) return '';
        const data = `${partes[2]}/${partes[1]}/${partes[0]}`;
        return horaParte ? `${data} ${horaParte.substring(0, 5)}` : data;
    },

    formatarPeriodo(eqp) {
        const inicio = this.formatarData(eqp.EQUIPE_REGULACAO_DATA);
        const fim = this.formatarData(eqp.EQUIPE_REGULACAO_DATA_FIM);
        const fimCurto = inicio && fim && inicio.substring(0, 10) === fim.substring(0, 10) ? fim.substring(11) : fim;
        return `${inicio || '-'} → ${fimCurto || '-'}`;
    },

    // Mesma regra de PlantaoEquipeService::seguinte(): SD → SN do mesmo dia; SN → SD do dia seguinte.
    plantaoSeguinte(turno, data) {
        if (!turno || !data) return null;
        const dia = String(data).substring(0, 10);
        if (turno === 'SD') return { turno: 'SN', data: dia };
        const [a, m, d] = dia.split('-').map(Number);
        const amanha = new Date(a, m - 1, d + 1);
        const pad = n => String(n).padStart(2, '0');
        return { turno: 'SD', data: `${amanha.getFullYear()}-${pad(amanha.getMonth() + 1)}-${pad(amanha.getDate())}` };
    },

    // Etiqueta do integrante na escala (PERFIL_ESCALA vem do backend).
    corPerfil(perfil) {
        return perfil === 'ADMINISTRADOR' ? 'deep-purple' : 'blue darken-2';
    },

    textoPerfil(perfil) {
        return perfil === 'ADMINISTRADOR' ? 'Administrador' : 'Regulador CIA';
    },

    mensagemErro(error, fallback = 'Não foi possível concluir a operação. Tente novamente.') {
        const data = error && error.response && error.response.data;
        if (data && data.mensagem) return data.mensagem;
        if (data && data.errors) {
            const campo = Object.keys(data.errors)[0];
            if (campo && data.errors[campo] && data.errors[campo][0]) return data.errors[campo][0];
        }
        if (data && data.message) return data.message;
        return fallback;
    },
};
