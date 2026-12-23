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
                <flux:input name="supplier" label="{{ __('Supplier') }}" :value="old('supplier')" maxlength="150" />
                <flux:input type="number" name="unit_price" label="{{ __('Harga per eksemplar (Rp)') }}"
                            :value="old('unit_price')" min="0" step="1" />
                @error('unit_price') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
                <flux:textarea name="notes" label="{{ __('Keterangan') }}" rows="2">{{ old('notes') }}</flux:textarea>
                <div>
                    <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
                </div>
            </form>
        </flux:card>

        <flux:card>
            <div class="overflow-x-auto">
                <table data-datatable class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Batch') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Tanggal beli') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Supplier') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Keterangan') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Eksemplar') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Harga per eksemplar') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Total biaya') }}</th>
                            @foreach (\App\Models\BookItem::CONDITIONS as $condition)
                                <th class="py-2 pr-3 text-right font-medium">{{ \App\Models\BookItem::conditionLabel($condition) }}</th>
                            @endforeach
                            <th class="py-2" data-orderable="false"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($batches as $batch)
                            <tr class="border-b border-zinc-200 align-top dark:border-zinc-700">
                                <td class="py-2 pr-3 font-mono">{{ $batch->code }}</td>
                                <td class="py-2 pr-3" data-order="{{ $batch->purchased_at?->timestamp ?? 0 }}">{{ $batch->purchased_at->format('d/m/Y') }}</td>
                                <td class="py-2 pr-3">{{ $batch->supplier ?? '—' }}</td>
                                <td class="py-2 pr-3">{{ $batch->notes ?? '—' }}</td>
                                <td class="py-2 pr-3 text-right">{{ $batch->items_count }}</td>
                                <td class="py-2 pr-3 text-right whitespace-nowrap" data-order="{{ $batch->unit_price }}">{{ \App\Models\BookBatch::formatRupiah($batch->unit_price) }}</td>
                                <td class="py-2 pr-3 text-right whitespace-nowrap" data-order="{{ $batch->totalPrice() }}">{{ \App\Models\BookBatch::formatRupiah($batch->totalPrice()) }}</td>
                                @foreach (\App\Models\BookItem::CONDITIONS as $condition)
                                    <td class="py-2 pr-3 text-right">{{ $batch->getAttribute($condition.'_count') }}</td>
                                @endforeach
                                <td class="py-2 text-right">
                                    <flux:button size="sm" href="{{ route('admin.batches.edit', $batch) }}">{{ __('Edit') }}</flux:button>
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
                                <td colspan="12" class="py-4 text-zinc-500">{{ __('Belum ada batch pembelian.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
    </div>
    @include('partials.datatables')
</x-layouts::app>
