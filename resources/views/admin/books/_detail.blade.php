@php($stages = [
    'reserved' => __('Menunggu diambil'),
    'borrowed' => __('Dipinjam'),
    'overdue' => __('Terlambat'),
    'returned' => __('Dikembalikan'),
    'lost' => __('Hilang'),
])

<div class="flex flex-col gap-5">
    {{-- Identitas buku --}}
    <div class="flex gap-4">
        @if ($book->cover)
            <img src="{{ asset('storage/'.$book->cover) }}" alt="" class="h-32 w-24 shrink-0 rounded object-cover">
        @endif
        <div class="min-w-0">
            <flux:heading size="lg">{{ $book->title }}</flux:heading>
            <flux:text>{{ $book->author }}</flux:text>
            <dl class="mt-2 grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-3">
                <div><dt class="text-zinc-500">{{ __('Kategori') }}</dt><dd>{{ $book->category?->name ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500">ISBN</dt><dd>{{ $book->isbn ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500">{{ __('Jenis') }}</dt><dd>{{ \App\Models\Book::typeLabel($book->type) }}</dd></div>
                <div><dt class="text-zinc-500">{{ __('Penerbit') }}</dt><dd>{{ $book->publisher ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500">{{ __('Tahun') }}</dt><dd>{{ $book->year ?? '—' }}</dd></div>
                <div><dt class="text-zinc-500">{{ __('Format digital') }}</dt><dd>{{ $book->hasDigital() && $book->file_type ? strtoupper($book->file_type) : '—' }}</dd></div>
            </dl>
            @if ($book->trashed())
                <flux:badge color="red" size="sm" class="mt-2">{{ __('Buku terhapus') }}</flux:badge>
            @endif
        </div>
    </div>

    {{-- Angka ringkas --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            __('Eksemplar') => $stats['total'],
            __('Tersedia') => $stats['free'],
            __('Sedang terpakai') => $stats['held'],
            __('Rusak / hilang') => $stats['rusak'].' / '.$stats['hilang'],
            __('Total peminjaman') => $stats['loans'],
            __('Pending') => $stats['pending'],
            __('Aktif') => $stats['aktif'],
        ] as $label => $value)
            <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                <div class="text-xs text-zinc-500">{{ $label }}</div>
                <div class="text-lg font-semibold">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    {{-- Eksemplar --}}
    <div>
        <flux:heading>{{ __('Eksemplar') }}</flux:heading>
        <div class="mt-2 overflow-x-auto">
            <table data-datatable class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                        <th class="py-2 pr-3 font-medium">{{ __('Kode') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Status') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Kondisi') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Lokasi') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Batch') }}</th>
                        <th class="py-2 font-medium">{{ __('Dipegang oleh') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr class="border-b border-zinc-200 dark:border-zinc-700">
                            <td class="py-2 pr-3 font-mono"><a href="{{ route('admin.items.show', $item) }}" class="underline">{{ $item->code }}</a></td>
                            <td class="py-2 pr-3">{{ ucfirst($item->status) }}</td>
                            <td class="py-2 pr-3">{{ \App\Models\BookItem::conditionLabel($item->condition) }}</td>
                            <td class="py-2 pr-3">{{ $item->location ?? '—' }}</td>
                            <td class="py-2 pr-3">{{ $item->batch?->code ?? '—' }}</td>
                            <td class="py-2">{{ $item->loans->first()?->user?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-3 text-zinc-500">{{ __('Belum ada eksemplar untuk buku ini.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Peminjaman terakhir --}}
    <div>
        <flux:heading>{{ __('Peminjaman terakhir') }}</flux:heading>
        <div class="mt-2 overflow-x-auto">
            <table data-datatable class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                        <th class="py-2 pr-3 font-medium">{{ __('Peminjam') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Eksemplar') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Status') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Tahap') }}</th>
                        <th class="py-2 font-medium">{{ __('Diajukan') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($loans as $loan)
                        <tr class="border-b border-zinc-200 dark:border-zinc-700">
                            <td class="py-2 pr-3">{{ $loan->user?->name ?? '—' }}</td>
                            <td class="py-2 pr-3 font-mono">{{ $loan->bookItem?->code ?? '—' }}</td>
                            <td class="py-2 pr-3">{{ ucfirst($loan->status) }}</td>
                            <td class="py-2 pr-3">{{ $stages[$loan->physicalStage()] ?? '—' }}</td>
                            <td class="py-2" data-order="{{ $loan->requested_at?->timestamp ?? 0 }}">{{ $loan->requested_at?->format('d M Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-3 text-zinc-500">{{ __('Belum ada peminjaman.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @unless ($book->trashed())
        <div class="flex justify-end gap-2">
            <flux:button size="sm" icon="pencil-square" :href="route('admin.books.edit', $book)">{{ __('Edit buku & kelola eksemplar') }}</flux:button>
        </div>
    @endunless
</div>
