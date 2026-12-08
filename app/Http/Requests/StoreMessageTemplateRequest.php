<?php

namespace App\Http\Requests;

use App\Concerns\MessageTemplateValidationRules;
use App\Models\MessageTemplate;
use Illuminate\Foundation\Http\FormRequest;

class StoreMessageTemplateRequest extends FormRequest
{
    use MessageTemplateValidationRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', MessageTemplate::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->messageTemplateRules();
    }
}
