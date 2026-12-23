@php($stages = [
    'reserved' => __('Menunggu diambil'),
    'borrowed' => __('Dipinjam'),
    'overdue' => __('Terlambat'),
    'returned' => __('Dikembalikan'),
    'lost' => __('Hilang'),
])

<x-layouts::app :title="$item->code">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div>
            <flux:button size="sm" href="{{ route('admin.books.edit', $item->book_id) }}">{{ __('Kembali ke buku') }}</flux:button>
        </div>

        <div>
            <flux:heading size="xl" level="1" class="font-mono">{{ $item->code }}</flux:heading>
            <flux:text>{{ $item->book->title }} — {{ $item->book->author }}</flux:text>
        </div>

        <flux:card class="max-w-4xl">
            <flux:heading>{{ __('Keadaan sekarang') }}</flux:heading>
            <dl class="sm:grid-cols-3 lg:grid-cols-5">
                <div>
                    <dt class="text-zinc-500">{{ __('Status') }}</dt>
                    <dd class="font-medium">{{ ucfirst($item->status) }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('Kondisi') }}</dt>
                    <dd class="font-medium">{{ \App\Models\BookItem::conditionLabel($item->condition) }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('Batch') }}</dt>
                    <dd class="font-medium">{{ $item->batch?->code ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('Lokasi') }}</dt>
                    <dd class="font-medium">{{ $item->location ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('Catatan') }}</dt>
                    <dd class="font-medium">{{ $item->notes ?? '—' }}</dd>
                </div>
            </dl>
        </flux:card>

        <flux:card class="max-w-4xl">
            <flux:heading>{{ __('Riwayat status dan kondisi') }}</flux:heading>
            <div class="mt-4 overflow-x-auto">
                <table data-datatable class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Waktu') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Kejadian') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Perubahan') }}</th>
                            <th class="py-2 font-medium">{{ __('Oleh') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($item->logs as $log)
                            <tr class="border-b border-zinc-200 align-top dark:border-zinc-700">
                                <td class="py-2 pr-3 whitespace-nowrap" data-order="{{ $log->created_at?->timestamp ?? 0 }}">{{ $log->created_at?->translatedFormat('d M Y, H:i') ?? '—' }}</td>
                                <td class="py-2 pr-3">
                                    {{ \App\Models\BookItemLog::eventLabel($log->event) }}
                                    @if ($log->loan?->user)
                                        <flux:text size="sm">{{ __('Peminjam') }}: {{ $log->loan->user->name }}</flux:text>
                                    @endif
                                </td>
                                <td class="py-2 pr-3">
                                    @foreach ($log->changes() as $line)
                                        <div>{{ $line }}</div>
                                    @endforeach
                                </td>
                                <td class="py-2">{{ $log->user?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-4 text-zinc-500">{{ __('Belum ada riwayat. Eksemplar lama baru dicatat mulai dari perubahan berikutnya.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>

        <flux:card class="max-w-4xl">
            <flux:heading>{{ __('Riwayat peminjaman') }}</flux:heading>
            <div class="mt-4 overflow-x-auto">
                <table data-datatable class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Peminjam') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Diajukan') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Diserahkan') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Dikembalikan') }}</th>
                            <th class="py-2 font-medium">{{ __('Tahap') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($item->loans as $loan)
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                <td class="py-2 pr-3">{{ $loan->user->name }}</td>
                                <td class="py-2 pr-3" data-order="{{ $loan->requested_at?->timestamp ?? 0 }}">{{ $loan->requested_at?->translatedFormat('d M Y, H:i') ?? '—' }}</td>
                                <td class="py-2 pr-3" data-order="{{ $loan->handed_over_at?->timestamp ?? 0 }}">{{ $loan->handed_over_at?->translatedFormat('d M Y, H:i') ?? '—' }}</td>
                                <td class="py-2 pr-3" data-order="{{ $loan->returned_at?->timestamp ?? 0 }}">{{ $loan->returned_at?->translatedFormat('d M Y, H:i') ?? '—' }}</td>
                                <td class="py-2">{{ $stages[$loan->physicalStage()] ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-zinc-500">{{ __('Eksemplar ini belum pernah dipinjam.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
    </div>
    @include('partials.datatables')
</x-layouts::app>