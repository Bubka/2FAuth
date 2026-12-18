<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ResetEmailVerification extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:reset-email-verification
        {--user= : Only reset this account (ID or email)}
        {--include-admins : Also reset the administrator accounts}
        {--dry-run : List the accounts that would be reset without changing anything}
        {--force : Do not ask for confirmation and do not stop if no real mail delivery is configured}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mark the email address of local accounts as not verified, so that their users have to verify it again';

    /**
     * Execute the console command.
     */
    public function handle() : int
    {
        if (Auth::getDefaultDriver() === 'reverse-proxy-guard') {
            $this->error('Email verification does not apply when 2FAuth is behind an authentication proxy');

            return self::FAILURE;
        }

        $isDryRun = (bool) $this->option('dry-run');

        if (! $isDryRun && ! $this->option('force') && in_array(config('mail.default'), ['log', 'array'])) {
            $this->error(sprintf('The mailer is set to "%s": no verification link could reach the users. Configure a real mail delivery or use --force', config('mail.default')));

            return self::FAILURE;
        }

        $users = $this->targetedUsers()->orderBy('id')->get();

        if ($users->isEmpty()) {
            $this->info('No verified account to reset');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Email', 'Administrator', 'Verified at'],
            $users->map(fn (User $user) => [
                $user->id,
                $user->name,
                $user->email,
                $user->isAdministrator() ? 'yes' : 'no',
                $user->email_verified_at,
            ])->all()
        );

        if (! User::isEmailVerificationEnforced()) {
            $this->warn('ENFORCE_EMAIL_VERIFICATION is not enabled: the accounts will be restricted once it is');
        }

        if ($isDryRun) {
            $this->info(sprintf('%d account(s) would be reset', $users->count()));

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm(sprintf('Reset the email verification of %d account(s)? Their users will lose access to their 2FA accounts until they verify their address, and their shares will be suspended', $users->count()))) {
            $this->info('Nothing changed');

            return self::SUCCESS;
        }

        $this->reset($users);

        Log::notice(sprintf('Email verification reset using the console for %d account(s): %s', $users->count(), $users->pluck('id')->implode(', ')));
        $this->info(sprintf('%d account(s) reset. Users get a verification link when they sign in, administrators can send one from the user management page', $users->count()));

        return self::SUCCESS;
    }

    /**
     * Get the query of the verified accounts the verification applies to
     *
     * @return Builder<User>
     */
    private function targetedUsers() : Builder
    {
        $query = User::query()
            ->whereNotNull('email_verified_at')
            // Accounts of an SSO provider are never concerned
            ->where(function (Builder $ssoQuery) {
                $ssoQuery->whereNull('oauth_provider')->orWhere('oauth_provider', '');
            });

        if (! $this->option('include-admins')) {
            $query->where('is_admin', false);
        }

        if ($identifier = $this->option('user')) {
            $query->where(function (Builder $userQuery) use ($identifier) {
                $userQuery->where('id', ctype_digit((string) $identifier) ? (int) $identifier : 0)
                    ->orWhereRaw('LOWER(email) = ?', [strtolower((string) $identifier)]);
            });
        }

        return $query;
    }

    /**
     * Mark the email of the given users as not verified
     *
     * @param  Collection<int, User>  $users
     */
    private function reset(Collection $users) : void
    {
        User::whereIn('id', $users->pluck('id'))->update(['email_verified_at' => null]);

        // A link sent before the reset must not hold back the one sent when the user signs in
        $users->each->resetVerificationLinkCooldown();
    }
}
