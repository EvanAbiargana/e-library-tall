<flux:card class="max-w-4xl">
    <flux:heading>{{ __('Eksemplar') }}</flux:heading>
    <flux:text>{{ __('Setiap eksemplar punya kode sendiri. Eksemplar yang rusak atau hilang tidak dihitung tersedia.') }}</flux:text>
    <flux:button size="sm" href="{{ route('admin.books.labels', $book) }}" target="_blank" class="mt-3">
        {{ __('Cetak semua label') }}
    </flux:button>

    @if ($errors->hasAny(['count', 'batch_id', 'status', 'condition', 'location', 'notes']))
        <flux:callout variant="danger" icon="exclamation-triangle" class="mt-3">
            <flux:callout.text>{{ $errors->first() }}</flux:callout.text>
        </flux:callout>
    @endif

    <div class="mt-4 overflow-x-auto">
        <table data-datatable class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                    <th class="py-2 pr-3 font-medium">{{ __('Kode') }}</th>
                    <th class="py-2 pr-3 font-medium">{{ __('Sedang dipinjam oleh') }}</th>
                    <th class="py-2 pr-3 font-medium">{{ __('Status, kondisi, batch, lokasi, dan catatan') }}.</th>
                    <th class="py-2" data-orderable="false"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    @php($holder = $item->loans->first())
                    <tr class="border-b border-zinc-200 align-top dark:border-zinc-700">
                        <td class="py-2 pr-3 font-mono">
                            <a href="{{ route('admin.items.show', $item) }}" class="underline">{{ $item->code }}</a>
                        </td>
                        <td class="py-2 pr-3">{{ $holder?->user?->name ?? '—' }}</td>
                        <td class="py-2 pr-3" data-order="{{ $item->status.' '.$item->condition.' '.$item->location }}">
                            <form method="POST" action="{{ route('admin.items.update', $item) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <flux:select name="status" size="sm" class="w-32">
                                    @foreach (\App\Models\BookItem::STATUSES as $status)
                                        <flux:select.option value="{{ $status }}" :selected="$item->status === $status">
                                            {{ ucfirst($status) }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:select name="condition" size="sm" class="w-40">
                                    @foreach (\App\Models\BookItem::CONDITIONS as $condition)
                                        <flux:select.option value="{{ $condition }}" :selected="$item->condition === $condition">
                                            {{ \App\Models\BookItem::conditionLabel($condition) }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:select name="batch_id" size="sm" class="w-40">
                                    <flux:select.option value="">{{ __('Tanpa batch') }}</flux:select.option>
                                    @foreach ($batches as $batch)
                                        <flux:select.option value="{{ $batch->id }}" :selected="(int) $item->batch_id === $batch->id">
                                            {{ $batch->code }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:input name="location" size="sm" :value="$item->location" placeholder="{{ __('Lokasi / rak') }}" class="w-40" />
                                <flux:input name="notes" size="sm" :value="$item->notes" placeholder="{{ __('Catatan') }}" class="w-48" />
                                <flux:button type="submit" size="sm">{{ __('Simpan') }}</flux:button>
                            </form>
                        </td>
                        <td class="py-2 text-right">
                            <div class="flex justify-end gap-2">
                                <flux:button size="sm" href="{{ route('admin.items.label', $item) }}" target="_blank">{{ __('Label') }}</flux:button>
                                <form method="POST" action="{{ route('admin.items.destroy', $item) }}"
                                      onsubmit="return confirm(@js(__('Hapus eksemplar ini?')))">
                                    @csrf
                                    @method('DELETE')
                                    <flux:button type="submit" size="sm" variant="danger">{{ __('Hapus') }}</flux:button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="py-4 text-zinc-500">{{ __('Belum ada eksemplar untuk buku ini.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('admin.books.items.store', $book) }}" class="mt-4 flex items-end gap-2">
        @csrf
        <flux:input name="count" type="number" min="1" max="50" :value="old('count', 1)"
                    label="{{ __('Tambah eksemplar') }}" class="w-40" />
        <div class="w-full sm:w-64">@include('admin.books._batch-select')</div>
        <flux:input name="location" :value="old('location')" label="{{ __('Lokasi / rak') }}" class="w-48" />
        <flux:button type="submit">{{ __('Tambah') }}</flux:button>
    </form>

    @if (($trashedItems ?? collect())->isNotEmpty())
        <div class="mt-6 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:heading size="sm">{{ __('Eksemplar terhapus') }}</flux:heading>
            <flux:text size="sm">{{ __('Riwayatnya tetap tersimpan dan eksemplar bisa dipulihkan.') }}</flux:text>

            <ul class="mt-2 space-y-2 text-sm">
                @foreach ($trashedItems as $trashed)
                    <li class="flex items-center justify-between gap-3">
                        <a href="{{ route('admin.items.show', $trashed) }}" class="font-mono underline">{{ $trashed->code }}</a>
                        <form method="POST" action="{{ route('admin.items.restore', $trashed) }}">
                            @csrf
                            @method('PATCH')
                            <flux:button type="submit" size="sm">{{ __('Pulihkan') }}</flux:button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</flux:card>
    @include('partials.datatables')
