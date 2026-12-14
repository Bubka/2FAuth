<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class FindDuplicateEmails extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:find-duplicate-emails';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List user accounts whose emails only differ by case';

    /**
     * Execute the console command.
     */
    public function handle() : int
    {
        /** @var Collection<string, Collection<int, User>> $groups */
        $groups = User::query()
            ->withCount('twofaccounts')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (User $user) => strtolower($user->email))
            ->filter(fn (Collection $users) => $users->count() > 1);

        if ($groups->isEmpty()) {
            $this->info('No accounts with case-colliding emails found');

            return self::SUCCESS;
        }

        $this->warn(sprintf('%d email(s) shared by several accounts, check them and delete or rename the unwanted ones:', $groups->count()));

        foreach ($groups as $users) {
            $this->table(
                ['ID', 'Name', 'Email', '2FA items', 'Administrator', 'Created at', 'Last seen at'],
                $users->map(fn (User $user) => [
                    $user->id,
                    $user->name,
                    $user->email,
                    $user->twofaccounts_count ?? 0,
                    $user->isAdministrator() ? 'yes' : 'no',
                    $user->created_at,
                    $user->last_seen_at,
                ])->all()
            );
        }

        return self::FAILURE;
    }
}
