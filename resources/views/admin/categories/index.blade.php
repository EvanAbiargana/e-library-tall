<x-layouts::app :title="__('Kategori')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">{{ __('Kategori') }}</flux:heading>
            <flux:button variant="primary" icon="plus" :href="route('admin.categories.create')">{{ __('Tambah') }}</flux:button>
        </div>

        @include('partials.flash')

        <flux:card>
            {{ $dataTable->table() }}
        </flux:card>
    </div>

    @include('partials.datatables')

    @push('scripts')
        {{ $dataTable->scripts() }}
    @endpush
</x-layouts::app>