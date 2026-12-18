<?php

namespace App\Exceptions;

use Exception;

/**
 * Class MigrationLimitExceededException.
 *
 * The exception message holds the maximum number of accounts allowed.
 *
 * @codeCoverageIgnore
 */
class MigrationLimitExceededException extends Exception {}
