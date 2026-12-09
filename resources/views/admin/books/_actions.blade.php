<div class="flex items-center justify-end gap-1 whitespace-nowrap">
    <flux:button size="xs" icon="pencil-square" :href="route('admin.books.edit', $book)" title="Edit" />

    <form method="POST" action="{{ route('admin.books.destroy', $book) }}" onsubmit="return confirm('{{ __('Hapus buku ini beserta filenya?') }}')">
        @csrf
        @method('DELETE')
        <flux:button size="xs" variant="danger" icon="trash" type="submit" title="Hapus" />
    </form>
</div>