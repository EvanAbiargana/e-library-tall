<x-layouts::app :title="__('Laporan Peminjaman')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Laporan Peminjaman') }}</flux:heading>

        @include('partials.flash')

        <flux:card>
            <div class="flex flex-wrap items-end gap-3">
                <div class="flex flex-col gap-1">
                    <label for="f-status" class="text-sm">{{ __('Status') }}</label>
                    <select id="f-status" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                        <option value="">{{ __('Semua') }}</option>
                        @foreach (\App\Models\Loan::STATUSES as $status)
                            <option value="{{ $status }}">{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex flex-col gap-1">
                    <label for="f-from" class="text-sm">{{ __('Dari tanggal') }}</label>
                    <input id="f-from" type="date" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                </div>

                <div class="flex flex-col gap-1">
                    <label for="f-to" class="text-sm">{{ __('Sampai tanggal') }}</label>
                    <input id="f-to" type="date" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                </div>

                <flux:button id="apply" variant="primary" icon="funnel">{{ __('Terapkan') }}</flux:button>
                <flux:button id="reset">{{ __('Reset') }}</flux:button>
                <div class="ml-auto flex gap-2">
                    <flux:button id="excel-link" icon="table-cells" :href="route('manage.reports.excel')">Excel</flux:button>
                    <flux:button id="pdf-link" icon="document-arrow-down" :href="route('manage.reports.pdf')">PDF</flux:button>
                    <flux:button id="print-link" icon="printer" :href="route('manage.reports.print')" target="_blank">{{ __('Cetak laporan') }}</flux:button>
                </div>
            </div>
        </flux:card>

        <flux:card>
            {{ $dataTable->table() }}
        </flux:card>
    </div>

    @include('partials.datatables')

    @push('scripts')
        {{ $dataTable->scripts() }}
        <script>
            const byId = (id) => document.getElementById(id);
            const reportTable = () => window.LaravelDataTables['loan-report-table'];
        
            const exportLinks = {
                'print-link': @js(route('manage.reports.print')),
                'excel-link': @js(route('manage.reports.excel')),
                'pdf-link': @js(route('manage.reports.pdf')),
            };
        
            function updateLinks() {
                const params = new URLSearchParams();
                ['status', 'from', 'to'].forEach((f) => {
                    const value = byId('f-' + f).value;
                    if (value) params.set(f, value);
                });
                const query = params.toString();
        
                Object.entries(exportLinks).forEach(([id, base]) => {
                    byId(id).href = base + (query ? '?' + query : '');
                });
            }
        
            byId('apply').addEventListener('click', () => {
                if (byId('f-from').value && byId('f-to').value && byId('f-from').value > byId('f-to').value) {
                    alert(@js(__('Tanggal awal tidak boleh lebih besar dari tanggal akhir.')));
                    return;
                }
                updateLinks();
                reportTable().ajax.reload();
            });
        
            byId('reset').addEventListener('click', () => {
                ['f-status', 'f-from', 'f-to'].forEach((id) => { byId(id).value = ''; });
                updateLinks();
                reportTable().ajax.reload();
            });
        </script>
    @endpush
</x-layouts::app>