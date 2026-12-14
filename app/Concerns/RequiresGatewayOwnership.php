<?php

namespace App\Concerns;

use App\Services\PulseWppClient;
use Closure;
use Illuminate\Contracts\Validation\Validator;

/**
 * For requests that send a message right away: refused before anything changes
 * when the gateway belongs to another User.
 */
trait RequiresGatewayOwnership
{
    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(PulseWppClient $client): array
    {
        return [
            function (Validator $validator) use ($client): void {
                if (! $client->ownsConnection((int) $this->user()?->id)) {
                    $validator->errors()->add('content', __(PulseWppClient::NOT_OWNER_MESSAGE));
                }
            },
        ];
    }
}
