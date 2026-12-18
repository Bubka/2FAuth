<?php

namespace App\Api\v1\Requests;

use App\Models\User;
use App\Rules\ComplyWithEmailRestrictionPolicy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserManagerEmailRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return Auth::user()->isAdministrator();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:191',
                $this->isNotUsedByAnotherAccount(...),
                new ComplyWithEmailRestrictionPolicy,
            ],
        ];
    }

    /**
     * Prepare the data for validation.
     *
     * @return void
     */
    protected function prepareForValidation()
    {
        $this->merge([
            'email' => is_array($this->email) ? $this->email : strtolower(trim((string) $this->email)),
        ]);
    }

    /**
     * Ensure the address is not used by another account, whatever the case of the stored address.
     *
     * The stored addresses of old accounts may not be lowercased, and some databases compare them
     * case-sensitively: the comparison is done on the lowercased address, like 2fauth:find-duplicate-emails.
     */
    protected function isNotUsedByAnotherAccount(string $attribute, mixed $value, Closure $fail) : void
    {
        if (! is_string($value)) {
            return;
        }

        /** @var User $user */
        $user = $this->route('user');

        $other = User::query()
            ->where(DB::raw('LOWER(email)'), strtolower($value))
            ->where('id', '!=', $user->id)
            ->first();

        if ($other) {
            $fail(__('error.email_already_used_by_another_account', ['id' => $other->id, 'name' => $other->name]));
        }
    }
}
