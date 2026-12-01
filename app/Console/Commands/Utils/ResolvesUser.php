<?php

namespace App\Console\Commands\Utils;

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
}
