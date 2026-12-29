<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <header class="border-b border-zinc-200 dark:border-zinc-700">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-3">
                <a href="{{ route('home') }}" class="font-semibold">{{ config('app.name') }}</a>

                <nav class="flex flex-wrap items-center gap-2">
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
                <div class="w-full sm:w-56">
                    <flux:select name="ddc_class">
                        <flux:select.option value="">{{ __('Semua klasifikasi') }}</flux:select.option>
                        @foreach (['000 Karya umum', '100 Filsafat', '200 Agama', '300 Ilmu sosial', '400 Bahasa', '500 Sains', '600 Teknologi', '700 Seni', '800 Sastra', '900 Sejarah dan geografi'] as $i => $class)
                            <flux:select.option value="{{ $i }}" :selected="request('ddc_class') === (string) $i">{{ __($class) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:checkbox name="available" value="1" :label="__('Tersedia sekarang')" :checked="request()->boolean('available')" />
                <flux:button type="submit" variant="primary">{{ __('Cari') }}</flux:button>
                @if (request()->hasAny(['search', 'category_id', 'ddc_class', 'available']))
                    <flux:button :href="route('home')">{{ __('Reset') }}</flux:button>
                @endif
            </form>

            @if ($books->isEmpty())
                <flux:text>{{ __('Buku tidak ditemukan.') }}</flux:text>
            @else
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
                    @foreach ($books as $book)
                        <flux:card class="flex min-w-0 flex-row items-start gap-3 !p-3 sm:flex-col sm:items-stretch sm:!p-6">
                            @if ($book->cover)
                                <img src="{{ asset('storage/'.$book->cover) }}" alt="Cover {{ $book->title }}"
                                     class="aspect-[3/4] w-24 shrink-0 rounded-lg object-cover sm:w-full">
                            @else
                                <div class="flex aspect-[3/4] w-24 shrink-0 items-center sm:w-full justify-center rounded-lg bg-zinc-100 dark:bg-zinc-700">
                                    <flux:icon.book-open class="size-10 text-zinc-400" />
                                </div>
                            @endif

                            {{-- HP: di samping cover. Layar lebih besar: di bawah cover --}}
                            <div class="flex min-w-0 flex-1 flex-col gap-3">
                                <div class="flex flex-1 flex-col gap-1">
                                    <flux:heading class="line-clamp-2">{{ $book->title }}</flux:heading>
                                    <flux:text size="sm">{{ $book->author }}</flux:text>
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <flux:badge size="sm">{{ $book->category->name }}</flux:badge>
                                        <flux:badge size="sm" color="zinc">{{ \App\Models\Book::typeLabel($book->type) }}</flux:badge>
                                        @if ($book->year)
                                            <flux:text size="sm">{{ $book->year }}</flux:text>
                                        @endif
                                    </div>
                                    @php($available = $book->availableCount())
                                    @if (! $book->hasPhysical())
                                        <flux:badge size="sm" color="green" class="self-start !whitespace-normal sm:self-auto">{{ __('Digital, selalu tersedia') }}</flux:badge>
                                    @elseif ($book->usable_items_count === 0)
                                        <flux:badge size="sm" color="zinc" class="self-start sm:self-auto">{{ __('Belum ada eksemplar') }}</flux:badge>
                                    @else
                                        <flux:badge size="sm" :color="$available > 0 ? 'green' : 'red'" class="self-start sm:self-auto">
                                            {{ __('Tersedia :available dari :total', ['available' => $available, 'total' => $book->usable_items_count]) }}
                                        </flux:badge>
                                    @endif
                                </div>

                                <flux:modal.trigger :name="'buku-'.$book->id">
                                    <flux:button size="sm" icon="information-circle">{{ __('Detail') }}</flux:button>
                                </flux:modal.trigger>

                                @include('partials.book-action')
                            </div>
                        </flux:card>
                    @endforeach
                </div>

                {{-- Modal di luar grid supaya tidak memakan tempat kartu --}}
                @foreach ($books as $book)
                    @include('partials.book-detail')
                @endforeach

                {{ $books->links() }}
            @endif
        </main>

        @fluxScripts
@include('partials.back-to-top')
    </body>
</html>