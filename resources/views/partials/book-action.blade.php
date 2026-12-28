@guest
    <flux:button size="sm" class="!h-auto min-h-8 !whitespace-normal py-1" :href="route('login')">{{ __('Login untuk meminjam') }}</flux:button>
@else
    @if (auth()->user()->role === 'user')
        @php($mine = $myLoanFormats[$book->id] ?? [])
        <div class="flex w-full flex-col gap-1">
            @foreach (['fisik' => __('Pinjam buku'), 'digital' => __('Baca online')] as $format => $label)
                @if (in_array($format, $mine, true))
                    <flux:badge color="amber" class="justify-center text-center !whitespace-normal">{{ $label }}: {{ __('Diajukan / sedang dipinjam') }}</flux:badge>
                @elseif ($book->canBorrow($format) && ! \App\Models\Reservation::blocks($book, $format, auth()->id()))
                    <form method="POST" action="{{ route('my-loans.store') }}">
                        @csrf
                        <input type="hidden" name="book_id" value="{{ $book->id }}">
                        <input type="hidden" name="format" value="{{ $format }}">
                        <flux:button size="sm" :variant="$format === 'fisik' ? 'primary' : 'filled'" type="submit" class="w-full">{{ $label }}</flux:button>
                    </form>
                @elseif ($format === 'digital' ? $book->hasDigital() : $book->hasPhysical())
                    @if ($book->reservations->where('format', $format)->contains('user_id', auth()->id()))
                        <flux:badge class="justify-center text-center !whitespace-normal">{{ $label }}: {{ __('Dalam antrean') }}</flux:badge>
                    @else
                        <form method="POST" action="{{ route('reservations.store') }}">
                            @csrf
                            <input type="hidden" name="book_id" value="{{ $book->id }}">
                            <input type="hidden" name="format" value="{{ $format }}">
                            <flux:button size="sm" type="submit" class="w-full">{{ $format === 'fisik' ? __('Antre buku fisik') : __('Antre baca online') }}</flux:button>
                        </form>
                    @endif
                @endif
            @endforeach
        </div>
    @endif
@endguest
