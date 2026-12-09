<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Exceptions\Todo\TodoNotFoundException;
use App\Models\Todo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;

/**
 * Todo Repository
 */
class TodoRepository
{
    /**
     * The model class name.
     */
    protected string $model = Todo::class;

    /**
     * Get a stable, bounded page of todos.
     *
     * @return Collection<int, Todo>
     */
    public function getPage(int $page, int $perPage): Collection
    {
        return $this->model::query()
            ->orderBy('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();
    }

    /**
     * Find todo by ID.
     */
    public function findById(int $id): ?Todo
    {
        try {
            return $this->model::findOrFail($id);
        } catch (ModelNotFoundException) {
            Log::warning("Todo item ID {$id} not found.");

            return null;
        }
    }

    /**
     * Create a new todo.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Todo
    {
        return $this->model::create($data);
    }

    /**
     * Update a todo.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws TodoNotFoundException
     */
    public function update(int $id, array $data): Todo
    {
        $todo = $this->findById($id);

        throw_unless($todo, TodoNotFoundException::class);

        $todo->update($data);

        return $todo;
    }

    /**
     * Delete a todo.
     */
    public function delete(int $id): bool
    {
        return (bool) $this->model::destroy($id);
    }
}
