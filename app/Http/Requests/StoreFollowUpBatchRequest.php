<?php

namespace App\Http\Requests;

use App\Concerns\SendDelayValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StoreFollowUpBatchRequest extends FormRequest
{
    use SendDelayValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->sendDelayRules(),
            'lead_ids' => ['required', 'array', 'min:1'],
            'lead_ids.*' => ['distinct', 'integer', Rule::exists('leads', 'id')->where('user_id', Auth::id())],
        ];
    }
}
