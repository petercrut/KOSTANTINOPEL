<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\TaskResource;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Task::query();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $this->applySearch($query, $request, ['title', 'description']);
        $this->applySort($query, $request, [
            'title' => 'title',
            'status' => 'status',
            'createdAt' => 'created_at',
        ], '-created_at');

        return $this->paginated($this->paginate($query, $request), TaskResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $task = Task::create($this->validatePayload($request));

        return $this->respond(new TaskResource($task), 201);
    }

    public function show(Task $task): JsonResponse
    {
        return $this->respond(new TaskResource($task));
    }

    public function update(Request $request, Task $task): JsonResponse
    {
        $task->update($this->validatePayload($request, true));

        return $this->respond(new TaskResource($task->fresh()));
    }

    public function destroy(Task $task): JsonResponse
    {
        $task->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$required, 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'string', Rule::in(Task::STATUSES)],
        ]);
    }
}
