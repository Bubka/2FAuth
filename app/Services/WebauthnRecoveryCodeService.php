<?php

namespace App\Services;

use App\Models\User;
use App\Models\WebauthnRecoveryCode;
use Illuminate\Support\Facades\DB;

class WebauthnRecoveryCodeService
{
    /**
     * Characters allowed in a code, ambiguous ones (0/O, 1/I/L) excluded
     */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const GROUP_LENGTH = 4;

    private const GROUP_COUNT = 4;

    /**
     * Hash a recovery code the way it is stored.
     * Codes carry enough entropy to be stored with a fast hash.
     */
    public static function hash(string $code) : string
    {
        return hash('sha256', self::normalize($code));
    }

    /**
     * Normalize a code typed by a user (case, spaces and dashes are not significant).
     */
    public static function normalize(string $code) : string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $code) ?? '');
    }

    /**
     * Generate a new set of recovery codes for the user, replacing the previous one.
     *
     * @return string[] The codes in clear text. They are never retrievable afterwards.
     */
    public function generateFor(User $user) : array
    {
        $codes = [];

        for ($i = 0; $i < (int) config('2fauth.webauthnRecovery.codeCount'); $i++) {
            $codes[] = $this->makeCode();
        }

        DB::transaction(function () use ($user, $codes) {
            $user->webauthnRecoveryCodes()->delete();

            foreach ($codes as $code) {
                $user->webauthnRecoveryCodes()->create(['code_hash' => self::hash($code)]);
            }
        });

        return $codes;
    }

    /**
     * Consume a recovery code. A code can be consumed only once, even when
     * several requests submit it at the same time.
     */
    public function consume(User $user, string $code) : bool
    {
        if (self::normalize($code) === '') {
            return false;
        }

        return WebauthnRecoveryCode::query()
            ->where('user_id', $user->id)
            ->where('code_hash', self::hash($code))
            ->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }

    /**
     * Get the number of codes the user can still use.
     */
    public function remainingCount(User $user) : int
    {
        return $user->webauthnRecoveryCodes()->unused()->count();
    }

    /**
     * Delete all the recovery codes of the user.
     */
    public function purge(User $user) : void
    {
        $user->webauthnRecoveryCodes()->delete();
    }

    /**
     * Delete the recovery codes of the user when no security device remains.
     */
    public function purgeIfNoCredentialLeft(User $user) : void
    {
        if (blank($user->webAuthnCredentials()->WhereEnabled()->get())) {
            $this->purge($user);
        }
    }

    /**
     * Build a random code like XXXX-XXXX-XXXX-XXXX
     */
    private function makeCode() : string
    {
        $groups = [];
        $max    = strlen(self::ALPHABET) - 1;

        for ($g = 0; $g < self::GROUP_COUNT; $g++) {
            $group = '';

            for ($c = 0; $c < self::GROUP_LENGTH; $c++) {
                $group .= self::ALPHABET[random_int(0, $max)];
            }

            $groups[] = $group;
        }

        return implode('-', $groups);
    }
}
