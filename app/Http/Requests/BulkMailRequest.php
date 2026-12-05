<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkMailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $labelActions = ['label_add', 'label_remove'];
        $isLabelAction = in_array($this->input('action'), $labelActions, true);

        return [
            'threads' => ['required', 'array', 'min:1'],
            'threads.*' => ['integer', 'exists:mail_threads,id'],
            'action' => [
                'required',
                'in:mark_read,mark_unread,archive,trash,restore,spam,unspam,star,unstar,important,unimportant,snooze,unsnooze,label_add,label_remove',
            ],
            'until' => $this->input('action') === 'snooze' ? ['required', 'date'] : ['nullable', 'date'],
            'label_id' => $isLabelAction
                ? ['required', 'integer', 'exists:mail_labels,id']
                : ['nullable', 'integer', 'exists:mail_labels,id'],
        ];
    }
}
