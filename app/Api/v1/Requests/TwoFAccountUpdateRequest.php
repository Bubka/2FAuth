<?php

namespace App\Api\v1\Requests;

use App\Rules\IsBase32Encoded;
use App\Rules\IsIconFilename;
use App\Rules\IsValidUtf8;
use App\Rules\IsWithinSecretMaxLength;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Fluent;
use Illuminate\Validation\Validator;

class TwoFAccountUpdateRequest extends FormRequest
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
            'service'   => ['present', 'nullable', 'string', 'regex:/^[^:]+$/i', new IsValidUtf8],
            'account'   => ['required', 'string', 'regex:/^[^:]+$/i', new IsValidUtf8],
            'icon'      => ['present', 'nullable', 'string', new IsIconFilename],
            'group_id'  => 'sometimes|nullable|integer|min:0',
            'otp_type'  => 'required|string|in:totp,hotp,steamtotp',
            'secret'    => ['present', 'string', 'bail', new IsWithinSecretMaxLength, new IsBase32Encoded],
            'digits'    => 'present|integer|between:5,10',
            'algorithm' => 'present|string|in:sha1,sha256,sha512,md5',
            'period'    => 'nullable|integer|min:1',
            'counter'   => 'nullable|integer|min:0',
        ];
    }

    /**
     * Get the "withValidator" validation callables for the request.
     */
    public function withValidator(Validator $validator) : void
    {
        // The account may have to be assign to a specific group.
        // If so, we check if the provided group exists.
        $validator->sometimes('group_id', 'exists:groups,id', function (Fluent $input) {
            return $input['group_id'] > 0;
        });
    }

    /**
     * Prepare the data for validation.
     *
     * @codeCoverageIgnore
     *
     * @return void
     */
    protected function prepareForValidation()
    {
        $this->merge([
            'otp_type'  => is_array($this->otp_type) ? $this->otp_type : strtolower($this->otp_type),
            'algorithm' => is_array($this->algorithm) ? $this->algorithm : strtolower($this->algorithm),
        ]);
    }
}
