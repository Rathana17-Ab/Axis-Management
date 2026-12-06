<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Http\Requests\StoreMainTaskRequest;
use App\Http\Requests\UpdateMainTaskRequest;
use App\Http\Resources\MainTaskResource;
use App\Models\MainTask;
use App\Models\Module;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class MainTaskController extends Controller
{
    /**
     * Create a main task and attach the chosen products to it.
     */
    public function store(StoreMainTaskRequest $request): JsonResponse
    {
        $this->authorizeTeamLeader('Only team leaders can add main tasks.');
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $validated = $request->validated();

        $mainTask = DB::transaction(function () use ($validated): MainTask {
            $mainTask = MainTask::create(['name' => $validated['name']]);

            if (! empty($validated['product_ids'])) {
                Module::query()->whereIn('id', $validated['product_ids'])->update(['main_task_id' => $mainTask->id]);
            }

            return $mainTask;
        });

        return MainTaskResource::make($mainTask->load('modules'))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Rename a main task and/or change which products belong to it.
     */
    public function update(UpdateMainTaskRequest $request, MainTask $mainTask): MainTaskResource
    {
        $this->authorizeTeamLeader('Only team leaders can edit main tasks.');
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $validated = $request->validated();

        DB::transaction(function () use ($mainTask, $validated): void {
            if (isset($validated['name'])) {
                $mainTask->update(['name' => $validated['name']]);
            }

            if (array_key_exists('product_ids', $validated)) {
                $mainTask->modules()->update(['main_task_id' => null]);
                Module::query()->whereIn('id', $validated['product_ids'])->update(['main_task_id' => $mainTask->id]);
            }
        });

        return MainTaskResource::make($mainTask->load('modules'));
    }

    /**
     * Delete a main task. Its products are kept and simply become unassigned.
     */
    public function destroy(MainTask $mainTask): JsonResponse
    {
        $this->authorizeTeamLeader('Only team leaders can delete main tasks.');
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $mainTask->delete();

        return response()->json(null, 204);
    }
}
