<?php

namespace App\Http\Requests;

use App\Services\MailUserResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMailLabelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = (new MailUserResolver())->resolve();

        $unique = Rule::unique('mail_labels', 'name')
            ->where(fn ($query) => $query
                ->where('user_type', $user->type())
                ->where('user_id', $user->id()));

        $label = $this->route('label');
        if ($label !== null) {
            $unique->ignore($label->id);
        }

        return [
            'name' => ['required', 'string', 'max:60', $unique],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
