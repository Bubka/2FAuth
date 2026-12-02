<?php

namespace App\Console\Commands\Utils;

use App\Facades\Settings;
use App\Models\User;

trait ResolvesUser
{
    /**
     * Find a user from its ID or its email address.
     */
    protected function resolveUser(string $identifier) : ?User
    {
        return str_contains($identifier, '@')
            ? User::whereEmail(strtolower($identifier))->first()
            : User::find((int) $identifier);
    }

    /**
     * Find the administrator to recover from its ID or its email address.
     *
     * Only SSO administrators are eligible, and only while SSO is disabled: they are the only ones who
     * cannot recover access by themselves. An error is reported to the console when no one is eligible.
     */
    protected function resolveRecoverableAdministrator(string $identifier) : ?User
    {
        $user = $this->resolveUser($identifier);

        if (! $user) {
            $this->error('User not found');

            return null;
        }

        if (! $user->isAdministrator() || ! $user->isSsoAccount()) {
            $this->error('Only administrator accounts linked to an SSO provider are eligible to this command');

            return null;
        }

        if (Settings::get('enableSso')) {
            $this->error('SSO is enabled: disable it first (using the admin panel or 2fauth:disable-sso)');

            return null;
        }

        return $user;
    }
}
