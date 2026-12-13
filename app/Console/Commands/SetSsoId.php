<?php

namespace App\Console\Commands;

use App\Console\Commands\Utils\ResolvesUser;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SetSsoId extends Command
{
    use ResolvesUser;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:set-sso-id {user : The ID or the email of the SSO account} {oauth_id : The external account ID, exactly as issued by the SSO provider}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set the external account ID of an SSO account, e.g. when the SSO provider changed its case';

    /**
     * Execute the console command.
     */
    public function handle() : int
    {
        $user = $this->resolveUser($this->argument('user'));

        if (! $user) {
            $this->error('User not found');

            return self::FAILURE;
        }

        if (! $user->isSsoAccount()) {
            $this->error('This account is not linked to an SSO provider');

            return self::FAILURE;
        }

        $oauthId = (string) $this->argument('oauth_id');

        if (blank($oauthId)) {
            $this->error('The external account ID cannot be empty');

            return self::FAILURE;
        }

        // The ID is case-sensitive: the exact match is checked in PHP whatever the DB collation is
        $isAlreadyUsed = User::query()
            ->where(DB::raw('LOWER(oauth_id)'), strtolower($oauthId))
            ->where(DB::raw('LOWER(oauth_provider)'), strtolower($user->oauth_provider))
            ->where('id', '!=', $user->id)
            ->get()
            ->contains(fn (User $other) => $other->oauth_id === $oauthId);

        if ($isAlreadyUsed) {
            $this->error('This external account ID is already linked to another account');

            return self::FAILURE;
        }

        $user->oauth_id = $oauthId;
        $user->save();

        Log::notice(sprintf('External account ID of user ID #%s changed using the console', $user->id));
        $this->info(sprintf('External account ID of user #%s set to %s', $user->id, $user->oauth_id));

        return self::SUCCESS;
    }
}
