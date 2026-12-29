<flux:modal :name="'buku-'.$book->id" class="w-[calc(100vw-2rem)] max-w-2xl">
    <div class="flex flex-col gap-5">
        <div class="flex flex-col gap-4 sm:flex-row">
            @if ($book->cover)
                <img src="{{ asset('storage/'.$book->cover) }}" alt="Cover {{ $book->title }}" loading="lazy"
                     class="aspect-[3/4] w-32 shrink-0 self-center rounded-lg object-cover sm:w-44 sm:self-start">
            @endif

            <div class="min-w-0 flex-1">
                <flux:heading size="lg" class="pe-8">{{ $book->title }}</flux:heading>
                <flux:text>{{ $book->author }}</flux:text>

                <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    @foreach ([
                        __('Kategori') => $book->category->name,
                        __('Jenis') => \App\Models\Book::typeLabel($book->type),
                        __('Penerbit') => $book->publisher,
                        __('Tahun terbit') => $book->year,
                        'ISBN' => $book->isbn,
                        __('Ketersediaan') => ! $book->hasPhysical()
                            ? __('Digital, selalu tersedia')
                            : ($book->usable_items_count === 0
                                ? __('Belum ada eksemplar')
                                : __('Tersedia :available dari :total', ['available' => $book->availableCount(), 'total' => $book->usable_items_count])),
                    ] as $label => $value)
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
                        <dd class="break-words">{{ filled($value) ? $value : '—' }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>

        <div>
            <flux:heading>{{ __('Deskripsi') }}</flux:heading>
            <flux:text class="mt-1 whitespace-pre-line break-words">{{ filled($book->description) ? $book->description : __('Belum ada deskripsi.') }}</flux:text>
        </div>

        @include('partials.book-action')
    </div>
    @if ($book->ddc || $book->call_number)
        <flux:text class="mt-2">{{ __('Nomor panggil') }}: {{ $book->call_number ?? '-' }}, DDC {{ $book->ddc ?? '-' }}</flux:text>
    @endif
</flux:modal>
