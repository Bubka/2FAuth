<?php

namespace App\Console\Commands;

use App\Console\Commands\Utils\ResolvesUser;
use App\Extensions\RemoteUserProvider;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RenameRemoteUser extends Command
{
    use ResolvesUser;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:rename-remote-user {user : The name or the email of the user} {name : The new name, exactly as it will be sent by the reverse proxy}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Rename a reverse-proxy user, e.g. when the name pushed by the proxy has been shortened to fit the allowed length';

    /**
     * Execute the console command.
     */
    public function handle() : int
    {
        if (config('auth.defaults.guard') !== 'reverse-proxy-guard') {
            $this->error('2Fauth is not configured to use the reverse-proxy-guard: this command is not available');

            return self::FAILURE;
        }

        $user = $this->resolveUser($this->argument('user'));

        if (! $user) {
            $this->error('User not found');

            return self::FAILURE;
        }

        $name = (string) $this->argument('name');

        if (blank($name)) {
            $this->error('The name cannot be empty');

            return self::FAILURE;
        }

        if (strlen($name) > RemoteUserProvider::MAX_NAME_LENGTH) {
            $this->error(sprintf('The name cannot exceed %d bytes', RemoteUserProvider::MAX_NAME_LENGTH));

            return self::FAILURE;
        }

        // Compared in lower case to stay safe whatever the DB collation is
        $isNameUsed = User::query()
            ->where(DB::raw('LOWER(name)'), strtolower($name))
            ->where('id', '!=', $user->id)
            ->exists();

        if ($isNameUsed) {
            $this->error('This name is already used by another account');

            return self::FAILURE;
        }

        // The email generated for a user who came without one follows his name
        $newEmail = $user->email;

        if (str_ends_with($user->email, RemoteUserProvider::FAKE_REMOTE_DOMAIN)) {
            $newEmail = strtolower($name . RemoteUserProvider::FAKE_REMOTE_DOMAIN);

            if (User::where('email', $newEmail)->where('id', '!=', $user->id)->exists()) {
                $this->error('The email address matching this name is already used by another account');

                return self::FAILURE;
            }
        }

        $oldName = $user->name;

        $user->name  = $name;
        $user->email = $newEmail;
        $user->save();

        Log::notice(sprintf('Name of user ID #%s changed using the console', $user->id));
        $this->info(sprintf('User #%s renamed from %s to %s', $user->id, $oldName, $user->name));

        return self::SUCCESS;
    }
}
