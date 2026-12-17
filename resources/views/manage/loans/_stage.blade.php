@php($stage = $loan->physicalStage())
@if ($stage)
    <div class="mt-1 text-xs {{ $stage === 'overdue' ? 'font-medium text-red-600 dark:text-red-400' : 'text-zinc-500' }}">
        @switch($stage)
            @case('reserved')
                {{ __('Siap diambil sebelum :date', ['date' => $loan->expires_at->translatedFormat('d M, H:i')]) }}
                @break
            @case('borrowed')
                {{ __('Sudah diambil, kembalikan sebelum :date', ['date' => $loan->expires_at->translatedFormat('d M, H:i')]) }}
                @break
            @case('overdue')
                {{ __('Terlambat :days hari', ['days' => $loan->daysLate()]) }}
                @break
            @case('lost')
                {{ __('Dilaporkan hilang :date', ['date' => $loan->lost_at->translatedFormat('d M Y, H:i')]) }}
                @break
            @case('returned')
                {{ __('Dikembalikan :date', ['date' => $loan->returned_at->translatedFormat('d M Y, H:i')]) }}
                @break
        @endswitch
    </div>
@endif
