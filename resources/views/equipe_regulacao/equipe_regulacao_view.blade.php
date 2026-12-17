@extends('layouts.app')

@section('content')
    <equipe-regulacao-view :plantao-vigente='@json($plantaoVigente)'
        :pode-editar='@json($podeEditar)'></equipe-regulacao-view>
@endsection
