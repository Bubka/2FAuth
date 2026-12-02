<?php

namespace App\Console\Commands;

use App\Facades\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class DisableSso extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = '2fauth:disable-sso';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Disable SSO, e.g. when the SSO provider is gone and no administrator can sign in anymore';

    /**
     * Execute the console command.
     */
    public function handle() : int
    {
        Settings::set('enableSso', false);
        Settings::set('useSsoOnly', false);

        Log::notice('SSO disabled using the console');
        $this->info('SSO is disabled. SSO administrators can now be recovered with 2fauth:set-admin-email and 2fauth:reset-admin-password');

        return self::SUCCESS;
    }
}
