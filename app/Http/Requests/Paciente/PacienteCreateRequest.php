<?php

namespace App\Http\Requests\Paciente;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class PacienteCreateRequest extends FormRequest
{
    public function authorize()
    {
        return Auth::check();
    }

    public function rules()
    {
        return [
            "PACIENTE_NOME" => ["required", "string", "max:150", "not_regex:/\d/"],
            "PACIENTE_NOME_SOCIAL" => ["nullable", "string", "max:150", "not_regex:/\d/"],
            "PACIENTE_CPF" => ["required", "cpf", Rule::unique("PACIENTE", "PACIENTE_CPF")],
            "PACIENTE_DT_NASCIMENTO" => ["required", "date", "before_or_equal:today"],
            "TG_SEXO_ID" => ["required", "integer"],
        ];
    }

    public function attributes()
    {
        return [
            "PACIENTE_ID" => "<b>PACIENTE ID</b>",
            "PACIENTE_NOME" => "<b>NOME COMPLETO</b>",
            "PACIENTE_NOME_SOCIAL" => "<b>NOME SOCIAL</b>",
            "PACIENTE_CPF" => "<b>CPF</b>",
            "PACIENTE_DT_NASCIMENTO" => "<b>DATA DE NASCIMENTO</b>",
            "TG_SEXO_ID" => "<b>SEXO AO NASCIMENTO</b>",
        ];
    }

    public function messages()
    {
        return [
            "PACIENTE_NOME.not_regex" => "O campo :attribute não pode conter números.",
            "PACIENTE_NOME_SOCIAL.not_regex" => "O campo :attribute não pode conter números.",
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            "PACIENTE_CPF" => $this->PACIENTE_CPF ? preg_replace("/\D/", "", $this->PACIENTE_CPF) : null
        ]);
    }
}
