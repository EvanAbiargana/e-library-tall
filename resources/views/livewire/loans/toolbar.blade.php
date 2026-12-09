<div class="flex flex-col gap-3">
    <div class="flex flex-wrap gap-2">
        @foreach ($tabs as $value => $label)
            <flux:button size="sm" :variant="$status === (string) $value ? 'primary' : 'outline'" wire:click="setStatus('{{ $value }}')">
                {{ $label }}
                <flux:badge size="sm" class="ml-1">{{ $counts[$value] ?? 0 }}</flux:badge>
            </flux:button>
        @endforeach
    </div>

    @if (count($selected))
        <div class="flex flex-wrap items-center gap-3 rounded-lg border p-3 dark:border-zinc-700">
            <flux:text>{{ count($selected) }} {{ __('dipilih') }}</flux:text>
            <flux:select wire:model="duration" size="sm" class="w-28">
                <flux:select.option value="3">{{ __('3 hari') }}</flux:select.option>
                <flux:select.option value="7">{{ __('7 hari') }}</flux:select.option>
                <flux:select.option value="14">{{ __('14 hari') }}</flux:select.option>
            </flux:select>
            <flux:button size="sm" variant="primary" wire:click="bulkApprove" wire:confirm="Setujui peminjaman terpilih?">{{ __('Setujui') }}</flux:button>
            <flux:button size="sm" variant="danger" wire:click="bulkReject" wire:confirm="Tolak peminjaman terpilih?">{{ __('Tolak') }}</flux:button>
        </div>
    @endif
</div>