<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesMailRecipients;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DraftMailRequest extends FormRequest
{
    use ValidatesMailRecipients;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'draft_id' => ['nullable', 'integer', 'exists:mails,id'],
            'to' => ['nullable', 'array'],
            'to.*.type' => ['required', 'in:admin,producer,user'],
            'to.*.id' => ['required', 'integer', 'min:1'],
            'cc' => ['nullable', 'array'],
            'cc.*.type' => ['required', 'in:admin,producer,user'],
            'cc.*.id' => ['required', 'integer', 'min:1'],
            'bcc' => ['nullable', 'array'],
            'bcc.*.type' => ['required', 'in:admin,producer,user'],
            'bcc.*.id' => ['required', 'integer', 'min:1'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body_html' => ['nullable', 'string'],
            'priority' => ['nullable', 'in:high,normal,low'],
            'attachment_ids' => ['nullable', 'array'],
            'attachment_ids.*' => ['integer', 'exists:mail_attachments,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => $this->validateMailRecipients($validator));
    }
}
