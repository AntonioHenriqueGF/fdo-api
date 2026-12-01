<?php

namespace App\Modules\Categories\Exceptions;

use Exception;

/**
 * Thrown when a category or rule would duplicate an existing one of the same user.
 */
class DuplicateEntryException extends Exception
{
    protected $message = 'The entry already exists for this user.';
}
