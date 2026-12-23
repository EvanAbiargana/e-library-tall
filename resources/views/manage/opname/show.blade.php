@php($colors = ['found' => 'green', 'on_loan' => 'blue', 'missing' => 'red', 'unexpected' => 'amber'])
<x-layouts::app :title="$opname->title">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div>
            <flux:button size="sm" :href="route('manage.opname.index')">{{ __('Kembali') }}</flux:button>
        </div>

        <div>
            <flux:heading size="xl" level="1">{{ $opname->title }}</flux:heading>
            <flux:text>
                {{ $opname->location ?? __('Semua lokasi') }} ·
                {{ __('Dimulai :date oleh :name', ['date' => $opname->started_at->translatedFormat('d M Y, H:i'), 'name' => $opname->starter?->name ?? '—']) }}
                @unless ($opname->isRunning())
                    · {{ __('Selesai :date oleh :name', ['date' => $opname->finished_at->translatedFormat('d M Y, H:i'), 'name' => $opname->finisher?->name ?? '—']) }}
                @endunless
            </flux:text>
            @if ($opname->notes)
                <flux:text class="mt-1">{{ $opname->notes }}</flux:text>
            @endif
        </div>

        @include('partials.flash')

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <flux:card>
                <flux:text>{{ __('Seharusnya ada') }}</flux:text>
                <flux:heading size="xl">{{ $counts['expected'] }}</flux:heading>
            </flux:card>
            @foreach (\App\Models\StockOpname::RESULTS as $result)
                <flux:card>
                    <flux:text>{{ \App\Models\StockOpname::resultLabel($result) }}</flux:text>
                    <flux:heading size="xl">{{ $counts[$result] }}</flux:heading>
                </flux:card>
            @endforeach
        </div>

        @if ($opname->isRunning())
            <div class="grid gap-6 lg:grid-cols-2">
                <flux:card>
                    <form method="POST" action="{{ route('manage.opname.scan', $opname) }}" class="flex items-end gap-2">
                        @csrf
                        <flux:input name="code" label="{{ __('Kode eksemplar') }}" placeholder="BK-00001-01" autofocus autocomplete="off" class="flex-1" />
                        <flux:button type="submit" variant="primary" icon="qr-code">{{ __('Catat') }}</flux:button>
                        <x-scan-button field="code" data-scan-submit data-scan-continue />
                    </form>
                    <flux:text class="mt-2">{{ __('Pindai barcode eksemplar yang ada di rak, lalu tekan Enter.') }}</flux:text>
                    @error('code')
                        <flux:text class="mt-1 text-red-600">{{ $message }}</flux:text>
                    @enderror
                </flux:card>

                <flux:card>
                    <flux:heading>{{ __('Selesaikan') }}</flux:heading>
                    <form method="POST" action="{{ route('manage.opname.finish', $opname) }}" class="mt-3 flex flex-col gap-3"
                          onsubmit="return confirm(@js(__('Selesaikan stock opname ini? Hasilnya akan dikunci.')))">
                        @csrf
                        <flux:checkbox name="mark_missing" value="1" label="{{ __('Tandai eksemplar yang belum ditemukan sebagai hilang') }}" />
                        <flux:text size="sm">{{ __('Eksemplar yang sedang dipinjam anggota tidak ikut ditandai.') }}</flux:text>
                        <div>
                            <flux:button type="submit" variant="danger">{{ __('Selesaikan opname') }}</flux:button>
                        </div>
                    </form>
                </flux:card>
            </div>
        @endif

        <flux:card>
            <div class="flex flex-wrap gap-2">
                @foreach (\App\Models\StockOpname::RESULTS as $result)
                    <flux:button size="sm" :variant="$filter === $result ? 'primary' : 'filled'"
                                 :href="route('manage.opname.show', ['opname' => $opname, 'filter' => $result])">
                        {{ \App\Models\StockOpname::resultLabel($result) }} ({{ $counts[$result] }})
                    </flux:button>
                @endforeach
            </div>

            <div class="mt-4 overflow-x-auto">
                <table data-datatable data-paging="true" data-page-length="25" data-searching="true" class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Kode') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Buku') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Lokasi') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Status') }}</th>
                            <th class="py-2 font-medium">{{ __('Dipindai') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                <td class="py-2 pr-3 font-mono">
                                    <a class="underline" href="{{ route('admin.items.show', $row->book_item_id) }}">{{ $row->bookItem->code }}</a>
                                </td>
                                <td class="py-2 pr-3">{{ $row->bookItem->book?->title }}</td>
                                <td class="py-2 pr-3">{{ $row->bookItem->location ?? '—' }}</td>
                                <td class="py-2 pr-3">
                                    <flux:badge size="sm" :color="$colors[$filter]">{{ \App\Models\StockOpname::resultLabel($filter) }}</flux:badge>
                                    @if ($row->bookItem->status !== 'tersedia')
                                        <flux:badge size="sm" color="zinc">{{ ucfirst($row->bookItem->status) }}</flux:badge>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap py-2" data-order="{{ $row->scanned_at?->timestamp ?? 0 }}">
                                    @if ($row->scanned_at)
                                        {{ $row->scanned_at->translatedFormat('d M, H:i') }}
                                        <span class="text-zinc-500">· {{ $row->scanner?->name }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-zinc-500">{{ __('Tidak ada eksemplar pada kelompok ini.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
    </div>
    @include('partials.datatables')
</x-layouts::app>
