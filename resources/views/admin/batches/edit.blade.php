<x-layouts::app :title="__('Edit Batch').' '.$batch->code">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div>
            <flux:heading size="xl" level="1">{{ __('Edit Batch') }} <span class="font-mono">{{ $batch->code }}</span></flux:heading>
            <flux:text>
                {{ $batch->items_count }} {{ __('eksemplar') }} ·
                {{ __('Total biaya') }}: {{ \App\Models\BookBatch::formatRupiah($batch->totalPrice()) }}
            </flux:text>
        </div>

        @include('partials.flash')

        <flux:card class="max-w-xl">
            <flux:heading>{{ __('Data pembelian') }}</flux:heading>

            <form method="POST" action="{{ route('admin.batches.update', $batch) }}" class="mt-4 flex flex-col gap-4">
                @csrf
                @method('PUT')
                <flux:input type="date" name="purchased_at" label="{{ __('Tanggal beli') }}"
                            :value="old('purchased_at', $batch->purchased_at->toDateString())" max="{{ now()->toDateString() }}" required />
                @error('purchased_at') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
                <flux:input name="supplier" label="{{ __('Supplier') }}" :value="old('supplier', $batch->supplier)" maxlength="150" />
                @error('supplier') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
                <flux:input type="number" name="unit_price" label="{{ __('Harga per eksemplar (Rp)') }}"
                            :value="old('unit_price', $batch->unit_price)" min="0" step="1" />
                @error('unit_price') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
                <flux:textarea name="notes" label="{{ __('Keterangan') }}" rows="2">{{ old('notes', $batch->notes) }}</flux:textarea>
                @error('notes') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
                    <flux:button :href="route('admin.batches.index')">{{ __('Kembali') }}</flux:button>
                </div>
            </form>
        </flux:card>

        <flux:card class="max-w-xl">
            <flux:heading>{{ __('Isi batch') }}</flux:heading>
            <flux:text>{{ __('Jumlah eksemplar per judul. Untuk mengurangi jumlah, hapus eksemplarnya di halaman buku.') }}</flux:text>

            <table data-datatable class="mt-4 w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                        <th class="py-2 pr-3 font-medium">{{ __('Buku') }}</th>
                        <th class="py-2 text-right font-medium">{{ __('Eksemplar') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($contents as $row)
                        <tr class="border-b border-zinc-200 dark:border-zinc-700">
                            <td class="py-2 pr-3">{{ $row['title'] }}</td>
                            <td class="py-2 text-right">{{ $row['count'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="py-4 text-zinc-500">{{ __('Batch ini belum punya eksemplar.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <form method="POST" action="{{ route('admin.batches.items.store', $batch) }}" class="mt-6 flex flex-col gap-4 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                @csrf
                <flux:heading size="sm">{{ __('Tambah jumlah') }}</flux:heading>
                <flux:select name="book_id" label="{{ __('Buku') }}" required>
                    <flux:select.option value="">{{ __('Pilih buku') }}</flux:select.option>
                    @foreach ($books as $book)
                        <flux:select.option value="{{ $book->id }}" :selected="(int) old('book_id') === $book->id">
                            {{ $book->title }} — {{ $book->author }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
                @error('book_id') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
                <div class="flex gap-4">
                    <flux:input type="number" name="count" label="{{ __('Jumlah') }}" :value="old('count', 1)" min="1" max="50" class="w-32" />
                    <flux:input name="location" label="{{ __('Lokasi / rak') }}" :value="old('location')" maxlength="100" />
                </div>
                @error('count') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
                @error('location') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
                <div>
                    <flux:button type="submit">{{ __('Tambah eksemplar') }}</flux:button>
                </div>
            </form>
        </flux:card>
    </div>
    @include('partials.datatables')
</x-layouts::app>
