import SituacaoChamadoEnum from '../enums/SituacaoChamadoEnum';

export function vinculoDaViagemAtual(chamado) {
    const viagem = chamado && (chamado.viagemAtual || chamado.viagem_atual);
    const vinculos = chamado && (chamado.vinculosEquipe || chamado.vinculos_equipe) || [];
    return vinculos.filter(item => viagem && Number(item.CHAMADO_VIAGEM_ID) === Number(viagem.CHAMADO_VIAGEM_ID))
        .sort((a, b) => Number(b.CHAMADO_EQUIPE_ID) - Number(a.CHAMADO_EQUIPE_ID))[0] || null;
}

export function podeTransferirChamado(chamado, permitido) {
    if (!permitido || !chamado) return false;
    const situacao = chamado.situacaoAtual || chamado.situacao_atual;
    const statusId = Number(situacao ? situacao.TG_SITUACAO_ID : chamado.TG_SITUACAO_ID);
    const vinculo = vinculoDaViagemAtual(chamado);
    return [SituacaoChamadoEnum.EM_FILA, SituacaoChamadoEnum.EM_ATENDIMENTO].includes(statusId)
        && !!vinculo && Number(vinculo.CHAMADO_EQUIPE_ATIVO) === 1
        && !etapasDoVinculoAtual(chamado).some(etapa => [5, 9].includes(Number(etapa.ATENDIMENTO_ETAPA_ID)));
}

export function etapasDoVinculoAtual(chamado) {
    const vinculo = vinculoDaViagemAtual(chamado);
    const etapas = chamado && (chamado.etapasAtendimento || chamado.etapas_atendimento) || [];
    return etapas.filter(item => vinculo
        && Number(item.CHAMADO_VIAGEM_ID) === Number(vinculo.CHAMADO_VIAGEM_ID)
        && Number(item.CHAMADO_EQUIPE_ID) === Number(vinculo.CHAMADO_EQUIPE_ID));
}

export function descricaoVinculo(chamado, vinculoId) {
    const vinculos = chamado && (chamado.vinculosEquipe || chamado.vinculos_equipe) || [];
    const vinculo = vinculos.find(item => Number(item.CHAMADO_EQUIPE_ID) === Number(vinculoId));
    const equipe = vinculo && vinculo.equipe;
    const veiculo = equipe && equipe.veiculo;
    return vinculo ? `Equipe Nº ${vinculo.EQUIPE_ID} — ${veiculo && veiculo.VEICULO_IDENTIFICACAO || 'Veículo não informado'}`
        : `Vínculo Nº ${vinculoId || '-'}`;
}
