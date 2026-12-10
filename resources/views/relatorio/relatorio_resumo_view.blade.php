@extends('layouts.app')
@section('content')
    <App
        :menus="{{ json_encode($menus) }}"
        :usuario="{{ $usuario }}"
        :avisos="{{ $avisos }}"
    >
        <template v-slot:conteudo>
            <form action="atendimento_geral_impressao" method="post">
                {{ csrf_field() }}
                <relatorio-atendimento-geral :errors="{{ $errors }}" :eventos="{{ $eventos }}"></relatorio-atendimento-geral>
            </form>
        </template>
    </App>
@endsection
