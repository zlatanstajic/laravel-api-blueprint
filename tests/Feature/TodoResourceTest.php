<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Todo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verify the todo response shape through real bearer authentication.
 */
class TodoResourceTest extends TestCase
{
    use RefreshDatabase;

    private const string FROZEN_TIMESTAMP = '2026-01-02T03:04:05+00:00';

    /**
     * Prepare a fixed clock so timestamps are predictable.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-01-02 03:04:05', 'UTC'));
    }

    /**
     * Reading a todo returns a stable type and ISO 8601 timestamps without a deleted field.
     */
    public function test_show_returns_the_documented_todo_shape(): void
    {
        $owner = User::factory()->create();
        $todo = Todo::factory()->create([
            'user_id' => $owner->id,
            'title' => 'Write report',
            'description' => null,
            'completed' => false,
        ]);

        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->getJson(route('todos.show', $todo->id))
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'type' => 'todos',
                    'id' => $todo->id,
                    'attributes' => [
                        'user_id' => $owner->id,
                        'title' => 'Write report',
                        'description' => null,
                        'completed' => false,
                        'created_at' => self::FROZEN_TIMESTAMP,
                        'updated_at' => self::FROZEN_TIMESTAMP,
                    ],
                ],
            ]);
    }

    /**
     * Creating a todo returns the same shape as reading one.
     */
    public function test_store_returns_the_documented_todo_shape(): void
    {
        $owner = User::factory()->create();

        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->postJson(route('todos.store'), ['title' => 'Write report'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'todos')
            ->assertJsonPath('data.attributes.created_at', self::FROZEN_TIMESTAMP)
            ->assertJsonPath('data.attributes.updated_at', self::FROZEN_TIMESTAMP)
            ->assertJsonMissingPath('data.attributes.deleted_at');
    }

    /**
     * Updating a todo returns the same shape as reading one.
     */
    public function test_update_returns_the_documented_todo_shape(): void
    {
        $owner = User::factory()->create();
        $todo = Todo::factory()->create(['user_id' => $owner->id]);

        $this->withToken($owner->createToken('Test')->plainTextToken)
            ->patchJson(route('todos.update', $todo->id), ['title' => 'Changed'])
            ->assertOk()
            ->assertJsonPath('data.type', 'todos')
            ->assertJsonPath('data.attributes.created_at', self::FROZEN_TIMESTAMP)
            ->assertJsonPath('data.attributes.updated_at', self::FROZEN_TIMESTAMP)
            ->assertJsonMissingPath('data.attributes.deleted_at');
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
