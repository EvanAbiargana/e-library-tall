@if ($loan->totalFine() > 0)
    <div class="whitespace-nowrap">
        <span class="font-medium">{{ \App\Models\BookBatch::formatRupiah($loan->totalFine()) }}</span>
        @if ($loan->fine_paid_at)
            <flux:badge size="sm" color="green">{{ __('Lunas') }}</flux:badge>
        @else
            <flux:badge size="sm" color="red">{{ __('Belum lunas') }}</flux:badge>
        @endif
    </div>
    <div class="text-xs text-zinc-500">
        @if ($loan->fine_late > 0){{ __('Terlambat') }}: {{ \App\Models\BookBatch::formatRupiah($loan->fine_late) }}@endif
        @if ($loan->fine_late > 0 && $loan->fine_damage > 0) · @endif
        @if ($loan->fine_damage > 0){{ __('Rusak') }}: {{ \App\Models\BookBatch::formatRupiah($loan->fine_damage) }}@endif
        @if (($loan->fine_late > 0 || $loan->fine_damage > 0) && $loan->fine_lost > 0) · @endif
        @if ($loan->fine_lost > 0){{ __('Hilang') }}: {{ \App\Models\BookBatch::formatRupiah($loan->fine_lost) }}@endif
    </div>
@else
    —
@endif