<div class="flex justify-end gap-1">
    <flux:button size="xs" :href="route('admin.categories.edit', $category)">{{ __('Edit') }}</flux:button>
    <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" onsubmit="return confirm('{{ __('Hapus kategori ini?') }}')">
        @csrf @method('DELETE')
        <flux:button size="xs" variant="danger" type="submit">{{ __('Hapus') }}</flux:button>
    </form>
</div>