<?php

namespace App\Http\Requests;

use App\Concerns\RequiresGatewayOwnership;
use App\Models\Conversation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreConversationMessageRequest extends FormRequest
{
    use RequiresGatewayOwnership;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation instanceof Conversation
            && $this->user()?->can('reply', $conversation) === true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:4096'],
            // One per typed message, so that a repeated request sends once.
            'submission_id' => ['nullable', 'string', 'max:64'],
        ];
    }
}
