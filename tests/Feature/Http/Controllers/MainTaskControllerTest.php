<?php

use App\Models\MainTask;
use App\Models\Module;
use App\Models\User;

describe('store', function () {
    it('creates a main task and attaches the chosen products', function () {
        $this->actingAs(User::factory()->leader()->create());
        $products = Module::factory()->count(2)->create();
        $untouched = Module::factory()->create();

        $response = $this->postJson(route('admin.api.main-tasks.store'), [
            'name' => 'Laravel System',
            'product_ids' => $products->pluck('id')->all(),
        ])->assertCreated()->assertJsonPath('data.name', 'Laravel System');

        $mainTask = MainTask::where('name', 'Laravel System')->firstOrFail();
        expect($response->json('data.productIds'))->toEqualCanonicalizing($products->pluck('id')->all())
            ->and($mainTask->modules()->count())->toBe(2)
            ->and($untouched->fresh()->main_task_id)->toBeNull();
    });

    it('creates a main task without products', function () {
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app'])
            ->assertCreated()
            ->assertJsonPath('data.productIds', []);
    });

    it('allows a name that another main task already has', function () {
        $this->actingAs(User::factory()->leader()->create());
        MainTask::factory()->create(['name' => 'Mobile app']);

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app'])->assertCreated();

        expect(MainTask::where('name', 'Mobile app')->count())->toBe(2);
    });

    it('requires a name and existing products', function () {
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app', 'product_ids' => [999999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['product_ids.0']);

        $this->postJson(route('admin.api.main-tasks.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    });

    it('is leader only', function () {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app'])
            ->assertForbidden();
    });
});

describe('update', function () {
    it('renames a main task and moves it to another product', function () {
        $this->actingAs(User::factory()->leader()->create());
        $mainTask = MainTask::factory()->create(['name' => 'Mobile app']);
        $old = Module::factory()->create(['main_task_id' => $mainTask->id]);
        $new = Module::factory()->create();

        $this->patchJson(route('admin.api.main-tasks.update', $mainTask), [
            'name' => 'Mobile apps',
            'product_ids' => [$new->id],
        ])->assertOk()->assertJsonPath('data.name', 'Mobile apps')->assertJsonPath('data.productIds', [$new->id]);

        expect($old->fresh()->main_task_id)->toBeNull()
            ->and($new->fresh()->main_task_id)->toBe($mainTask->id);
    });

    it('allows renaming to a name another main task already has', function () {
        $this->actingAs(User::factory()->leader()->create());
        $mainTask = MainTask::factory()->create(['name' => 'Mobile app']);
        MainTask::factory()->create(['name' => 'Video record']);

        $this->patchJson(route('admin.api.main-tasks.update', $mainTask), ['name' => 'Video record'])
            ->assertOk()->assertJsonPath('data.name', 'Video record');
    });

    it('is leader only', function () {
        $this->actingAs(User::factory()->create());

        $this->patchJson(route('admin.api.main-tasks.update', MainTask::factory()->create()), ['name' => 'X'])
            ->assertForbidden();
    });
});

describe('destroy', function () {
    it('deletes the main task and keeps its products', function () {
        $this->actingAs(User::factory()->leader()->create());
        $mainTask = MainTask::factory()->create();
        $product = Module::factory()->create(['main_task_id' => $mainTask->id]);

        $this->deleteJson(route('admin.api.main-tasks.destroy', $mainTask))->assertNoContent();

        expect(MainTask::count())->toBe(0)
            ->and($product->fresh()->main_task_id)->toBeNull();
    });

    it('is leader only', function () {
        $this->actingAs(User::factory()->create());

        $this->deleteJson(route('admin.api.main-tasks.destroy', MainTask::factory()->create()))
            ->assertForbidden();
    });
});
