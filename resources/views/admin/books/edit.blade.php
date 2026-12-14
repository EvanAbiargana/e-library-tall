<x-layouts::app :title="__('Edit Buku')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Edit Buku') }}</flux:heading>

        @include('partials.flash')

        @include('admin.books._form', [
            'action' => route('admin.books.update', $book),
            'book' => $book,
        ])

        @include('admin.books._items', ['book' => $book, 'items' => $items])
    </div>
</x-layouts::app>