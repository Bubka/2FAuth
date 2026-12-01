<?php

namespace App\Console\Commands;

use App\Console\Commands\Utils\ResolvesUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SetUserEmail extends Command
{
    use ResolvesUser;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:set-user-email {user : The ID or the current email of the user} {email : The new email address}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set the email address of a user, to let him receive a password reset email';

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

        // Restricted to SSO administrators: they are the only ones who cannot recover access by themselves
        if (! $user->isAdministrator() || blank($user->oauth_provider)) {
            $this->error('Only administrator accounts linked to an SSO provider can have their email changed with this command');

            return self::FAILURE;
        }

        $validator = Validator::make(
            ['email' => $this->argument('email')],
            ['email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)]]
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first('email'));

            return self::FAILURE;
        }

        // Pending reset links were addressed to the previous email
        Password::broker()->deleteToken($user);

        $user->email = $this->argument('email');
        $user->save();

        Log::notice(sprintf('Email of user ID #%s changed using the console', $user->id));
        $this->info(sprintf('Email of user #%s set to %s', $user->id, $user->email));

        if ($user->isManagedBySso()) {
            $this->warn('This account is managed by an SSO provider: its email will be overwritten by the next SSO sign-in.');
        }

        return self::SUCCESS;
    }
}
