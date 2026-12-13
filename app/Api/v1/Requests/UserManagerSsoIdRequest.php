<?php

namespace App\Api\v1\Requests;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserManagerSsoIdRequest extends FormRequest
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
            'oauth_id' => [
                'required',
                'string',
                'max:200',
                $this->isNotUsedByAnotherAccount(...),
            ],
        ];
    }

    /**
     * Ensure the external account ID is not already linked to another account of the same provider.
     *
     * The ID is case-sensitive: the exact match is checked in PHP whatever the DB collation is.
     */
    protected function isNotUsedByAnotherAccount(string $attribute, mixed $value, Closure $fail) : void
    {
        /** @var User $user */
        $user = $this->route('user');

        $isUsed = User::query()
            ->where(DB::raw('LOWER(oauth_id)'), strtolower((string) $value))
            ->where(DB::raw('LOWER(oauth_provider)'), strtolower((string) $user->oauth_provider))
            ->where('id', '!=', $user->id)
            ->get()
            ->contains(fn (User $other) => $other->oauth_id === $value);

        if ($isUsed) {
            $fail(__('error.sso_id_already_used'));
        }
    }
}
