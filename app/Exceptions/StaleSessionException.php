<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;

/**
 * Thrown when a page load comes with a session opened before the last password change.
 * The session has been dropped and the request can go on as a guest.
 */
class StaleSessionException extends AuthenticationException {}
