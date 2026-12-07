<?php

namespace App\Api\v1\Requests;

use App\Models\TwoFAccount;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TwoFAccountTransferOwnershipRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize() : bool
    {
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules() : array
    {
        return [
            'new_owner_id'     => 'required|integer|exists:users,id',
            'confirm_password' => [
                'nullable',
                'string',
                Rule::requiredIf(
                    Auth::getDefaultDriver() !== 'reverse-proxy-guard'
                    && ! $this->user()?->isPasswordUsageForbidden()
                ),
            ],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator(Validator $validator) : void
    {
        $validator->after(function (Validator $validator) {
            /** @var TwoFAccount|null $twofaccount */
            $twofaccount = $this->route('twofaccount');

            if (! $twofaccount) {
                return;
            }

            if ((int) $this->input('new_owner_id') === (int) $twofaccount->user_id) {
                $validator->errors()->add('new_owner_id', __('validation.not_current_owner'));
            }

            $newOwner = User::find($this->input('new_owner_id'));

            if ($newOwner && ! $newOwner->isEmailVerificationSatisfied()) {
                $validator->errors()->add('new_owner_id', __('error.recipient_email_not_verified'));
            }
        });
    }
}
