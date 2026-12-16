<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <header class="border-b border-zinc-200 dark:border-zinc-700">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
                <a href="{{ route('home') }}" class="font-semibold">{{ config('app.name') }}</a>

                <nav class="flex items-center gap-2">
                    <x-language-switcher />
                    @auth
                        @if (auth()->user()->role === 'user')
                            <flux:button size="sm" :href="route('my-loans.index')">{{ __('Pinjaman Saya') }}</flux:button>
                        @else
                            <flux:button size="sm" :href="route('dashboard')">{{ __('Dashboard') }}</flux:button>
                        @endif

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <flux:button size="sm" type="submit">{{ __('Log out') }}</flux:button>
                        </form>
                    @else
                        <flux:button size="sm" :href="route('login')">{{ __('Login') }}</flux:button>
                        @if (Route::has('register'))
                            <flux:button size="sm" variant="primary" :href="route('register')">{{ __('Daftar') }}</flux:button>
                        @endif
                    @endauth
                </nav>
            </div>
        </header>

        <main class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-8">
            <div>
                <flux:heading size="xl" level="1">{{ __('Katalog Buku') }}</flux:heading>
                <flux:text>{{ __('Maksimal 3 pinjaman aktif. Durasi pinjam ditentukan petugas saat pengajuan disetujui.') }}</flux:text>
            </div>

            @include('partials.flash')

            <form method="GET" action="{{ route('home') }}" class="flex flex-wrap items-end gap-2">
                <div class="w-full sm:w-72">
                    <flux:input name="search" placeholder="{{ __('Cari judul atau penulis') }}" :value="request('search')" icon="magnifying-glass" />
                </div>
                <div class="w-full sm:w-56">
                    <flux:select name="category_id">
                        <flux:select.option value="">{{ __('Semua kategori') }}</flux:select.option>
                        @foreach ($categories as $category)
                            <flux:select.option value="{{ $category->id }}" :selected="(int) request('category_id') === $category->id">
                                {{ $category->name }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:button type="submit" variant="primary">{{ __('Cari') }}</flux:button>
                @if (request()->hasAny(['search', 'category_id']))
                    <flux:button :href="route('home')">{{ __('Reset') }}</flux:button>
                @endif
            </form>

            @if ($books->isEmpty())
                <flux:text>{{ __('Buku tidak ditemukan.') }}</flux:text>
            @else
                <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
                    @foreach ($books as $book)
                        <flux:card class="flex flex-col gap-3">
                            @if ($book->cover)
                                <img src="{{ asset('storage/'.$book->cover) }}" alt="Cover {{ $book->title }}"
                                     class="aspect-[3/4] w-full rounded-lg object-cover">
                            @else
                                <div class="flex aspect-[3/4] w-full items-center justify-center rounded-lg bg-zinc-100 dark:bg-zinc-700">
                                    <flux:icon.book-open class="size-10 text-zinc-400" />
                                </div>
                            @endif

                            <div class="flex flex-1 flex-col gap-1">
                                <flux:heading class="line-clamp-2">{{ $book->title }}</flux:heading>
                                <flux:text size="sm">{{ $book->author }}</flux:text>
                                <div class="flex items-center gap-2">
                                    <flux:badge size="sm">{{ $book->category->name }}</flux:badge>
                                    <flux:badge size="sm" color="zinc">{{ \App\Models\Book::typeLabel($book->type) }}</flux:badge>
                                    @if ($book->year)
                                        <flux:text size="sm">{{ $book->year }}</flux:text>
                                    @endif
                                </div>
                                @php($available = $book->availableCount())
                                @if (! $book->hasPhysical())
                                    <flux:badge size="sm" color="green">{{ __('Digital, selalu tersedia') }}</flux:badge>
                                @elseif ($book->usable_items_count === 0)
                                    <flux:badge size="sm" color="zinc">{{ __('Belum ada eksemplar') }}</flux:badge>
                                @else
                                    <flux:badge size="sm" :color="$available > 0 ? 'green' : 'red'">
                                        {{ __('Tersedia :available dari :total', ['available' => $available, 'total' => $book->usable_items_count]) }}
                                    </flux:badge>
                                @endif
                            </div>

                            @guest
                                <flux:button size="sm" :href="route('login')">{{ __('Login untuk meminjam') }}</flux:button>
                            @else
                                @if (auth()->user()->role === 'user')
                                    @if (in_array($book->id, $myLoanBookIds, true))
                                        <flux:badge color="amber" class="justify-center">{{ __('Diajukan / sedang dipinjam') }}</flux:badge>
                                    @elseif ($book->isAvailable())
                                        <form method="POST" action="{{ route('my-loans.store') }}">
                                            @csrf
                                            <input type="hidden" name="book_id" value="{{ $book->id }}">
                                            <flux:button size="sm" variant="primary" type="submit" class="w-full">{{ __('Pinjam') }}</flux:button>
                                        </form>
                                    @endif
                                @endif
                            @endguest
                        </flux:card>
                    @endforeach
                </div>

                {{ $books->links() }}
            @endif
        </main>

        @fluxScripts
    </body>
</html>