<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\Todo\TodoDeleteFailedException;
use App\Exceptions\Todo\TodoNotFoundException;
use App\Http\Resources\TodoResource;
use App\Models\User;
use App\Services\TodoService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Todo Controller
 */
class TodoController extends Controller
{
    public function __construct(public readonly TodoService $todoService)
    {
        //
    }

    /**
     * Get all todos.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            // At 100 items per page, page 10,001 caps the offset at one million rows.
            'page' => ['sometimes', 'integer', 'min:1', 'max:10001'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        try {
            return $this->successResponse(
                TodoResource::collection(
                    $this->todoService->getTodos(
                        (int) ($data['page'] ?? 1),
                        (int) ($data['per_page'] ?? 50)
                    )
                )
            );
        } catch (Throwable $e) {
            return $this->serverErrorResponse($e);
        }
    }

    /**
     * Get a specific todo by ID.
     */
    public function show(int $id): JsonResponse
    {
        try {
            $todo = $this->todoService->getTodoById($id);

            return $this->successResponse(new TodoResource($todo));
        } catch (TodoNotFoundException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (Throwable $e) {
            return $this->serverErrorResponse($e);
        }
    }

    /**
     * Create a new todo.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'completed' => ['boolean'],
        ]);

        $user = $request->user();

        throw_unless($user instanceof User, AuthenticationException::class);

        $data['user_id'] = $user->id;

        try {
            return $this->successResponse(
                data: new TodoResource($this->todoService->createTodo($data)),
                code: Response::HTTP_CREATED
            );
        } catch (Throwable $e) {
            return $this->serverErrorResponse($e);
        }
    }

    /**
     * Update an existing todo.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'completed' => ['boolean'],
        ]);

        try {
            return $this->successResponse(
                new TodoResource($this->todoService->updateTodo($id, $data))
            );
        } catch (TodoNotFoundException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (Throwable $e) {
            return $this->serverErrorResponse($e);
        }
    }

    /**
     * Delete a todo.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $this->todoService->deleteTodo($id);

            return $this->successResponse();
        } catch (TodoDeleteFailedException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_CONFLICT);
        } catch (Throwable $e) {
            return $this->serverErrorResponse($e);
        }
    }
}
