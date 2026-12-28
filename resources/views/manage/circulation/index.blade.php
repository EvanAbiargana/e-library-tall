<x-layouts::app :title="__('Sirkulasi')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Sirkulasi Buku Fisik') }}</flux:heading>

        @include('partials.flash')

        <flux:card class="max-w-xl">
            <form method="GET" action="{{ route('manage.circulation.index') }}" class="flex items-end gap-2">
                <flux:input name="code" label="{{ __('Kode eksemplar') }}" placeholder="BK-00001-01"
                            :value="$code" autofocus autocomplete="off" class="flex-1" />
                <flux:button type="submit" variant="primary" icon="magnifying-glass">{{ __('Cari') }}</flux:button>
                <x-scan-button field="code" data-scan-submit />
            </form>
            <flux:text class="mt-2">{{ __('Ketik atau pindai barcode eksemplar, lalu tekan Enter.') }}</flux:text>
        </flux:card>

        @if ($code !== '')
            @include('manage.circulation._result')
        @endif

        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ([
                ['title' => __('Menunggu diambil'), 'loans' => $reserved, 'empty' => __('Tidak ada eksemplar yang menunggu diambil.')],
                ['title' => __('Sedang dipinjam'), 'loans' => $borrowed, 'empty' => __('Tidak ada buku fisik yang sedang dipinjam.')],
            ] as $list)
                <flux:card>
                    <flux:heading>{{ $list['title'] }}</flux:heading>
                    <div class="mt-3 overflow-x-auto">
                        <table data-datatable class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                                    <th class="py-2 pr-3 font-medium">{{ __('Kode') }}</th>
                                    <th class="py-2 pr-3 font-medium">{{ __('Buku') }}</th>
                                    <th class="py-2 pr-3 font-medium">{{ __('Anggota') }}</th>
                                    <th class="py-2 font-medium">{{ __('Batas') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($list['loans'] as $row)
                                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                        <td class="py-2 pr-3 font-mono">
                                            <a class="underline" href="{{ route('manage.circulation.index', ['code' => $row->bookItem?->code]) }}">{{ $row->bookItem?->code }}</a>
                                        </td>
                                        <td class="py-2 pr-3">{{ $row->book->title }}</td>
                                        <td class="py-2 pr-3">{{ $row->user->name }}</td>
                                        <td class="whitespace-nowrap py-2 {{ $row->isOverdue() ? 'font-medium text-red-600 dark:text-red-400' : '' }}" data-order="{{ ($row->isReserved() ? $row->pickup_deadline : $row->expires_at)?->timestamp ?? 0 }}">
                                            {{ ($row->isReserved() ? ($row->pickup_deadline ?? $row->expires_at) : $row->expires_at)->translatedFormat('d M, H:i') }}
                                            @if ($row->isOverdue())
                                                <br>{{ __('Terlambat :days hari', ['days' => $row->daysLate()]) }}
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-4 text-zinc-500">{{ $list['empty'] }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </flux:card>
            @endforeach
        </div>
    </div>
    @include('partials.datatables')
</x-layouts::app>
