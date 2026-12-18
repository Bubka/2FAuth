<?php

namespace App\Http\Requests;

use App\Rules\ComplyWithEmailRestrictionPolicy;
use App\Rules\IsWithinHasherLimit;
use Illuminate\Foundation\Http\FormRequest;

class SsoConversionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'token'         => 'required|string',
            'current_email' => 'required|email',
            'email'         => [
                'required',
                'string',
                'email',
                'max:191',
                new ComplyWithEmailRestrictionPolicy,
            ],
            'password'      => ['required', 'confirmed', 'string', 'min:8', new IsWithinHasherLimit],
        ];
    }
}
