@if (! $item)
    <flux:callout icon="exclamation-triangle" variant="danger" class="max-w-xl">
        <flux:callout.text>{{ __('Kode eksemplar tidak ditemukan.') }}</flux:callout.text>
    </flux:callout>
@else
    <flux:card class="flex max-w-xl flex-col gap-3">
        <div>
            <flux:heading>{{ $item->book->title }}</flux:heading>
            <flux:text>
                {{ $item->code }} · {{ __('Kondisi') }}: {{ \App\Models\BookItem::conditionLabel($item->condition) }}
            </flux:text>
        </div>

        @if (! $loan)
            <flux:text>{{ __('Eksemplar ini tidak sedang dipinjam.') }}</flux:text>
        @else
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt class="text-zinc-500">{{ __('Anggota') }}</dt>
                <dd>{{ $loan->user->name }} ({{ $loan->user->email }})</dd>
                <dt class="text-zinc-500">{{ __('Batas') }}</dt>
                <dd>
                    {{ $loan->expires_at->translatedFormat('d M Y, H:i') }}
                    @if ($loan->isOverdue())
                        <flux:badge size="sm" color="red">{{ __('Terlambat :days hari', ['days' => $loan->daysLate()]) }}</flux:badge>
                    @endif
                </dd>
            </dl>

            @if ($loan->isBorrowed())
                <form method="POST" action="{{ route('manage.circulation.return', $loan) }}" class="flex items-end gap-2">
                    @csrf
                    <flux:select name="condition" label="{{ __('Kondisi saat dikembalikan') }}">
                        @foreach (\App\Models\BookItem::CONDITIONS as $condition)
                            <flux:select.option value="{{ $condition }}" :selected="$item->condition === $condition">
                                {{ \App\Models\BookItem::conditionLabel($condition) }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button type="submit" variant="primary">{{ __('Terima pengembalian') }}</flux:button>
                </form>

                <form method="POST" action="{{ route('manage.circulation.lost', $loan) }}"
                      onsubmit="return confirm(@js(__('Tandai eksemplar ini hilang? Anggota akan didenda biaya penggantian :amount.', ['amount' => \App\Models\BookBatch::formatRupiah(\App\Models\Loan::lostFine($item->load('batch')))])))">
                    @csrf
                    <flux:button type="submit" variant="danger" size="sm">{{ __('Tandai hilang') }}</flux:button>
                </form>
            @else
                <form method="POST" action="{{ route('manage.circulation.handover', $loan) }}" class="flex flex-col gap-2">
                    @csrf
                    <flux:text size="sm">{{ __('Lama pinjam :days hari dihitung sejak buku diserahkan.', ['days' => $loan->duration_days]) }}</flux:text>
                    <div>
                        <flux:button type="submit" variant="primary">{{ __('Serahkan ke anggota') }}</flux:button>
                    </div>
                </form>
            @endif
        @endif
    </flux:card>
@endif
