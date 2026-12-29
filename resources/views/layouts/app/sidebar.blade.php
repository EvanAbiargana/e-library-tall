<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />

                {{-- Tombol sembunyikan sidebar (desktop) --}}
                <div class="hidden lg:block">
                    <flux:button variant="ghost" size="sm" icon="chevron-double-left" data-sidebar-toggle :aria-label="__('Sembunyikan sidebar')" :title="__('Sembunyikan sidebar')" />
                </div>
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    @if (auth()->user()->isAdmin() || auth()->user()->isPetugas())
                        <flux:sidebar.item icon="banknotes" :href="route('manage.loans.index')" :current="request()->routeIs('manage.loans.*')">{{ __('Peminjaman') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="arrows-right-left" :href="route('manage.circulation.index')" :current="request()->routeIs('manage.circulation.*')">
                            {{ __('Sirkulasi') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="book-open" :href="route('manage.visits.index')" :current="request()->routeIs('manage.visits.*')">
                            {{ __('Buku Tamu') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="clipboard-document-check" :href="route('manage.opname.index')" :current="request()->routeIs('manage.opname.*')">
                            {{ __('Stock opname') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="currency-dollar" :href="route('manage.fines.index')" :current="request()->routeIs('manage.fines.*')">
                            {{ __('Denda') }}
                        </flux:sidebar.item>
                    @endif
                    @if (auth()->user()->isAdmin() || auth()->user()->isPetugas())
                        <flux:sidebar.item icon="chart-bar" :href="route('manage.analytics.index')" :current="request()->routeIs('manage.analytics.*')">
                            {{ __('Analitik') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="document-chart-bar" :href="route('manage.reports.index')" :current="request()->routeIs('manage.reports.*')">
                            {{ __('Laporan') }}
                        </flux:sidebar.item>
                    @endif
                    @if (auth()->user()->isAdmin())
                        <flux:sidebar.item icon="users" :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')">
                            {{ __('User') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="tag" :href="route('admin.categories.index')" :current="request()->routeIs('admin.categories.*')">{{ __('Kategori') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="book-open" :href="route('admin.books.index')" :current="request()->routeIs('admin.books.*')">
                            {{ __('Buku') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="archive-box" :href="route('admin.batches.index')" :current="request()->routeIs('admin.batches.*')">
                            {{ __('Batch Pembelian') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="arrow-up-tray" :href="route('admin.import.create')" :current="request()->routeIs('admin.import.*')">
                            {{ __('Impor Data') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="cog-6-tooth" :href="route('admin.settings.edit')" :current="request()->routeIs('admin.settings.*')">
                            {{ __('Pengaturan') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="clipboard-document-list" :href="route('admin.activity-logs.index')" :current="request()->routeIs('admin.activity-logs.*')">
                            {{ __('Log Aktivitas') }}
                        </flux:sidebar.item>
                    @endif
                    @if (auth()->user()->role === 'user')
                        <flux:sidebar.item icon="book-open" :href="route('home')">{{ __('Katalog') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="bookmark" :href="route('my-loans.index')" :current="request()->routeIs('my-loans.*', 'read.*')">
                            {{ __('Pinjaman Saya') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="identification" :href="route('my-card')">{{ __('Kartu Anggota') }}</flux:sidebar.item>
                        @php($unreadNotifications = auth()->user()->unreadNotifications()->count())
                        <flux:sidebar.item icon="bell" :href="route('notifications.index')" :current="request()->routeIs('notifications.*')" :badge="$unreadNotifications ?: null" badge-color="amber">
                            {{ __('Notifikasi') }}
                        </flux:sidebar.item>
                    @endif
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
            </flux:sidebar.nav>
            <div class="hidden px-2 lg:block">
                <x-language-switcher />
            </div>
            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        {{-- Tombol tampilkan sidebar, hanya muncul saat sidebar disembunyikan --}}
        <div class="tombol-tampilkan-sidebar">
            <flux:button variant="outline" size="sm" icon="bars-3" data-sidebar-toggle :aria-label="__('Tampilkan sidebar')" :title="__('Tampilkan sidebar')" />
        </div>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />
            <x-language-switcher />
            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @if (auth()->user()?->isAdmin() || auth()->user()?->isPetugas())
            @include('partials.back-to-top')
        @endif

        @fluxScripts
        <script>
            // 1. Tabel DataTables diperbarui otomatis tiap 5 detik
            if (!window.autoRefreshTabel) {
                window.autoRefreshTabel = setInterval(() => {
                    if (document.hidden) return; // tab tidak sedang dibuka: lewati
                    Object.values(window.LaravelDataTables || {}).forEach((tabel) => {
                        try {
                            if (document.contains(tabel.table().node())) {
                                tabel.ajax.reload(null, false); // false = tetap di halaman yang sedang dibuka
                            }
                        } catch (e) {}
                    });
                }, 5000);
            }

            // 2. Halaman yang ditandai data-auto-reload dimuat ulang tiap 30 detik (opsional, untuk Dashboard)
            if (!window.autoReloadHalaman) {
                window.autoReloadHalaman = setInterval(() => {
                    if (!document.hidden && document.querySelector('[data-auto-reload]')) {
                        location.reload();
                    }
                }, 30000);
            }
        </script>

        @stack('scripts')
    </body>
</html>
