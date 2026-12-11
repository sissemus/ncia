@extends('layouts.app')
@section('content')
    <form action="relatorio_resumos_impressao" method="post">
        @csrf
        <relatorio-prioridade-qtd-atendimentos :errors="{{ $errors }}"></relatorio-prioridade-qtd-atendimentos>
    </form>
@endsection