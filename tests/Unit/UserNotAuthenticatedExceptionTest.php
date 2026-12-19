<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\User\UserNotAuthenticatedException;
use Exception;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class UserNotAuthenticatedExceptionTest extends TestCase
{
    public function test_construct_sets_message_and_code(): void
    {
        $c = new Container;
        Container::setInstance($c);

        $c->singleton('translator', fn (): object => new class
        {
            public function get($key, $replace = [], $locale = null)
            {
                return $key;
            }
        });

        $ex = new UserNotAuthenticatedException;

        $this->assertSame('messages.user.not_authenticated', $ex->getMessage());
        $this->assertSame(Response::HTTP_UNAUTHORIZED, $ex->getCode());
        $this->assertInstanceOf(Exception::class, $ex);
    }
}
