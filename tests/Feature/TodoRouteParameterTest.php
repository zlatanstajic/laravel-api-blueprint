<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\Todo\TodoNotFoundException;
use App\Models\User;
use App\Services\TodoService;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Verify todo route identifiers are converted safely before controller dispatch.
 */
class TodoRouteParameterTest extends TestCase
{
    /**
     * Invalid todo identifiers and their HTTP operations.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function invalidTodoRouteIds(): array
    {
        $operations = [
            'read' => 'GET',
            'replace' => 'PUT',
            'update' => 'PATCH',
            'delete' => 'DELETE',
        ];
        $ids = [
            'non-numeric' => 'not-a-number',
            'zero' => '0',
            'negative' => '-1',
            'integer overflow' => (string) PHP_INT_MAX.'0',
        ];
        $cases = [];

        foreach ($operations as $operation => $method) {
            foreach ($ids as $invalidity => $id) {
                $cases["{$operation} rejects {$invalidity} identifiers"] = [$method, '/api/todos/'.$id, $id];
            }
        }

        return $cases;
    }

    /**
     * Invalid todo identifiers return 404 before the service is called.
     */
    #[DataProvider('invalidTodoRouteIds')]
    public function test_invalid_todo_route_ids_return_404(string $method, string $uri, string $id): void
    {
        Sanctum::actingAs(new User(['id' => 1]));
        $service = Mockery::mock(TodoService::class);
        $service->shouldNotReceive('getTodoById');
        $service->shouldNotReceive('updateTodo');
        $service->shouldNotReceive('deleteTodo');
        $this->app->instance(TodoService::class, $service);

        $this->call($method, $uri, ['title' => 'Updated title'])
            ->assertNotFound();
    }

    /**
     * PHP_INT_MAX reaches the service as an integer.
     */
    public function test_php_int_max_todo_id_is_preserved(): void
    {
        Sanctum::actingAs(new User(['id' => 1]));
        $service = Mockery::mock(TodoService::class);
        $service->shouldReceive('getTodoById')
            ->once()
            ->with(PHP_INT_MAX)
            ->andThrow(new TodoNotFoundException);
        $this->app->instance(TodoService::class, $service);

        $this->getJson('/api/todos/'.PHP_INT_MAX)
            ->assertNotFound()
            ->assertJsonPath('error', __('messages.todo.not_found'));
    }

    /**
     * Leading zeroes on positive identifiers still resolve to the same integer.
     */
    public function test_leading_zeroes_are_normalized_for_todo_ids(): void
    {
        Sanctum::actingAs(new User(['id' => 1]));
        $service = Mockery::mock(TodoService::class);
        $service->shouldReceive('getTodoById')
            ->once()
            ->with(1)
            ->andThrow(new TodoNotFoundException);
        $this->app->instance(TodoService::class, $service);

        $this->getJson('/api/todos/0001')
            ->assertNotFound()
            ->assertJsonPath('error', __('messages.todo.not_found'));
    }
}
