<x-layouts::app :title="__('User')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">{{ __('User') }}</flux:heading>
            <flux:button variant="primary" icon="plus" :href="route('admin.users.create')">{{ __('Tambah') }}</flux:button>
        </div>

        @include('partials.flash')

        <div class="flex flex-wrap items-center gap-2">
            <label for="role-filter" class="text-sm">{{ __('Role') }}:</label>
            <select id="role-filter"
                    class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    onchange="window.LaravelDataTables['users-table'].ajax.reload()">
                <option value="">{{ __('Semua') }}</option>
                <option value="admin">{{ __('Admin') }}</option>
                <option value="petugas">{{ __('Petugas') }}</option>
                <option value="user">{{ __('User') }}</option>
            </select>

            <label for="trashed-filter" class="ml-4 text-sm">{{ __('Tampilkan') }}:</label>
            <select id="trashed-filter"
                    class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    onchange="window.LaravelDataTables['users-table'].ajax.reload()">
                <option value="">{{ __('User aktif') }}</option>
                <option value="1">{{ __('User terhapus') }}</option>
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