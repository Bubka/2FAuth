<?php

use App\Facades\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Determine if this migration should run.
     *
     * @return bool
     */
    public function shouldRun(): bool
    {
        return ! app()->environment('testing');
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isEncrypted = (bool) Settings::get('useEncryption');

        // Labels containing malformed UTF-8 sequences break the JSON serialization of account listings
        DB::table('twofaccounts')
            ->select(['id', 'account', 'service'])
            ->orderBy('id')
            ->each(function ($account) use ($isEncrypted) {
                $updates = [];

                foreach (['account', 'service'] as $column) {
                    $scrubbed = $this->scrub($account->{$column}, $isEncrypted);

                    if (! is_null($scrubbed)) {
                        $updates[$column] = $scrubbed;
                    }
                }

                if ($updates) {
                    DB::table('twofaccounts')->where('id', $account->id)->update($updates);

                    Log::warning(sprintf('Migration: malformed UTF-8 sequences replaced in account #%s', $account->id));
                }
            });
    }

    /**
     * Returns the value to store when the given stored value contains malformed UTF-8
     * sequences, or null when no change is needed.
     */
    private function scrub(?string $stored, bool $isEncrypted) : ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }

        if ($isEncrypted) {
            try {
                $plain = Crypt::decryptString($stored);
            } catch (\Exception $ex) {
                // Undecipherable values are left untouched
                return null;
            }
        } else {
            $plain = $stored;
        }

        if (mb_check_encoding($plain, 'UTF-8')) {
            return null;
        }

        $plain = mb_scrub($plain);

        return $isEncrypted ? Crypt::encryptString($plain) : $plain;
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
