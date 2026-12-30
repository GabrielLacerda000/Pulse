<?php

namespace App\Http\Requests;

use App\Actions\NormalizePhoneAction;
use App\Actions\UpdateLeadAction;
use App\Concerns\LeadValidationRules;
use App\Models\Lead;
use Closure;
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
    public function rules(UpdateLeadAction $updateLead): array
    {
        $rules = $this->leadRules();
        $phone = $this->input('phone');
        $isLeavingNumber = ($phone === null || is_string($phone))
            && $updateLead->abandonedPhones($this->lead(), $this->only('phone')) !== [];

        return [
            ...$rules,
            'phone' => [...$rules['phone'], $this->completeWhenChanged(...)],
            // Never assumed: a Phone correction erases the Lead's history.
            'phone_correction' => [$isLeavingNumber ? 'required' : 'sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone_correction.required' => 'Responda se o número antigo estava errado.'];
    }

    private function lead(): Lead
    {
        $lead = $this->route('lead');
        abort_unless($lead instanceof Lead, 404);

        return $lead;
    }

    /**
     * A phone already saved incomplete does not block the rest of the edit.
     */
    private function completeWhenChanged(string $attribute, mixed $phone, Closure $fail): void
    {
        $digits = fn (?string $value): string => (string) preg_replace('/\D+/', '', (string) $value);

        if (! is_string($phone) || $digits($phone) === $digits($this->lead()->phone)) {
            return;
        }

        if (app(NormalizePhoneAction::class)->execute($phone) === null) {
            $fail('Informe o telefone completo, com DDD.');
        }
    }
}
