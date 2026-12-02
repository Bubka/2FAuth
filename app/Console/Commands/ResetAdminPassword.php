<?php

namespace App\Console\Commands;

use App\Console\Commands\Utils\ResolvesUser;
use App\Helpers\Helpers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

class ResetAdminPassword extends Command
{
    use ResolvesUser;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:reset-admin-password {user : The ID or the email of the administrator}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate a password reset link for an SSO administrator while SSO is disabled';

    /**
     * Execute the console command.
     */
    public function handle() : int
    {
        $user = $this->resolveRecoverableAdministrator($this->argument('user'));

        if (! $user) {
            return self::FAILURE;
        }

        // The email is a placeholder built from the provider ID when the SSO provider did not give one
        if (strcasecmp($user->email, $user->oauth_id . '@' . $user->oauth_provider) === 0) {
            $this->error('The email of this account is a placeholder: set a real one first with 2fauth:set-admin-email');

            return self::FAILURE;
        }

        $token = Password::broker()->createToken($user);

        Log::notice(sprintf('Password reset link generated for user ID #%s using the console', $user->id));

        $this->info(sprintf('Password reset link for user #%s, valid for %d minutes (it replaces any previous one):', $user->id, config('auth.passwords.users.expire')));
        $this->line(Helpers::appUrl(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)));

        return self::SUCCESS;
    }
}
