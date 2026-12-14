<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class ListSsoUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:list-sso-users';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List user accounts linked to an SSO provider with their external account ID';

    /**
     * Execute the console command.
     */
    public function handle() : int
    {
        $users = User::query()
            ->withCount('twofaccounts')
            ->whereNotNull('oauth_provider')
            ->where('oauth_provider', '!=', '')
            ->orderBy('id')
            ->get();

        if ($users->isEmpty()) {
            $this->info('No accounts linked to an SSO provider found');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Email', 'Provider', 'External account ID', '2FA items', 'Administrator', 'Created at', 'Last seen at'],
            $users->map(fn (User $user) => [
                $user->id,
                $user->name,
                $user->email,
                $user->oauth_provider,
                $user->oauth_id,
                $user->twofaccounts_count ?? 0,
                $user->isAdministrator() ? 'yes' : 'no',
                $user->created_at,
                $user->last_seen_at,
            ])->all()
        );

        return self::SUCCESS;
    }
}
