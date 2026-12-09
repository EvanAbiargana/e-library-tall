<x-layouts::app :title="__('Edit Kategori')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Edit Kategori') }}</flux:heading>

        @include('partials.flash')

        @include('admin.categories._form', [
            'action' => route('admin.categories.update', $category),
            'category' => $category,
        ])
    </div>
</x-layouts::app>