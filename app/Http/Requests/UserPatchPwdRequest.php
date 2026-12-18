<?php

namespace App\Http\Requests;

use App\Rules\IsWithinHasherLimit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class UserPatchPwdRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'currentPassword' => 'required',
            'password'        => ['required', 'confirmed', 'string', 'min:8', new IsWithinHasherLimit],
        ];
    }
}
