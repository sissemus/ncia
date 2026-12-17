@extends('layouts.app')

@section('content')
    <equipe-view :tipos-profissional='@json($tiposProfissional)'
                 :profissionais='@json($profissionais)'
                 :tipos-veiculo='@json($tiposVeiculo)'
                 :pode-trocar-plantao='@json($podeTrocarPlantao)'
                 :pode-editar='@json($podeEditar)'
    ></equipe-view>
    
@endsection