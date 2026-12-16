<x-layouts::app :title="__('Buku')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div class="flex items-center justify-between">
            <flux:heading size="xl" level="1">{{ __('Buku') }}</flux:heading>
            <flux:button variant="primary" icon="plus" :href="route('admin.books.create')">{{ __('Tambah') }}</flux:button>
        </div>

        @include('partials.flash')

        <div class="flex items-center gap-2">
            <label for="category-filter" class="text-sm">{{ __('Kategori') }}:</label>
            <select id="category-filter"
                    class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    onchange="window.LaravelDataTables['books-table'].ajax.reload()">
                <option value="">{{ __('Semua') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>

            <label for="trashed-filter" class="ml-4 text-sm">{{ __('Tampilkan') }}:</label>
            <select id="trashed-filter"
                    class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    onchange="window.LaravelDataTables['books-table'].ajax.reload()">
                <option value="">{{ __('Buku aktif') }}</option>
                <option value="1">{{ __('Buku terhapus') }}</option>
            </select>
        </div>

        <flux:card>
            {{ $dataTable->table() }}
        </flux:card>
    </div>

    @include('partials.datatables')

    @push('scripts')
        {{ $dataTable->scripts() }}
    @endpush
</x-layouts::app>