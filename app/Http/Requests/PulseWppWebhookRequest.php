<?php

namespace App\Http\Requests;

use App\Concerns\LogsStructuredEvents;
use App\Enums\MessageDirection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * An event Pulse cannot use is acknowledged and dropped: pulse-wpp retries
 * every non-2xx response forever, so rejecting it would only loop. Groups and
 * status broadcasts fail the phone rule, since they are not phone numbers.
 */
class PulseWppWebhookRequest extends FormRequest
{
    use LogsStructuredEvents;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'eventId' => ['required', 'string', 'max:255'],
            'messageId' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^\d{8,15}$/'],
            'direction' => ['required', Rule::enum(MessageDirection::class)],
            'origin' => ['required', 'string'],
            'type' => ['required', 'string'],
            'text' => ['nullable', 'string'],
            'timestamp' => ['required', 'date'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->logEvent('whatsapp.webhook.ignored', [
            'invalid_fields' => $validator->errors()->keys(),
        ], 'notice');

        throw new HttpResponseException(response()->noContent());
    }
}
