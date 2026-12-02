<?php

namespace App\Console\Commands;

use App\Console\Commands\Utils\ResolvesUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SetAdminEmail extends Command
{
    use ResolvesUser;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:set-admin-email {user : The ID or the current email of the administrator} {email : The new email address}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set the email address of an SSO administrator while SSO is disabled, so he can sign in with a password again';

    /**
     * Execute the console command.
     */
    public function handle() : int
    {
        $user = $this->resolveRecoverableAdministrator($this->argument('user'));

        if (! $user) {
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

        return self::SUCCESS;
    }
}
