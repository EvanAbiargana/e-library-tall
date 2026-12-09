<div class="flex items-center justify-end gap-1 whitespace-nowrap">
    @if ($loan->status === 'pending')
        <form method="POST" action="{{ route('manage.loans.update', $loan) }}" class="flex items-center gap-1">
            @csrf
            @method('PUT')
            <input type="hidden" name="action" value="approve">
            <select name="duration_days" class="rounded border px-1 py-0.5 text-xs dark:bg-zinc-800">
                <option value="3">{{ __('3 hari') }}</option>
                <option value="7" selected>{{ __('7 hari') }}</option>
                <option value="14">{{ __('14 hari') }}</option>
            </select>
            <flux:button size="xs" variant="primary" type="submit">{{ __('Setujui') }}</flux:button>
        </form>

        <form method="POST" action="{{ route('manage.loans.update', $loan) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="action" value="reject">
            <flux:button size="xs" variant="danger" type="submit">{{ __('Tolak') }}</flux:button>
        </form>
    @endif

    @if (auth()->user()->isAdmin())
        <flux:button size="xs" icon="wrench-screwdriver" :href="route('admin.loans.override.form', $loan)" title="Override (khusus admin)" />
    @endif
</div>