<x-layouts::app :title="__('Tambah Kategori')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Tambah Kategori') }}</flux:heading>

        @include('partials.flash')

        @include('admin.categories._form', ['action' => route('admin.categories.store')])
    </div>
</x-layouts::app>