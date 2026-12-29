<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="flex max-w-xl flex-col gap-4">
    @csrf
    @isset($book)
        @method('PUT')
    @endisset

    <flux:select name="category_id" label="{{ __('Kategori') }}" placeholder="{{ __('Pilih kategori') }}">
        @foreach ($categories as $category)
            <flux:select.option value="{{ $category->id }}"
                :selected="(int) old('category_id', $book->category_id ?? 0) === $category->id">
                {{ $category->name }}
            </flux:select.option>
        @endforeach
    </flux:select>

    <flux:input name="title" label="{{ __('Judul') }}" :value="old('title', $book->title ?? '')" required />
    <flux:input name="author" label="{{ __('Penulis') }}" :value="old('author', $book->author ?? '')" required />
    <flux:input name="isbn" label="ISBN" placeholder="978-3-16-148410-0" :value="old('isbn', $book->isbn ?? '')"
                description="{{ __('ISBN-10 atau ISBN-13, tanda hubung boleh dipakai. Boleh dikosongkan.') }}" />
    <x-scan-button field="isbn" />
    <flux:input name="publisher" label="{{ __('Penerbit') }}" :value="old('publisher', $book->publisher ?? '')" />
    <flux:input name="year" type="number" label="{{ __('Tahun terbit') }}" min="1900" max="{{ date('Y') }}"
                :value="old('year', $book->year ?? '')" />
    <flux:select name="type" label="{{ __('Jenis buku') }}">
        @foreach (\App\Models\Book::TYPES as $type)
            <flux:select.option value="{{ $type }}" :selected="old('type', $book->type ?? 'keduanya') === $type">
                {{ \App\Models\Book::typeLabel($type) }}
            </flux:select.option>
        @endforeach
    </flux:select>
    <flux:input name="ddc" label="{{ __('Klasifikasi DDC') }}" :value="old('ddc', $book->ddc ?? '')" />
    <flux:input name="call_number" label="{{ __('Nomor panggil') }}" :value="old('call_number', $book->call_number ?? '')" />
    <flux:input name="digital_slots" type="number" min="1" max="1000" label="{{ __('Slot digital') }}"
                description="{{ __('Jumlah pembaca online bersamaan. Diabaikan untuk buku fisik.') }}"
                :value="old('digital_slots', $book->digital_slots ?? 3)" />
    <flux:textarea name="description" label="{{ __('Deskripsi') }}" rows="3">{{ old('description', $book->description ?? '') }}</flux:textarea>

    @unless (isset($book))
        <flux:input name="copies" type="number" min="1" max="50" label="{{ __('Jumlah eksemplar') }}"
                    description="{{ __('Diabaikan untuk buku digital.') }}" :value="old('copies', 1)" />
        @include('admin.books._batch-select')
    @endunless

    @if (isset($book) && $book->cover)
        <img src="{{ asset('storage/'.$book->cover) }}" alt="{{ __('Cover saat ini') }}" class="h-32 w-auto rounded">
    @endif
    <flux:input type="file" name="cover" accept="image/*"
                :label="isset($book) ? __('Ganti cover (kosongkan jika tidak diganti)') : __('Cover (jpg, png, webp, maks 2 MB)')"
                :required="! isset($book)" />

    <flux:input type="file" name="file" accept=".pdf,.epub"
                :label="isset($book) ? __('Ganti file buku (kosongkan jika tidak diganti)') : __('File buku (pdf/epub, maks 20 MB)')"
                description="{{ __('Wajib untuk buku digital dan keduanya. Kosongkan untuk buku fisik.') }}" />

    <div class="flex gap-2">
        <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
        <flux:button :href="route('admin.books.index')">{{ __('Batal') }}</flux:button>
    </div>
</form>