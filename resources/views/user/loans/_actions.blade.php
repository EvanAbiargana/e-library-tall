<div class="flex items-center justify-end gap-1 whitespace-nowrap">
    @if ($loan->isReadable() && $loan->book->hasDigital())
        <flux:button size="xs" variant="primary" icon="book-open" :href="route('read.show', $loan)">{{ __('Baca') }}</flux:button>
    @endif

    @if ($loan->canRenew())
        <form method="POST" action="{{ route('my-loans.renew', $loan) }}">
            @csrf
            <flux:button size="xs" type="submit">{{ __('Perpanjang') }}</flux:button>
        </form>
    @endif

    @if ($loan->status === 'pending')
        <form method="POST" action="{{ route('my-loans.destroy', $loan) }}" onsubmit="return confirm('{{ __('Batalkan pengajuan ini?') }}')">
            @csrf
            @method('DELETE')
            <flux:button size="xs" variant="danger" type="submit">{{ __('Batalkan') }}</flux:button>
        </form>
    @endif
</div>