<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\User\UserNotAuthenticatedException;
use App\Models\Scopes\UserScope;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Verify todo ownership through real bearer authentication and database queries.
 */
class TodoOwnershipTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Resource operations and their existing rejection statuses.
     *
     * @return array<string, array{string, int}>
     */
    public static function foreignTodoRequests(): array
    {
        return [
            'read' => ['GET', 404],
            'replace' => ['PUT', 404],
            'update' => ['PATCH', 404],
            'delete' => ['DELETE', 409],
        ];
    }

    /**
     * A real bearer token lists only the owner's records.
     */
    public function test_list_excludes_another_users_todos(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $todo = Todo::factory()->create(['user_id' => $owner->id]);
        Todo::factory()->create(['user_id' => $other->id]);

        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->getJson(route('todos.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $todo->id)
            ->assertJsonPath('meta.total', 1);
    }

    /**
     * Todo list pages are stable, bounded, and scoped before applying offsets.
     */
    public function test_list_paginates_owner_todos_in_id_order(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ownerTodos = collect();

        for ($index = 0; $index < 3; $index++) {
            $ownerTodos->push(Todo::factory()->create(['user_id' => $owner->id]));
            Todo::factory()->create(['user_id' => $other->id]);
        }

        $first = $this->withToken($owner->createToken('Test')->plainTextToken)
            ->getJson(route('todos.index', ['page' => 1, 'per_page' => 2]))
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta'])
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $ownerTodos[0]->id)
            ->assertJsonPath('data.1.id', $ownerTodos[1]->id)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('links.prev', null);

        $this->assertStringContainsString('page=2', $first->json('links.next'));
        $this->assertStringContainsString('per_page=2', $first->json('links.next'));

        $this->getJson(route('todos.index', ['page' => 2, 'per_page' => 2]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownerTodos[2]->id)
            ->assertJsonPath('links.next', null);
    }

    /**
     * The default list page never returns more than fifty todos.
     */
    public function test_list_uses_a_bounded_default_page_size(): void
    {
        $owner = User::factory()->create();
        Todo::factory()->count(51)->create(['user_id' => $owner->id]);

        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->getJson(route('todos.index'))
            ->assertOk()
            ->assertJsonCount(50, 'data')
            ->assertJsonPath('meta.per_page', 50)
            ->assertJsonPath('meta.total', 51);
    }

    /**
     * The largest supported page offset is accepted.
     */
    public function test_list_accepts_the_largest_safe_page_offset(): void
    {
        $owner = User::factory()->create();
        Todo::factory()->create(['user_id' => $owner->id]);
        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->getJson(route('todos.index', ['page' => 10001, 'per_page' => 100]))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.current_page', 10001);
    }

    /**
     * Reading, updating, and deleting another user's todo leave it intact.
     */
    #[DataProvider('foreignTodoRequests')]
    public function test_another_users_todo_cannot_be_accessed(string $method, int $status): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $todo = Todo::factory()->create(['user_id' => $other->id, 'title' => 'Private todo']);

        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->json($method, '/api/todos/'.$todo->id, ['title' => 'Changed'])
            ->assertStatus($status);

        $this->assertDatabaseHas('todos', [
            'id' => $todo->id,
            'user_id' => $other->id,
            'title' => 'Private todo',
            'deleted_at' => null,
        ]);
    }

    /**
     * Creation takes ownership from the token even when the body supplies an owner.
     */
    public function test_creation_ignores_client_supplied_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->postJson(route('todos.store'), ['title' => 'My todo', 'user_id' => $other->id])
            ->assertCreated()
            ->assertJsonPath('data.attributes.user_id', $owner->id);

        $this->assertDatabaseHas('todos', ['title' => 'My todo', 'user_id' => $owner->id]);
        $this->assertDatabaseMissing('todos', ['title' => 'My todo', 'user_id' => $other->id]);
    }

    /**
     * Updating a todo cannot transfer its ownership through request input.
     */
    public function test_update_ignores_client_supplied_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $todo = Todo::factory()->create(['user_id' => $owner->id]);

        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->patchJson(route('todos.update', $todo->id), ['title' => 'Changed', 'user_id' => $other->id])
            ->assertOk()
            ->assertJsonPath('data.attributes.user_id', $owner->id);

        $this->assertDatabaseHas('todos', ['id' => $todo->id, 'title' => 'Changed', 'user_id' => $owner->id]);
    }

    /**
     * Ownership restrictions still allow the owner to read and soft delete a todo.
     */
    public function test_owner_can_read_and_delete_their_todo(): void
    {
        $owner = User::factory()->create();
        $todo = Todo::factory()->create(['user_id' => $owner->id]);
        $this->withToken($owner->createToken('Test')->plainTextToken);

        $this->getJson(route('todos.show', $todo->id))
            ->assertOk()
            ->assertJsonPath('data.id', $todo->id);
        $this->deleteJson(route('todos.destroy', $todo->id))->assertOk();

        $this->assertSoftDeleted('todos', ['id' => $todo->id]);
    }

    /**
     * A todo query without an authenticated user fails instead of reading every todo.
     */
    public function test_query_without_authenticated_user_throws(): void
    {
        Todo::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->expectException(UserNotAuthenticatedException::class);

        Todo::query()->get();
    }

    /**
     * An authenticated query returns only the owner's todos.
     */
    public function test_authenticated_query_returns_only_owner_todos(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $todo = Todo::factory()->create(['user_id' => $owner->id]);
        Todo::factory()->create(['user_id' => $other->id]);

        $this->actingAs($owner);

        $this->assertSame([$todo->id], Todo::query()->pluck('id')->all());
    }

    /**
     * Trusted code can read every user's todos by dropping only the owner scope.
     */
    public function test_trusted_code_can_opt_out_of_the_owner_scope(): void
    {
        $first = Todo::factory()->create(['user_id' => User::factory()->create()->id]);
        $second = Todo::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->assertSame(
            [$first->id, $second->id],
            Todo::query()->withoutGlobalScope(UserScope::class)->orderBy('id')->pluck('id')->all()
        );
    }

    /**
     * Seeding runs without an authenticated user and still inserts every row.
     */
    public function test_database_seeder_runs_without_an_authenticated_user(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('todos', 5);
    }

    /**
     * Keep migrations and transactions on a disposable in-memory database.
     */
    protected function beforeRefreshingDatabase(): void
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('database.connections.sqlite.url', null);
    }
}
