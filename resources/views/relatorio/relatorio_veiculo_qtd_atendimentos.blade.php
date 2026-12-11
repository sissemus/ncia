@extends('layouts.app')
@section('content')
    <form action="relatorio_resumos_impressao" method="post">
        @csrf
        <relatorio-veiculo-qtd-atendimentos :errors="{{ $errors }}"></relatorio-veiculo-qtd-atendimentos>
    </form>
@endsection