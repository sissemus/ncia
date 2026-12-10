@extends('layouts.app')
@section('content')
    <form action="relatorio_veiculo_qtd_atend_sc_impressao" method="post">
        @csrf
        <relatorio-veiculo-qtd-sc-atend :errors="{{ $errors }}"></relatorio-veiculo-qtd-sc-atend>
    </form>
@endsection