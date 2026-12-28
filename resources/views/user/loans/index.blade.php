<x-layouts::app :title="__('Pinjaman Saya')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">{{ __('Pinjaman Saya') }}</flux:heading>
            <flux:button icon="book-open" :href="route('home')">{{ __('Cari buku') }}</flux:button>
        </div>

        @include('partials.flash')

        @if ($unpaidFineTotal > 0)
            <flux:callout variant="warning" icon="exclamation-triangle"
                :heading="__('Anda punya denda yang belum lunas: :amount', ['amount' => \App\Models\BookBatch::formatRupiah($unpaidFineTotal)])">
                {{ __('Bayar denda ke petugas perpustakaan. Rincian ada di kolom Denda pada tabel di bawah.') }}
            </flux:callout>
        @endif

        <div class="flex flex-wrap items-center gap-2">
            <label for="status-filter" class="text-sm">{{ __('Status') }}:</label>
            <select id="status-filter"
                    class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    onchange="window.LaravelDataTables['my-loans-table'].ajax.reload()">
                <option value="">{{ __('Semua') }}</option>
                @foreach (\App\Models\Loan::STATUSES as $status)
                    <option value="{{ $status }}">{{ ucfirst($status) }}</option>
                @endforeach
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