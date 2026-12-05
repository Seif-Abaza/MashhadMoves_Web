<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesMailRecipients;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReplyMailRequest extends FormRequest
{
    use ValidatesMailRecipients;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode' => ['nullable', 'in:reply,reply_all,forward'],
            'to' => ['nullable', 'array'],
            'to.*.type' => ['required', 'in:admin,producer,user'],
            'to.*.id' => ['required', 'integer', 'min:1'],
            'cc' => ['nullable', 'array'],
            'cc.*.type' => ['required', 'in:admin,producer,user'],
            'cc.*.id' => ['required', 'integer', 'min:1'],
            'bcc' => ['nullable', 'array'],
            'bcc.*.type' => ['required', 'in:admin,producer,user'],
            'bcc.*.id' => ['required', 'integer', 'min:1'],
            'body_html' => ['required', 'string'],
            'priority' => ['nullable', 'in:high,normal,low'],
            'read_receipt' => ['nullable', 'boolean'],
            'include_attachments' => ['nullable', 'boolean'],
            'attachment_ids' => ['nullable', 'array'],
            'attachment_ids.*' => ['integer', 'exists:mail_attachments,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateMailRecipients($validator);

            if ($this->input('mode') === 'forward' && empty($this->input('to'))) {
                $validator->errors()->add('to', __('validation.required', ['attribute' => 'to']));
            }
        });
    }
}
