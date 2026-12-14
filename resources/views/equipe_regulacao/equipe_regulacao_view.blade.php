@extends('layouts.app')

@section('content')
    <equipe-regulacao-view :plantao-vigente='@json($plantaoVigente)'></equipe-regulacao-view>
@endsection
