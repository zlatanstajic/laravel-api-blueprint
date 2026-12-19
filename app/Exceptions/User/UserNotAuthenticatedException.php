<?php

declare(strict_types=1);

namespace App\Exceptions\User;

use Exception;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exception thrown when a query needs an authenticated user and there is none.
 */
class UserNotAuthenticatedException extends Exception
{
    /**
     * Construct the exception.
     */
    public function __construct()
    {
        parent::__construct(
            __('messages.user.not_authenticated'),
            Response::HTTP_UNAUTHORIZED
        );
    }
}
