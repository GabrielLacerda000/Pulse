<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AutomaticFollowUpUpdateRequest extends FormRequest
{
    /**
     * An unchecked box is not submitted.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['automatic_for_all' => $this->boolean('automatic_for_all')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'automatic_for_all' => ['required', 'boolean'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'daily_limit' => ['required', 'integer', 'between:1,500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'start_time.required' => 'Informe o horário de início.',
            'start_time.date_format' => 'Use o formato 00:00.',
            'end_time.required' => 'Informe o horário de fim.',
            'end_time.date_format' => 'Use o formato 00:00.',
            'end_time.after' => 'O fim deve ser depois do início.',
            'daily_limit.required' => 'Informe o limite diário.',
            'daily_limit.integer' => 'O limite deve ser um número inteiro.',
            'daily_limit.between' => 'O limite deve ficar entre :min e :max.',
        ];
    }
}
