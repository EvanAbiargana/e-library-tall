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

        @if ($reservations->isNotEmpty())
            <flux:card>
                <flux:heading>{{ __('Antrean saya') }}</flux:heading>
                @foreach ($reservations as $reservation)
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span>
                            {{ $reservation->book?->title }} ({{ $reservation->format }})
                            @if ($reservation->hold_until)
                                — {{ __('Giliran Anda, pinjam sebelum :date', ['date' => $reservation->hold_until->translatedFormat('d M Y, H:i')]) }}
                            @endif
                        </span>
                        <form method="POST" action="{{ route('reservations.destroy', $reservation) }}">
                            @csrf
                            @method('DELETE')
                            <flux:button size="xs" type="submit">{{ __('Keluar antrean') }}</flux:button>
                        </form>
                    </div>
                @endforeach
            </flux:card>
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