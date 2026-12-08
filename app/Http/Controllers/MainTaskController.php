<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Http\Requests\StoreMainTaskRequest;
use App\Http\Requests\UpdateMainTaskRequest;
use App\Http\Resources\MainTaskResource;
use App\Models\MainTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class MainTaskController extends Controller
{
    /**
     * Fields saved straight from the request (the product link is handled separately).
     *
     * @var list<string>
     */
    private const FIELDS = ['name', 'description', 'assigned_to_id', 'assigned_by_id', 'start_date', 'deadline', 'status', 'priority'];

    /**
     * Create a main task under the chosen product.
     */
    public function store(StoreMainTaskRequest $request): JsonResponse
    {
        $this->authorizeTeamLeader('Only team leaders can add main tasks.');
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $validated = $request->validated();

        $mainTask = DB::transaction(function () use ($validated): MainTask {
            return MainTask::create([
                ...Arr::only($validated, self::FIELDS),
                'module_id' => $validated['product_ids'][0] ?? null,
            ]);
        });

        return MainTaskResource::make($mainTask->load(['assignedTo', 'assignedBy']))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Rename a main task, change its product or who it is assigned to.
     */
    public function update(UpdateMainTaskRequest $request, MainTask $mainTask): MainTaskResource
    {
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $validated = $request->validated();

        // Team members may adjust status, priority and dates from the card; everything else stays with leaders.
        if (! ($this->actingMember()?->isLeader() ?? false) && array_diff(array_keys($validated), ['status', 'priority', 'start_date', 'deadline']) !== []) {
            abort(403, 'Only team leaders can edit main tasks.');
        }

        DB::transaction(function () use ($mainTask, $validated): void {
            $mainTask->update(Arr::only($validated, self::FIELDS));

            if (array_key_exists('product_ids', $validated)) {
                $moduleId = $validated['product_ids'][0] ?? null;
                $mainTask->update(['module_id' => $moduleId]);

                // Its tasks stay with it: they belong to the product of their main task.
                if ($moduleId !== null) {
                    $mainTask->tasks()->update(['module_id' => $moduleId]);
                }
            }
        });

        return MainTaskResource::make($mainTask->load(['assignedTo', 'assignedBy']));
    }

    /**
     * Delete a main task together with its tasks (and their issue notes and logged time). Its product is kept.
     */
    public function destroy(MainTask $mainTask): JsonResponse
    {
        $this->authorizeTeamLeader('Only team leaders can delete main tasks.');
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        DB::transaction(function () use ($mainTask): void {
            $mainTask->tasks()->get()->each->delete();
            $mainTask->delete();
        });

        return response()->json(null, 204);
    }
}
