@extends('layouts.app')
@section('content')
    <form action="relatorio_resumos_impressao" method="post">
        @csrf
        <relatorio-unidade-qtd-atendimentos :errors="{{ $errors }}"></relatorio-unidade-qtd-atendimentos>
    </form>
@endsection