<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\User\UserNotAuthenticatedException;
use App\Models\Scopes\UserScope;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class UserScopeTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    protected function setUp(): void
    {
        parent::setUp();

        Auth::swap(Mockery::mock(\Illuminate\Contracts\Auth\Guard::class));
    }

    public function test_apply_throws_when_not_authenticated(): void
    {
        $container = new Container;
        Container::setInstance($container);

        $container->singleton('translator', fn (): object => new class
        {
            public function get($key, $replace = [], $locale = null): string
            {
                return 'not authenticated';
            }
        });

        Auth::shouldReceive('check')->once()->andReturn(false);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldNotReceive('where');

        $model = Mockery::mock(Model::class);

        $this->expectException(UserNotAuthenticatedException::class);

        $scope = new UserScope;
        $scope->apply($builder, $model);
    }

    public function test_apply_adds_where_when_authenticated(): void
    {
        Auth::shouldReceive('check')->once()->andReturn(true);
        Auth::shouldReceive('id')->once()->andReturn(99);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('where')
            ->once()
            ->with('user_id', 99)
            ->andReturnSelf();

        $model = Mockery::mock(Model::class);

        $scope = new UserScope;
        $scope->apply($builder, $model);
    }
}
