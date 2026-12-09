<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CompanyKnowledgeUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request. The size ceiling
     * covers the PDFs too, so it is checked when saving.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content' => ['present', 'nullable', 'string'],
        ];
    }

    /**
     * A textarea sends CRLF, which would count each line break twice.
     */
    protected function prepareForValidation(): void
    {
        $content = $this->input('content');

        if (is_string($content)) {
            $this->merge(['content' => str_replace("\r\n", "\n", $content)]);
        }
    }
}
