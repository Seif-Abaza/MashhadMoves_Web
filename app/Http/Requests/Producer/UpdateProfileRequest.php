<?php

namespace App\Http\Requests\Producer;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

final class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => (int) Auth::guard('producer')->id()]);
    }

    public function rules(): array
    {
        $id = $this->input('id');

        return [
            'id' => 'required',
            'user_name' => 'required|unique:tbl_producer,user_name,'.$id,
            'full_name' => 'required|min:2',
            'type' => 'nullable|in:'.implode(',', producer_types()),
            'email' => 'required|email|unique:tbl_producer,email,'.$id,
            'mobile_number' => 'required|numeric|unique:tbl_producer,mobile_number,'.$id,
            'image' => 'image|mimes:jpeg,png,jpg,webp',
            'telegram_id' => 'nullable|string|max:20|regex:/^\d{5,15}$/',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        abort(response()->json([
            'status' => 400,
            'errors' => $validator->errors()->all(),
        ], 400));
    }
}
