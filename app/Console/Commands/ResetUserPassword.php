<?php

namespace App\Console\Commands;

use App\Console\Commands\Utils\ResolvesUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

class ResetUserPassword extends Command
{
    use ResolvesUser;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:reset-user-password {user : The ID or the email of the user}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a password reset email to a user, using the same mechanism as the "forgot password" feature';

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

        if ($user->isPasswordUsageForbidden()) {
            $this->error('Password reset is not allowed for this SSO account: enable "Allow password for SSO accounts" or disable SSO first');

            return self::FAILURE;
        }

        // The email is a placeholder built from the provider ID when the SSO provider did not give one
        if (strcasecmp($user->email, $user->oauth_id . '@' . $user->oauth_provider) === 0) {
            $this->error('The email of this account is a placeholder: set a real one first with 2fauth:set-user-email');

            return self::FAILURE;
        }

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            $this->error(trans($status));

            return self::FAILURE;
        }

        Log::notice(sprintf('Password reset email sent to user ID #%s using the console', $user->id));
        $this->info(sprintf('Password reset email sent to user #%s', $user->id));

        return self::SUCCESS;
    }
}
