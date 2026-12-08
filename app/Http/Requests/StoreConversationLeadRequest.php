<?php

namespace App\Http\Requests;

class StoreConversationLeadRequest extends StoreLeadRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->can('update', $this->route('conversation'));
    }
}
