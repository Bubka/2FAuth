<?php

namespace App\Models;

use App\Facades\Settings;
use App\Models\Traits\HasAuthenticationLog;
use App\Models\Traits\WebAuthnManageCredentials;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laragear\WebAuthn\Models\WebAuthnCredential;
use Laragear\WebAuthn\WebAuthnAuthentication;
use Laravel\Passport\Client;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\Token;
use Throwable;

/**
 * App\Models\User
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $last_seen_at
 * @property bool $is_admin
 * @property Collection<array-key,mixed> $preferences
 * @property-read \Illuminate\Database\Eloquent\Collection|Client[] $clients
 * @property-read int|null $clients_count
 * @property-read \Illuminate\Database\Eloquent\Collection|Group[] $groups
 * @property-read int|null $groups_count
 * @property-read DatabaseNotificationCollection<array-key,DatabaseNotification>|DatabaseNotification[] $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection|Token[] $tokens
 * @property-read int|null $tokens_count
 * @property-read \Illuminate\Database\Eloquent\Collection|TwoFAccount[] $twofaccounts
 * @property-read int|null $twofaccounts_count
 * @property-read \Illuminate\Database\Eloquent\Collection|WebAuthnCredential[] $webAuthnCredentials
 * @property-read int|null $web_authn_credentials_count
 * @property string|null $oauth_id
 * @property string|null $oauth_provider
 * @property-read \Illuminate\Database\Eloquent\Collection<int, AuthLog> $authentications
 * @property-read int|null $authentications_count
 * @property-read AuthLog|null $latestAuthentication
 *
 * @method static \Database\Factories\UserFactory factory(...$parameters)
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Client> $oauthApps
 * @property-read int|null $oauth_apps_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TwoFAccountShare> $borrowedTwofaccounts
 * @property-read int|null $borrowed_twofaccounts_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TwoFAccountShare> $sharedTwofaccounts
 * @property-read int|null $shared_twofaccounts_count
 */
#[Fillable(['name', 'email', 'password', 'oauth_id', 'oauth_provider'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference, OAuthenticatable, WebAuthnAuthenticatable, MustVerifyEmail
{
    use HasApiTokens, Notifiable;
    use HasAuthenticationLog;

    /**
     * @use HasFactory<UserFactory>
     */
    use HasFactory;

    use WebAuthnAuthentication, WebAuthnManageCredentials;

    /**
     * The attributes that should be cast.
     *
     * @var array<string,string>
     */
    protected $casts = [
        'email_verified_at'  => 'datetime',
        'password'           => 'hashed',
        'is_admin'           => 'boolean',
        'twofaccounts_count' => 'integer',
        'groups_count'       => 'integer',
    ];

    /**
     * Minimum delay between two automatic sendings of a verification link to the same user
     */
    public const VERIFICATION_LINK_COOLDOWN_MINUTES = 240;

    /**
     * User exposed observable events.
     *
     * These are extra user-defined events observers may subscribe to.
     *
     * @var string[]
     */
    protected $observables = ['demoting'];

    /**
     * Get the user's preferred locale.
     */
    public function preferredLocale() : string
    {
        return strval($this->preferences['lang']);
    }

    /**
     * Scope a query to only include admin users.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeAdmins($query)
    {
        return $query->where('is_admin', true);
    }

    /**
     * Determine if the user is an administrator.
     *
     * @return bool
     */
    public function isAdministrator()
    {
        return $this->is_admin;
    }

    /**
     * Grant administrator permissions to the user.
     */
    public function promoteToAdministrator(bool $promote = true) : bool
    {
        $eventResult = $promote ? $this->fireModelEvent('promoting') : $this->fireModelEvent('demoting');

        if ($promote == false && $eventResult === false) {
            return false;
        }

        $this->is_admin = $promote;

        return true;
    }

    /**
     * Say if the user is the only registered administrator
     *
     * @return bool
     */
    public function isLastAdministrator()
    {
        $admins = User::admins()->get();

        return $admins->contains($this->id) && $admins->count() === 1;
    }

    /**
     * Revoke all the personal access tokens of the user.
     */
    public function revokePersonalAccessTokens() : void
    {
        $this->tokens()
            ->with('client')
            ->where('revoked', false)
            ->get()
            ->filter(fn (Token $token) : bool => $token->client->hasGrantType('personal_access'))
            ->each(fn (Token $token) => $token->revoke());
    }

    /**
     * Reset user password with a 12 chars random string.
     *
     * @return void
     */
    public function resetPassword()
    {
        $this->password = Hash::make(Str::password(12));

        event(new PasswordReset($this));
    }
    
    /**
    * Say if the account has been created through an SSO provider.
    */
    public function isSsoAccount() : bool
    {
        return filled($this->oauth_provider);
    }

    /**
     * Say if the user is barred from using a local password (reset, email+password login).
     *
     * SSO accounts never get a local password, except SSO administrators when SSO is disabled:
     * this is their only way back in, using a reset token generated from the console.
     */
    public function isPasswordUsageForbidden() : bool
    {
        return $this->isSsoAccount() && ! ($this->isAdministrator() && ! Settings::get('enableSso'));
    }

    /**
     * Send the password reset notification.
     *
     * Reset links are never emailed to SSO accounts: the SSO provider is in charge of
     * authenticating them and the email address they hold may be stale.
     * They are never emailed to accounts restricted to security devices either: the mailbox
     * must not be enough to set a password for those, they recover through the WebAuthn recovery.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        if ($this->isSsoAccount()) {
            Log::notice(sprintf('Password reset link not sent to user ID #%s: local password is not allowed for SSO accounts', $this->id));

            return;
        }

        if ($this->usesWebauthnOnly()) {
            Log::notice(sprintf('Password reset link not sent to user ID #%s: the account is restricted to security devices', $this->id));

            return;
        }

        $this->notify((new ResetPassword($token))->locale($this->preferredLocale() == 'browser' ? App::currentLocale() : $this->preferredLocale()));
    }

    /**
     * Say if the app enforces the verification of email addresses.
     * The reverse-proxy guard is never concerned.
     */
    public static function isEmailVerificationEnforced() : bool
    {
        return (bool) config('2fauth.config.enforceEmailVerification')
            && Auth::getDefaultDriver() !== 'reverse-proxy-guard';
    }

    /**
     * Say if the user requires its email to be verified
     */
    public function requiresEmailVerification() : bool
    {
        return self::isEmailVerificationEnforced() && ! $this->isSsoAccount();
    }

    /**
     * Say if the user is free of any email verification restriction: either its
     * address is verified or it is not concerned by the verification.
     */
    public function isEmailVerificationSatisfied() : bool
    {
        return ! $this->requiresEmailVerification() || $this->hasVerifiedEmail();
    }

    /**
     * Scope a query to users free of any email verification restriction.
     * Must stay consistent with isEmailVerificationSatisfied().
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeWithSatisfiedEmailVerification($query)
    {
        if (! self::isEmailVerificationEnforced()) {
            return $query;
        }

        return $query->where(function ($satisfiedQuery) {
            $satisfiedQuery
                ->whereNotNull('email_verified_at')
                ->orWhere(function ($ssoQuery) {
                    $ssoQuery->whereNotNull('oauth_provider')->where('oauth_provider', '!=', '');
                });
        });
    }

    /**
     * Send the email verification notification.
     *
     * Whatever the reason of the sending, it starts the cooldown that prevents automatic sendings
     * (see sendEmailVerificationNotificationUnlessRecent()) from flooding the mailbox.
     *
     * @return void
     */
    public function sendEmailVerificationNotification() : void
    {
        if ($this->requiresEmailVerification()) {
            $this->notify((new VerifyEmail)->locale($this->preferredLocale() == 'browser' ? App::currentLocale() : $this->preferredLocale()));

            Cache::put($this->verificationLinkCooldownKey(), true, now()->addMinutes(self::VERIFICATION_LINK_COOLDOWN_MINUTES));
        }
    }

    /**
     * Send the email verification notification of an unverified user, unless one has been sent recently.
     *
     * Meant for automatic sendings (e.g. when the user signs in). It does nothing for users who are not
     * concerned by the verification or who already verified their address. Returns whether a link has been sent.
     */
    public function sendEmailVerificationNotificationUnlessRecent() : bool
    {
        if (! $this->requiresEmailVerification() || $this->hasVerifiedEmail()) {
            return false;
        }

        // Atomic: concurrent requests cannot both pass
        if (! Cache::add($this->verificationLinkCooldownKey(), true, now()->addMinutes(self::VERIFICATION_LINK_COOLDOWN_MINUTES))) {
            return false;
        }

        try {
            $this->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            // Nothing has been sent: the next attempt must not be held back
            Cache::forget($this->verificationLinkCooldownKey());

            throw $e;
        }

        return true;
    }

    /**
     * Forget that a verification link has been sent to the user recently
     */
    public function resetVerificationLinkCooldown() : void
    {
        Cache::forget($this->verificationLinkCooldownKey());
    }

    /**
     * Cache key of the cooldown between two automatic sendings of a verification link
     */
    private function verificationLinkCooldownKey() : string
    {
        return 'verification-link-sent:' . $this->getKey();
    }

    /**
     * Get the email change request of the user.
     * 
     * @return HasOne<EmailChangeRequest, $this>
     */
    public function emailChangeRequest() : HasOne
    {
        return $this->hasOne(EmailChangeRequest::class);
    }

    /**
     * Get the WebAuthn recovery codes of the user.
     *
     * @return HasMany<WebauthnRecoveryCode, $this>
     */
    public function webauthnRecoveryCodes() : HasMany
    {
        return $this->hasMany(WebauthnRecoveryCode::class);
    }

    /**
     * Say if the account can only sign in using a security device.
     */
    public function usesWebauthnOnly() : bool
    {
        return filter_var($this->preferences['useWebauthnOnly'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Route mail notifications to the new address when a confirmation of email change is sent.
     * Any other mail notification goes to the current address.
     */
    public function routeNotificationForMail(mixed $notification = null) : string
    {
        return $notification instanceof ConfirmEmailChange ? $notification->newEmail : $this->email;
    }

    /**
     * Get Preferences attribute
     *
     * @param  string  $value
     * @return Collection<array-key, mixed>
     */
    public function getPreferencesAttribute($value)
    {
        $preferences = collect(config('2fauth.preferences'))->merge(json_decode($value));  /** @phpstan-ignore-line */

        return $preferences;
    }

    /**
     * set Email attribute
     *
     * @param  string  $value
     */
    public function setEmailAttribute($value) : void
    {
        $this->attributes['email'] = strtolower($value);
    }

    /**
     * Returns an WebAuthnAuthenticatable user from a given Credential ID.
     */
    public static function getFromCredentialId(string $id) : ?WebAuthnAuthenticatable
    {
        return static::whereHas(
            'webauthnCredentials',
            static function ($query) use ($id) {
                return $query->whereKey($id);
            }
        )->first();
    }

    /**
     * Get the TwoFAccounts of the user.
     *
     * @return HasMany<TwoFAccount, $this>
     */
    public function twofaccounts()
    {
        return $this->hasMany(TwoFAccount::class);
    }

    /**
     * Get the Groups of the user.
     *
     * @return HasMany<Group, $this>
     */
    public function groups()
    {
        return $this->hasMany(Group::class);
    }

    /**
     * Get the favorite twofaccounts of the user.
     *
     * @return HasMany<TwoFAccountUserFavorite, $this>
     */
    public function favorites()
    {
        return $this->hasMany(TwoFAccountUserFavorite::class);
    }

    /**
     * Determine if the user has favorited the given TwoFAccount.
     */
    public function hasFavorite(TwoFAccount $twofaccount) : bool
    {
        return $this->favorites()
            ->where('twofaccount_id', $twofaccount->id)
            ->exists();
    }

    /**
     * Get TwoFAccount shared by the user.
     *
     * @return HasMany<TwoFAccountShare, $this>
     */
    public function sharedTwofaccounts()
    {
        $query = $this->hasMany(TwoFAccountShare::class, 'created_by_user_id');

        if (! Settings::get('enableSharing')) {
            return $query->where('id', -1); // Return empty result if sharing is disabled
        }

        if (! Settings::get('enableAllUsersSharingScope')) {
            $query->where('scope', '!=', TwoFAccountShare::SCOPE_ALL_USERS); // Exclude all users shares
        }

        return $query;
    }

    /**
     * Get TwoFAccounts shared with the user.
     *
     * @return HasMany<TwoFAccountShare, $this>
     */
    public function borrowedTwofaccounts()
    {
        $query = $this->hasMany(TwoFAccountShare::class, 'shared_with_user_id');

        if (! Settings::get('enableSharing')) {
            return $query->where('id', -1); // Return empty result if sharing is disabled
        }

        if (! Settings::get('enableAllUsersSharingScope')) {
            $query->where('scope', '!=', TwoFAccountShare::SCOPE_ALL_USERS); // Exclude all users shares
        }

        return $query;
    }

    /**
     * Determine if the user has shared the given TwoFAccount.
     */
    public function isSharing(TwoFAccount $twofaccount) : bool
    {
        return $this->sharedTwofaccounts()
            ->where('twofaccount_id', $twofaccount->id)
            ->exists();
    }

    /**
     * Compare 2 Users
     */
    public function equals(self $other) : bool
    {
        return $this->name === $other->name &&
            $this->email === $other->email &&
            $this->oauth_id == $other->oauth_id &&
            $this->oauth_provider == $other->oauth_provider;
    }
}
