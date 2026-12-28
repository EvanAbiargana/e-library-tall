<x-layouts::app :title="__('Peminjaman')">
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">{{ __('Peminjaman') }}</flux:heading>
            <flux:button variant="primary" icon="plus" :href="route('manage.walk-in.create')">{{ __('Peminjaman langsung') }}</flux:button>
        </div>
        @include('partials.flash')
        <livewire:loans.toolbar />
        <flux:card>{{ $dataTable->table() }}</flux:card>
    </div>

    @include('partials.datatables')
    @push('scripts')
        {{ $dataTable->scripts() }}
        <script>
            window.loanStatus = '';
            document.addEventListener('livewire:init', () => {
                const table = () => window.LaravelDataTables['loans-table'];

                Livewire.on('loans-filter', ({ status }) => { window.loanStatus = status; table().ajax.reload(); });
                Livewire.on('loans-reload', () => table().ajax.reload(null, false));

                document.addEventListener('change', (e) => {
                    if (!e.target.classList.contains('row-check')) return;
                    const ids = [...document.querySelectorAll('.row-check:checked')].map(c => c.value);
                    Livewire.dispatch('selection-changed', { ids });
                });
            });
        </script>
    @endpush
</x-layouts::app>