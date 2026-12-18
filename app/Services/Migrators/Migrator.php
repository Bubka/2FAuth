<?php

namespace App\Services\Migrators;

use App\Exceptions\MigrationLimitExceededException;
use App\Models\TwoFAccount;
use Illuminate\Support\Collection;

abstract class Migrator
{
    /**
     * Convert migration data to a 2FAccounts collection.
     *
     * @return Collection<int|string, TwoFAccount> The converted accounts
     */
    abstract public function migrate(mixed $migrationPayload) : Collection;

    /**
     * Maximum number of accounts accepted in a single migration resource.
     */
    protected function maxAccounts() : int
    {
        return max(1, intval(config('2fauth.config.migrationMaxAccounts')));
    }

    /**
     * Ensure a decoded collection of items does not exceed the accounts limit.
     *
     * @throws MigrationLimitExceededException
     */
    protected function assertItemCountWithinLimit(mixed $items) : void
    {
        if (is_countable($items) && count($items) > $this->maxAccounts()) {
            throw new MigrationLimitExceededException((string) $this->maxAccounts());
        }
    }

    /**
     * Pad a string to 8 chars min
     *
     * @return string The padded string
     */
    protected function padToValidBase32Secret(string $string)
    {
        return str_pad($string, 8, '=');
    }
}
