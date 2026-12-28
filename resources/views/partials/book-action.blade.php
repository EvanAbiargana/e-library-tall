@guest
    <flux:button size="sm" class="!h-auto min-h-8 !whitespace-normal py-1" :href="route('login')">{{ __('Login untuk meminjam') }}</flux:button>
@else
    @if (auth()->user()->role === 'user')
        @if (in_array($book->id, $myLoanBookIds, true))
            <flux:badge color="amber" class="justify-center text-center !whitespace-normal">{{ __('Diajukan / sedang dipinjam') }}</flux:badge>
        @elseif ($book->isAvailable())
            <form method="POST" action="{{ route('my-loans.store') }}">
                @csrf
                <input type="hidden" name="book_id" value="{{ $book->id }}">
                <flux:button size="sm" variant="primary" type="submit" class="w-full">{{ __('Pinjam') }}</flux:button>
            </form>
        @endif
    @endif
@endguest
