<x-layouts::app :title="__('Batch Pembelian')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Batch Pembelian') }}</flux:heading>

        @include('partials.flash')

        <flux:card class="max-w-xl">
            <flux:heading>{{ __('Tambah batch') }}</flux:heading>
            <flux:text>{{ __('Satu batch adalah satu kali pembelian. Pilih batch ini saat menambah eksemplar.') }}</flux:text>

            <form method="POST" action="{{ route('admin.batches.store') }}" class="mt-4 flex flex-col gap-4">
                @csrf
                <flux:input type="date" name="purchased_at" label="{{ __('Tanggal beli') }}"
                            :value="old('purchased_at', now()->toDateString())" max="{{ now()->toDateString() }}" required />
                <flux:textarea name="notes" label="{{ __('Keterangan') }}" rows="2">{{ old('notes') }}</flux:textarea>
                <div>
                    <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
                </div>
            </form>
        </flux:card>

        <flux:card>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Batch') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Tanggal beli') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Keterangan') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Eksemplar') }}</th>
                            @foreach (\App\Models\BookItem::CONDITIONS as $condition)
                                <th class="py-2 pr-3 text-right font-medium">{{ \App\Models\BookItem::conditionLabel($condition) }}</th>
                            @endforeach
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($batches as $batch)
                            <tr class="border-b border-zinc-200 align-top dark:border-zinc-700">
                                <td class="py-2 pr-3 font-mono">{{ $batch->code }}</td>
                                <td class="py-2 pr-3">{{ $batch->purchased_at->format('d/m/Y') }}</td>
                                <td class="py-2 pr-3">{{ $batch->notes ?? '—' }}</td>
                                <td class="py-2 pr-3 text-right">{{ $batch->items_count }}</td>
                                @foreach (\App\Models\BookItem::CONDITIONS as $condition)
                                    <td class="py-2 pr-3 text-right">{{ $batch->getAttribute($condition.'_count') }}</td>
                                @endforeach
                                <td class="py-2 text-right">
                                    @if ($batch->items_count > 0)
                                        <flux:button size="sm" href="{{ route('admin.batches.labels', $batch) }}" target="_blank">{{ __('Cetak label') }}</flux:button>
                                    @endif
                                    <form method="POST" action="{{ route('admin.batches.destroy', $batch) }}"
                                          onsubmit="return confirm(@js(__('Hapus batch ini?')))">
                                        @csrf
                                        @method('DELETE')
                                        <flux:button type="submit" size="sm" variant="danger">{{ __('Hapus') }}</flux:button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-4 text-zinc-500">{{ __('Belum ada batch pembelian.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
    </div>
</x-layouts::app>
