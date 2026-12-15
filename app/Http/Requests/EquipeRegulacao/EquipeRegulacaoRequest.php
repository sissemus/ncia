<?php

namespace App\Http\Requests\EquipeRegulacao;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class EquipeRegulacaoRequest extends FormRequest
{
    protected function prepareForValidation()
    {
        if (is_string($this->input('EQUIPE_REGULACAO_TURNO'))) {
            $this->merge(['EQUIPE_REGULACAO_TURNO' => strtoupper(trim($this->input('EQUIPE_REGULACAO_TURNO')))]);
        }
    }

    public function authorize()
    {
        return Auth::check();
    }

    public function rules()
    {
        return [
            "EQUIPE_REGULACAO_ID" => [$this->isMethod('put') ? "required" : "nullable", "integer", "min:1"],
            "EQUIPE_REGULACAO_TURNO" => ["required", "string", "in:SD,SN"],
            "EQUIPE_REGULACAO_DATA" => [$this->isMethod('put') ? "required" : "nullable", "date_format:Y-m-d"],
            "integrantes" => ["required", "array", "min:1"],
            "integrantes.*.USUARIO_ID" => ["required", "integer", "distinct"],
        ];
    }

    public function attributes()
    {
        return [
            "EQUIPE_REGULACAO_ID" => "<b>EQUIPE</b>",
            "EQUIPE_REGULACAO_TURNO" => "<b>TURNO</b>",
            "EQUIPE_REGULACAO_DATA" => "<b>DATA</b>",
            "integrantes" => "<b>INTEGRANTES SELECIONADOS</b>",
            "integrantes.*.USUARIO_ID" => "<b>INTEGRANTE</b>",
        ];
    }
}
