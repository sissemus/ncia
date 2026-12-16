@extends('layouts.app')
@section('content')
    <form action="relatorios_e_indicadores" method="post">
        @csrf
        <relatorios-e-indicadores 
            :errors="{{ $errors }}"
            :unidades="{{ $unidades->toJson() }}"
            :diagnosticos="{{ $diagnosticos->toJson() }}"
            :procedimentos="{{ $procedimentos->toJson() }}"
            :prioridades="{{ $prioridades->toJson() }}"
            :veiculos="{{ $veiculos->toJson() }}"
        ></relatorios-e-indicadores>
    </form>
@endsection