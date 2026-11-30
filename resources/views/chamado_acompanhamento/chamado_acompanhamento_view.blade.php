@extends("layouts.app")

@section("content")
    <chamado-acompanhamento-view
        :prioridades='@json($prioridades)'
        :situacoes-chamado='@json($situacoesChamado)'
        :sexos='@json($sexos)'
        :tipos-chamado='@json($tiposChamado)'
        :tipos-precaucao='@json($tiposPrecaucao)'
        :suportes-o2='@json($suportesO2)'
        :suportes-hemodinamicos='@json($suportesHemodinamicos)'
        :motivos-cancelamento='@json($motivosCancelamento)'
        :pode-encerrar='@json($podeEncerrar)'
        :pode-alterar-vinculo='@json($podeAlterarVinculo)'
        :somente-em-atendimento='@json($somenteEmAtendimento)'
        :unidades='@json($unidades)'
    ></chamado-acompanhamento-view>
@endsection
