<?php

namespace App\Http\Requests;

class StoreConversationRequest extends StoreMessageRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'producer_id' => 'required|exists:tbl_producer,id',
        ]);
    }
}
