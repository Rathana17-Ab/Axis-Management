<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Enums\WorkStatus;
use App\Http\Requests\ReorderModulesRequest;
use App\Http\Requests\StoreModuleRequest;
use App\Http\Requests\UpdateModuleRequest;
use App\Http\Resources\ModuleResource;
use App\Models\Module;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ModuleController extends Controller
{
    /**
     * Relations returned with a module (matches the workspace hydration).
     *
     * @var list<string>
     */
    private const RELATIONS = ['project', 'tasks.issueNotes', 'tasks.employee', 'tasks.assignedBy'];

    /**
     * Create a module under a project.
     */
    public function store(StoreModuleRequest $request): JsonResponse
    {
        $this->authorizeTeamLeader('Only team leaders can add modules.');
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $validated = $request->validated();
        $deadline = Carbon::parse($validated['deadline']);
        $actingName = $this->actingMember()?->name;

        $module = DB::transaction(function () use ($validated, $deadline, $actingName): Module {
            $this->makeRoomAtTopOfModuleOrder();

            $isDefault = (bool) ($validated['is_default'] ?? false);
            if ($isDefault) {
                Module::query()->update(['is_default' => false]);
            }

            $module = Module::create([
                'project_id' => $validated['project_id'],
                'is_default' => $isDefault,
                'sort_order' => 1,
                'code' => Module::nextCode(),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'proj_badge' => Str::upper(Str::substr($validated['name'], 0, 1)),
                'badge_class' => 'bg-sky-500/20 text-sky-300 border border-sky-400/30',
                'customer_name' => $validated['customer_name'],
                'customer_sub' => '(Axis Client)',
                'cust_badge' => Str::upper(Str::substr($validated['customer_name'], 0, 1)),
                'product_domain' => 'Axis Core Suite',
                'start_date' => $validated['start_date'] ?? today(),
                'deadline' => $deadline,
                'manager_name' => $validated['manager_name'],
                'team_members' => collect([$validated['manager_name'], $actingName, ...($validated['team_members'] ?? [])])->filter()->unique()->values()->all(),
                'status' => $validated['status'] ?? WorkStatus::Processing,
                'overdue_label' => Module::overdueLabel($deadline),
            ]);

            return $module;
        });

        return ModuleResource::make($module->load(self::RELATIONS))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Shift the existing modules down so a newly created module can take the first position.
     */
    private function makeRoomAtTopOfModuleOrder(): void
    {
        Module::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->each(function (mixed $id, int $index): void {
                Module::whereKey($id)->update(['sort_order' => $index + 2]);
            });
    }

    /**
     * Update a module's details: project, name, customer, lead, status, dates, description or team.
     * Status is leader-only; other fields still honour explicit record shares.
     */
    public function update(UpdateModuleRequest $request, Module $module): ModuleResource
    {
        // Status is the only module-list mutation; explicit update shares still work for other fields.
        if ($request->has('status')) {
            $this->authorizeTeamLeader('Only team leaders can change a module status.');
        }

        $this->authorizeWorkspaceRecord('update-record', $module);

        $module->fill($request->validated());

        // The list avatars are the first letter of the name / customer
        if ($module->isDirty('name')) {
            $module->proj_badge = Str::upper(Str::substr($module->name, 0, 1));
        }

        if ($module->isDirty('customer_name')) {
            $module->cust_badge = Str::upper(Str::substr($module->customer_name, 0, 1));
        }

        if ($module->isDirty('deadline')) {
            $module->overdue_label = $module->deadline ? Module::overdueLabel($module->deadline) : null;
        }

        DB::transaction(function () use ($module): void {
            // Only one product is the default one the top bar opens on.
            if ($module->is_default) {
                Module::query()->whereKeyNot($module->id)->update(['is_default' => false]);
            }

            $module->save();
        });

        return ModuleResource::make($module->load(self::RELATIONS));
    }

    /**
     * Delete an empty module. Tasks must be removed first so their notes and logged time are not lost.
     */
    /**
     * Delete a module. One that still has tasks is only deleted when the request sets delete_tasks,
     * which removes those tasks (with their notes and plan entries) along with it.
     */
    public function destroy(Request $request, Module $module): JsonResponse
    {
        $this->authorizeTeamLeader('Only team leaders can delete modules.');
        $this->authorizeWorkspaceRecord('update-record', $module);

        if ($module->tasks()->exists() && ! $request->boolean('delete_tasks')) {
            return response()->json([
                'message' => 'This module still has tasks. Remove them before deleting it.',
            ], 422);
        }

        DB::transaction(function () use ($module): void {
            $module->tasks->each->delete();
            $module->delete();
        });

        return response()->json(null, 204);
    }

    /**
     * Persist the drag-and-drop order of the Modules page.
     */
    public function reorder(ReorderModulesRequest $request): JsonResponse
    {
        $this->authorizeTeamLeader('Only team leaders can save the module order.');

        $visibleIds = collect($request->validated()['ordered_ids'])
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
        $fullOrder = DB::transaction(function () use ($visibleIds): array {
            $currentOrder = Module::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();
            $fullOrder = $this->mergeVisibleModuleOrder($currentOrder, $visibleIds);

            collect($fullOrder)->each(fn (int $id, int $index) => Module::whereKey($id)->update(['sort_order' => $index + 1]));

            return $fullOrder;
        });

        $sortOrders = array_flip($fullOrder);

        return response()->json([
            'data' => collect($visibleIds)->map(fn (int $id): array => [
                'id' => $id,
                'sortOrder' => $sortOrders[$id] + 1,
            ])->all(),
        ]);
    }

    /**
     * Place the reordered visible modules back into the full list while leaving
     * modules the member cannot see in their existing positions.
     *
     * @param  list<int>  $currentOrder
     * @param  list<int>  $visibleOrder
     * @return list<int>
     */
    private function mergeVisibleModuleOrder(array $currentOrder, array $visibleOrder): array
    {
        if (count($currentOrder) === count($visibleOrder)) {
            return array_values($visibleOrder);
        }

        $visibleSet = array_flip($visibleOrder);
        $visibleIndexes = [];

        foreach ($currentOrder as $index => $id) {
            if (isset($visibleSet[$id])) {
                $visibleIndexes[] = $index;
            }
        }

        $merged = $currentOrder;

        foreach ($visibleIndexes as $offset => $index) {
            $merged[$index] = $visibleOrder[$offset];
        }

        return $merged;
    }
}
