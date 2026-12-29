<button type="button" data-back-to-top aria-label="{{ __('Kembali ke atas') }}" title="{{ __('Kembali ke atas') }}"
    class="fixed bottom-6 right-6 z-50 hidden size-11 cursor-pointer items-center justify-center rounded-full bg-zinc-800 text-white shadow-lg hover:bg-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200 print:!hidden">
    <flux:icon.arrow-up class="size-5" />
</button>
<script>
    // Dipasang sekali saja: wire:navigate mengganti isi halaman tanpa memuat ulang skrip global
    if (! window.backToTopReady) {
        window.backToTopReady = true;

        const toggle = () => {
            const show = window.scrollY > 300;
            document.querySelectorAll('[data-back-to-top]').forEach((button) => {
                button.classList.toggle('hidden', ! show);
                button.classList.toggle('flex', show);
            });
        };

        document.addEventListener('click', (event) => {
            if (! event.target.closest('[data-back-to-top]')) return;

            const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' });
        });
        window.addEventListener('scroll', toggle, { passive: true });
        document.addEventListener('livewire:navigated', toggle);
        toggle();
    }
</script>
