<div class="flex items-center justify-end gap-1 whitespace-nowrap">
    @if ($book->trashed())
        <form method="POST" action="{{ route('admin.books.restore', $book) }}">
            @csrf
            @method('PATCH')
            <flux:button size="xs" icon="arrow-uturn-left" type="submit" title="{{ __('Pulihkan') }}" />
        </form>
    @else
    <flux:button size="xs" icon="pencil-square" :href="route('admin.books.edit', $book)" title="Edit" />

    <form method="POST" action="{{ route('admin.books.destroy', $book) }}" onsubmit="return confirm('{{ __('Hapus buku ini? Riwayat peminjamannya tetap tersimpan dan bukunya bisa dipulihkan.') }}')">
        @csrf
        @method('DELETE')
        <flux:button size="xs" variant="danger" icon="trash" type="submit" title="Hapus" />
    </form>
    @endif
</div>