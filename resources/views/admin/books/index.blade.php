<x-layouts::app :title="__('Buku')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">{{ __('Buku') }}</flux:heading>
            <flux:button variant="primary" icon="plus" :href="route('admin.books.create')">{{ __('Tambah') }}</flux:button>
        </div>

        @include('partials.flash')

        <div class="flex flex-wrap items-center gap-2">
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

        <flux:text class="text-sm">{{ __('Klik baris buku untuk melihat detailnya.') }}</flux:text>

        <flux:card>
            {{ $dataTable->table() }}
        </flux:card>
    </div>

    <flux:modal name="book-detail" class="w-full max-w-4xl">
        <div id="book-detail-body" class="min-h-32"></div>
    </flux:modal>

    <style>
        #books-table tbody tr[id] { cursor: pointer; }
    </style>

    @include('partials.datatables')

    @push('scripts')
        {{ $dataTable->scripts() }}
        <script>
            const detailUrl = @js(route('admin.books.detail', ':id'));

            document.addEventListener('click', async (event) => {
                const row = event.target.closest('#books-table tbody tr');

                // Abaikan klik di tombol/tautan (edit, hapus, pulihkan) dan baris kosong
                if (! row || ! row.id || event.target.closest('a, button, form, input, select')) {
                    return;
                }

                const body = document.getElementById('book-detail-body');
                body.innerHTML = @js(__('Memuat...'));
                Flux.modal('book-detail').show();

                try {
                    const response = await fetch(detailUrl.replace(':id', row.id), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    });

                    if (! response.ok) {
                        throw new Error('Gagal memuat');
                    }

                    body.innerHTML = await response.text();
                    window.initDataTables(body, false);
                } catch (error) {
                    body.innerHTML = @js(__('Detail buku gagal dimuat. Silakan coba lagi.'));
                }
            });
        </script>
    @endpush
</x-layouts::app>