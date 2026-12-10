<?php

namespace App\Listeners\Authentication;

use App\Services\Auth\BrowserApiTokenBinding;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;

/**
 * Revokes the browser API tokens issued to the session that has just been logged out.
 */
class RevokeBrowserApiToken
{
    protected Request $request;

    protected BrowserApiTokenBinding $binding;

    public function __construct(Request $request, BrowserApiTokenBinding $binding)
    {
        $this->request = $request;
        $this->binding = $binding;
    }

    /**
     * Handle the event.
     */
    public function handle(Logout|CurrentDeviceLogout $event) : void
    {
        if ($this->request->hasSession()) {
            $this->binding->revokeSession($this->request->session()->getId());
        }
    }
}
