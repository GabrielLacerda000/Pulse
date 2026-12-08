<?php

namespace App\Http\Requests;

use App\Concerns\RequiresGatewayOwnership;
use App\Models\Suggestion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ApproveSuggestionRequest extends FormRequest
{
    use RequiresGatewayOwnership;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $suggestion = $this->route('suggestion');

        return $suggestion instanceof Suggestion
            && $this->user()?->can('update', $suggestion) === true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The draft, as it is or as the User edited it.
            'content' => ['required', 'string', 'max:4096'],
        ];
    }
}
