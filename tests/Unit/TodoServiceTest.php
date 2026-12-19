<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\Todo\TodoDeleteFailedException;
use App\Exceptions\Todo\TodoNotFoundException;
use App\Models\Todo;
use App\Repositories\TodoRepository;
use App\Services\TodoService;
use Illuminate\Container\Container;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use PHPUnit\Framework\TestCase;

class TodoServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $container = new Container;
        Container::setInstance($container);
        $container->singleton('translator', fn (): object => new class
        {
            public function get(string $key, array $replace = [], ?string $locale = null): string
            {
                return $key;
            }
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function test_get_todos_returns_repository_page(): void
    {
        $coll = new LengthAwarePaginator([], 0, 50, 1);

        $repo = Mockery::mock(TodoRepository::class);
        $service = new TodoService($repo);

        $repo->shouldReceive('getPage')->once()->with(1, 50)->andReturn($coll);

        $this->assertSame($coll, $service->getTodos(1, 50));
    }

    public function test_get_todo_by_id_returns_todo(): void
    {
        $todo = new Todo;

        $repo = Mockery::mock(TodoRepository::class);
        $repo->shouldReceive('findById')->once()->with(5)
            ->andReturn($todo);

        $service = new TodoService($repo);

        $this->assertSame($todo, $service->getTodoById(5));
    }

    public function test_get_todo_by_id_throws_when_todo_is_missing(): void
    {
        $repo = Mockery::mock(TodoRepository::class);
        $repo->shouldReceive('findById')->once()->with(5)->andReturnNull();
        $service = new TodoService($repo);

        $this->expectException(TodoNotFoundException::class);

        $service->getTodoById(5);
    }

    public function test_create_todo_calls_repository_and_returns_todo(): void
    {
        $data = ['title' => 'x'];
        $todo = new Todo;

        $repo = Mockery::mock(TodoRepository::class);
        $repo->shouldReceive('create')->once()->with($data)
            ->andReturn($todo);

        $service = new TodoService($repo);

        $this->assertSame($todo, $service->createTodo($data));
    }

    public function test_update_todo_calls_repository_and_returns_todo(): void
    {
        $id = 9;
        $data = ['title' => 'y'];
        $todo = new Todo;

        $repo = Mockery::mock(TodoRepository::class);
        $repo->shouldReceive('update')->once()->with($id, $data)
            ->andReturn($todo);

        $service = new TodoService($repo);

        $this->assertSame($todo, $service->updateTodo($id, $data));
    }

    public function test_delete_todo_calls_repository(): void
    {
        $repo = Mockery::mock(TodoRepository::class);
        $repo->shouldReceive('delete')->once()->with(3)
            ->andReturnTrue();

        $service = new TodoService($repo);

        $this->assertNull($service->deleteTodo(3));
    }

    public function test_delete_todo_throws_when_repository_delete_fails(): void
    {
        $repo = Mockery::mock(TodoRepository::class);
        $repo->shouldReceive('delete')->once()->with(3)->andReturnFalse();
        $service = new TodoService($repo);

        $this->expectException(TodoDeleteFailedException::class);

        $service->deleteTodo(3);
    }
}
