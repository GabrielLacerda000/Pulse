<?php

namespace App\Concerns;

use App\Actions\NormalizeWebsiteAction;

trait LeadValidationRules
{
    protected function prepareForValidation(): void
    {
        $website = $this->input('website');

        if (is_string($website)) {
            $this->merge(['website' => app(NormalizeWebsiteAction::class)->execute($website)]);
        }
    }

    /**
     * Get the validation rules used to validate a lead's manual fields.
     *
     * @return array<string, array<int, string>>
     */
    protected function leadRules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url'],
            'instagram' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
