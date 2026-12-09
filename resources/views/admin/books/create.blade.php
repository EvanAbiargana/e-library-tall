<x-layouts::app :title="__('Tambah Buku')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Tambah Buku') }}</flux:heading>

        @include('partials.flash')

        @include('admin.books._form', ['action' => route('admin.books.store')])
    </div>
</x-layouts::app>