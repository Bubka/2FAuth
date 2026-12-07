<?php

namespace App\Api\v1\Resources;

use App\Facades\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * @property mixed $id
 * @property string $name
 * @property string $email
 * @property string $oauth_provider
 * @property Collection<array-key, mixed> $preferences
 * @property array<string, string> $appSettings
 * @property string $is_admin
 * @property string $email_verification_satisfied
 * @property Carbon|null $email_verified_at
 * @property \App\Models\EmailChangeRequest|null $emailChangeRequest
 * 
 * @method bool isEmailVerificationSatisfied()
 * 
 * @see \App\Models\User
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'id'                           => $this->id,
            'name'                         => $this->name,
            'email'                        => $this->email,
            'oauth_provider'               => $this->oauth_provider,
            'authenticated_by_proxy'       => Auth::getDefaultDriver() === 'reverse-proxy-guard',
            'preferences'                  => $this->preferences,
            'appSettings'                  => Settings::forRegularUser(),
            'is_admin'                     => $this->is_admin,
            'email_verification_satisfied' => $this->isEmailVerificationSatisfied(),
            'pending_email'                => $this->emailChangeRequest?->email,
        ];
    }
}
