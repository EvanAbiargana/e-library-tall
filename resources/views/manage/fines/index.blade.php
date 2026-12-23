<x-layouts::app :title="__('Denda')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Denda') }}</flux:heading>

        @include('partials.flash')

        <div class="grid gap-4 sm:grid-cols-3">
            <flux:card>
                <flux:text>{{ __('Belum lunas') }}</flux:text>
                <flux:heading size="xl">{{ $unpaidCount }}</flux:heading>
            </flux:card>
            <flux:card>
                <flux:text>{{ __('Total belum dibayar') }}</flux:text>
                <flux:heading size="xl" class="text-red-600 dark:text-red-400">{{ \App\Models\BookBatch::formatRupiah($unpaidTotal) }}</flux:heading>
            </flux:card>
            <flux:card>
                <flux:text>{{ __('Total sudah dibayar') }}</flux:text>
                <flux:heading size="xl">{{ \App\Models\BookBatch::formatRupiah($paidTotal) }}</flux:heading>
            </flux:card>
        </div>

        <flux:card>
            <form method="GET" action="{{ route('manage.fines.index') }}" class="flex flex-wrap items-end gap-2">
                <flux:select name="status" label="{{ __('Status') }}" class="max-w-48">
                    <flux:select.option value="unpaid" :selected="$status === 'unpaid'">{{ __('Belum lunas') }}</flux:select.option>
                    <flux:select.option value="paid" :selected="$status === 'paid'">{{ __('Lunas') }}</flux:select.option>
                    <flux:select.option value="all" :selected="$status === 'all'">{{ __('Semua') }}</flux:select.option>
                </flux:select>
                <flux:input name="q" label="{{ __('Anggota') }}" placeholder="{{ __('Nama atau email') }}" :value="$search" autocomplete="off" class="max-w-64" />
                <flux:button type="submit" variant="primary" icon="magnifying-glass">{{ __('Cari') }}</flux:button>
            </form>

            <div class="mt-4 overflow-x-auto">
                <table data-datatable data-paging="true" data-page-length="15" data-searching="false" class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Anggota') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Buku') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Dikembalikan') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Terlambat') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Rusak') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Hilang') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Total') }}</th>
                            <th class="py-2 font-medium">{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($fines as $loan)
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                <td class="py-2 pr-3">{{ $loan->user->name }}<br><span class="text-zinc-500">{{ $loan->user->email }}</span></td>
                                <td class="py-2 pr-3">{{ $loan->book->title }}<br><span class="font-mono text-zinc-500">{{ $loan->bookItem?->code }}</span></td>
                                <td class="whitespace-nowrap py-2 pr-3" data-order="{{ $loan->returned_at?->timestamp ?? 0 }}">{{ $loan->returned_at->translatedFormat('d M Y, H:i') }}</td>
                                <td class="whitespace-nowrap py-2 pr-3 text-right" data-order="{{ $loan->fine_late }}">{{ \App\Models\BookBatch::formatRupiah($loan->fine_late) }}</td>
                                <td class="whitespace-nowrap py-2 pr-3 text-right" data-order="{{ $loan->fine_damage }}">{{ \App\Models\BookBatch::formatRupiah($loan->fine_damage) }}</td>
                                <td class="whitespace-nowrap py-2 pr-3 text-right" data-order="{{ $loan->fine_lost }}">{{ \App\Models\BookBatch::formatRupiah($loan->fine_lost) }}</td>
                                <td class="whitespace-nowrap py-2 pr-3 text-right font-medium" data-order="{{ $loan->totalFine() }}">{{ \App\Models\BookBatch::formatRupiah($loan->totalFine()) }}</td>
                                <td class="py-2">
                                    @if ($loan->fine_paid_at)
                                        <flux:badge color="green" size="sm">{{ __('Lunas') }}</flux:badge>
                                        <div class="text-xs text-zinc-500">{{ $loan->fine_paid_at->translatedFormat('d M Y') }}</div>
                                    @else
                                        <form method="POST" action="{{ route('manage.fines.pay', $loan) }}">
                                            @csrf
                                            <flux:button type="submit" size="sm" variant="primary" icon="check">{{ __('Tandai lunas') }}</flux:button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-4 text-zinc-500">{{ __('Tidak ada denda.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        </flux:card>
    </div>
    @include('partials.datatables')
</x-layouts::app>
