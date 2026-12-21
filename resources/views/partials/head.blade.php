<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
<script>
    // Sembunyikan / tampilkan sidebar, pilihan disimpan di browser
    if (!window.sidebarSiap) {
        window.sidebarSiap = true;

        const terapkan = () => document.documentElement.classList.toggle(
            'sidebar-tersembunyi', localStorage.getItem('sidebarTersembunyi') === '1'
        );

        terapkan();
        document.addEventListener('livewire:navigated', terapkan); // setelah wire:navigate

        document.addEventListener('click', (e) => {
            if (!e.target.closest('[data-sidebar-toggle]')) return;
            const sembunyi = !document.documentElement.classList.contains('sidebar-tersembunyi');
            localStorage.setItem('sidebarTersembunyi', sembunyi ? '1' : '0');
            terapkan();
            window.dispatchEvent(new Event('resize')); // supaya tabel/grafik menyesuaikan lebar
        });
    }
</script>
@stack('styles')