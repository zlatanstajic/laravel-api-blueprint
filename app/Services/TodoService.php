<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\Todo\TodoDeleteFailedException;
use App\Exceptions\Todo\TodoNotFoundException;
use App\Models\Todo;
use App\Repositories\TodoRepository;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * TodoService handles business logic related to todos.
 */
class TodoService
{
    public function __construct(public readonly TodoRepository $todoRepository)
    {
        //
    }

    /**
     * Get one page of todos.
     *
     * @return LengthAwarePaginator<int, Todo>
     */
    public function getTodos(int $page, int $perPage): LengthAwarePaginator
    {
        return $this->todoRepository->getPage($page, $perPage);
    }

    /**
     * Get todo by ID.
     */
    public function getTodoById(int $id): Todo
    {
        $todo = $this->todoRepository->findById($id);

        throw_unless($todo, TodoNotFoundException::class);

        return $todo;
    }

    /**
     * Create a new todo.
     *
     * @param  array<string, mixed>  $data
     */
    public function createTodo(array $data): Todo
    {
        return $this->todoRepository->create($data);
    }

    /**
     * Update a todo.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateTodo(int $id, array $data): Todo
    {
        return $this->todoRepository->update($id, $data);
    }

    /**
     * Delete a todo.
     */
    public function deleteTodo(int $id): void
    {
        throw_unless($this->todoRepository->delete($id), TodoDeleteFailedException::class);
    }
}
