<x-axis.drawer id="drawer-main-task-edit" mode="edit" icon="fa-list-check"
               breadcrumb="Main Task" title="Edit Main Task"
               description="Change the name or the product of this main task."
               submit="handleUpdateMainTask(event)">
    <x-axis.drawer.section title="Main Task">
        <x-axis.drawer.field label="Main Task name" for="edit-main-task-name" name="name" required span="full">
            <input type="text" id="edit-main-task-name" class="axis-input" required maxlength="255">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Product" for="edit-main-task-product" name="product_ids" span="full">
            <select id="edit-main-task-product" class="axis-input">
                <option value="">No product</option>
                @foreach ($projects as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
    </x-axis.drawer.section>
</x-axis.drawer>
