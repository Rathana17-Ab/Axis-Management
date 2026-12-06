<x-axis.drawer id="drawer-main-task-create" mode="create" icon="fa-list-check"
               breadcrumb="Main Task" title="New Main Task"
               description="Name the main task and choose the product that belongs to it."
               submit="handleAddMainTask(event)" submit-label="Create main task">
    <x-axis.drawer.section title="Main Task">
        <x-axis.drawer.field label="Main Task name" for="add-main-task-name" name="name" required span="full">
            <input type="text" id="add-main-task-name" placeholder="e.g. Laravel System" class="axis-input" required maxlength="255">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Product" for="add-main-task-product" name="product_ids" span="full">
            <select id="add-main-task-product" class="axis-input">
                <option value="">Select a product…</option>
                @foreach ($projects as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
    </x-axis.drawer.section>
</x-axis.drawer>
