<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CadenceUpdateRequest extends FormRequest
{
    /**
     * Day 1 is the first message itself, so steps start on day 2.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'steps' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.day' => ['required', 'integer', 'distinct', 'between:2,365'],
            'steps.*.content' => ['required', 'string', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'steps.required' => 'A cadência precisa de pelo menos uma etapa.',
            'steps.max' => 'A cadência aceita no máximo :max etapas.',
            'steps.*.day.required' => 'Informe o dia.',
            'steps.*.day.integer' => 'O dia deve ser um número inteiro.',
            'steps.*.day.distinct' => 'Há mais de uma etapa neste dia.',
            'steps.*.day.between' => 'O dia deve ficar entre :min e :max.',
            'steps.*.content.required' => 'Informe o texto.',
            'steps.*.content.max' => 'O texto aceita no máximo :max caracteres.',
        ];
    }
}
