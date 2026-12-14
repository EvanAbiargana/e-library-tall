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
    <flux:input name="publisher" label="{{ __('Penerbit') }}" :value="old('publisher', $book->publisher ?? '')" />
    <flux:input name="year" type="number" label="{{ __('Tahun terbit') }}" min="1900" max="{{ date('Y') }}"
                :value="old('year', $book->year ?? '')" />
    <flux:textarea name="description" label="{{ __('Deskripsi') }}" rows="3">{{ old('description', $book->description ?? '') }}</flux:textarea>

    @unless (isset($book))
        <flux:input name="copies" type="number" min="1" max="50" label="{{ __('Jumlah eksemplar') }}"
                    :value="old('copies', 1)" />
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
                :required="! isset($book)" />

    <div class="flex gap-2">
        <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
        <flux:button :href="route('admin.books.index')">{{ __('Batal') }}</flux:button>
    </div>
</form>