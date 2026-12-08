<?php

namespace App\Http\Requests\Settings;

use App\Models\CompanyKnowledge;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CompanyKnowledgeDocumentStoreRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', 'mimes:pdf', 'max:'.CompanyKnowledge::MAX_PDF_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $tooLarge = 'O PDF passa do limite de '.intdiv(CompanyKnowledge::MAX_PDF_KILOBYTES, 1024).' MB.';

        return [
            'file.required' => 'Escolha um arquivo PDF.',
            'file.mimes' => 'Envie um arquivo PDF.',
            'file.max' => $tooLarge,
            // PHP itself refused the upload, most often for its size.
            'file.uploaded' => $tooLarge,
        ];
    }
}
