@extends('layouts.app')
@section('content')
    <form action="relatorio_resumos_impressao" method="post">
        @csrf
        <relatorio-resumos :errors="{{ $errors }}"></relatorio-resumos>
    </form>
@endsection