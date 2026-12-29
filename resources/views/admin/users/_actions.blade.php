<div class="flex items-center justify-end gap-1 whitespace-nowrap">
    @if ($user->trashed())
        <form method="POST" action="{{ route('admin.users.restore', $user) }}">
            @csrf
            @method('PATCH')
            <flux:button size="xs" icon="arrow-uturn-left" type="submit" title="{{ __('Pulihkan') }}" />
        </form>
    @else
    @if ($user->role === 'user' && ! $user->trashed())
        <flux:button size="xs" :href="route('manage.members.card', $user)">{{ __('Kartu') }}</flux:button>
            <flux:button size="xs" :href="route('manage.members.clearance', $user)">{{ __('Bebas pustaka') }}</flux:button>
    @endif
    <flux:button size="xs" icon="pencil-square" :href="route('admin.users.edit', $user)" title="Edit" />

    @unless ($user->is(auth()->user()))
        <form method="POST" action="{{ route('admin.users.toggle', $user) }}">
            @csrf
            @method('PATCH')
            <flux:button
                size="xs"
                type="submit"
                :icon="$user->is_active ? 'no-symbol' : 'check-circle'"
                :title="$user->is_active ? __('Nonaktifkan') : __('Aktifkan')"
            />
        </form>

        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm('{{ __('Hapus user ini? Riwayat peminjamannya tetap tersimpan dan akunnya bisa dipulihkan.') }}')">
            @csrf
            @method('DELETE')
            <flux:button size="xs" variant="danger" icon="trash" type="submit" title="Hapus" />
        </form>
    @endunless
    @endif
</div>