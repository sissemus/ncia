@extends('layouts.app')
@section('content')
    <form action="relatorio_veiculo_qtd_atend_impressao" method="post">
        @csrf
        <relatorio-veiculo-qtd-atend :errors="{{ $errors }}"></relatorio-veiculo-qtd-atend>
    </form>
@endsection