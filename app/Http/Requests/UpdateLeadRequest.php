<?php

namespace App\Http\Requests;

use App\Concerns\LeadValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLeadRequest extends FormRequest
{
    use LeadValidationRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('lead'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->leadRules(),
            // Asked only when the phone changes; unanswered means yes.
            'phone_correction' => ['sometimes', 'boolean'],
        ];
    }
}
