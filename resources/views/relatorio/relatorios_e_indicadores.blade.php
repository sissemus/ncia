@extends('layouts.app')
@section('content')
    <relatorios-e-indicadores
        :unidades="{{ $unidades->toJson() }}"
        :diagnosticos="{{ $diagnosticos->toJson() }}"
        :procedimentos="{{ $procedimentos->toJson() }}"
        :prioridades="{{ $prioridades->toJson() }}"
        :situacoes="{{ $situacoes->toJson() }}"
        :veiculos="{{ $veiculos->toJson() }}"
    ></relatorios-e-indicadores>
@endsection
