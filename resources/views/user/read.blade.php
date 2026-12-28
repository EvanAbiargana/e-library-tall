<x-layouts::app :title="$loan->book->title">
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">{{ $loan->book->title }}</flux:heading>
                <flux:text>{{ $loan->book->author }} {{ __('· akses sampai') }} {{ $loan->expires_at->translatedFormat('d M Y, H:i') }}</flux:text>
            </div>
            <flux:button icon="arrow-left" :href="route('my-loans.index')">{{ __('Kembali') }}</flux:button>
        </div>

        @if ($loan->book->file_type === 'pdf')
            <div id="reader" class="flex flex-col gap-3"
                 data-url="{{ route('read.stream', $loan) }}"
                 data-watermark="{{ auth()->user()->email }} · {{ now()->format('d/m/Y') }}">

                <div class="flex flex-wrap items-center justify-center gap-2 rounded-lg border border-zinc-200 p-2 dark:border-zinc-700">
                    <flux:button id="prev" size="sm" icon="chevron-left" title="Halaman sebelumnya" />
                    <span class="flex items-center gap-1 text-sm">
                        <input id="page-input" type="number" min="1" value="1"
                               class="w-14 rounded border border-zinc-300 bg-transparent px-1 py-1 text-center text-sm dark:border-zinc-700">
                        / <span id="page-count">–</span>
                    </span>
                    <flux:button id="next" size="sm" icon="chevron-right" title="Halaman berikutnya" />

                    <span class="mx-2 h-5 w-px bg-zinc-300 dark:bg-zinc-700"></span>

                    <flux:button id="zoom-out" size="sm" icon="minus" title="Perkecil" />
                    <span id="zoom-label" class="w-12 text-center text-sm">100%</span>
                    <flux:button id="zoom-in" size="sm" icon="plus" title="Perbesar" />
                    <flux:button id="fit" size="sm">{{ __('Lebar halaman') }}</flux:button>
                </div>

                <div id="stage" class="relative flex justify-center overflow-auto rounded-lg border border-zinc-200 bg-zinc-100 p-4 dark:border-zinc-700 dark:bg-zinc-900"
                     style="max-height: 78vh">
                    <canvas id="canvas" class="max-w-none shadow"></canvas>
                    <div id="status" class="absolute inset-0 flex items-center justify-center text-sm text-zinc-500">{{ __('Memuat buku…') }}</div>
                </div>
            </div>

            @push('styles')
                <style>
                    #reader { -webkit-user-select: none; user-select: none; }
                    #reader input { -webkit-user-select: text; user-select: text; }
                    #reader canvas { pointer-events: none; -webkit-user-drag: none; }
                    @media print {
                        #reader { display: none !important; }
                        body::before { content: 'Buku ini tidak dapat dicetak.'; display: block; padding: 2rem; font-size: 1.25rem; }
                    }
                </style>
            @endpush

            @push('scripts')
                <script type="module">
                    import * as pdfjsLib from 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.54/build/pdf.min.mjs';
                    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.54/build/pdf.worker.min.mjs';

                    const root = document.getElementById('reader');
                    const stage = document.getElementById('stage');
                    const canvas = document.getElementById('canvas');
                    const ctx = canvas.getContext('2d');
                    const statusEl = document.getElementById('status');
                    const pageInput = document.getElementById('page-input');
                    const pageCount = document.getElementById('page-count');
                    const zoomLabel = document.getElementById('zoom-label');
                    const watermark = root.dataset.watermark;

                    let pdfDoc = null;
                    let pageNum = 1;
                    let scale = 1;
                    let rendering = false;
                    let queued = false;

                    function drawWatermark() {
                        ctx.save();
                        ctx.globalAlpha = 0.2;
                        ctx.fillStyle = '#808080';
                        ctx.font = Math.round(canvas.width / 28) + 'px sans-serif';
                        ctx.rotate(-Math.PI / 6);
                        const stepX = canvas.width / 1.6;
                        const stepY = canvas.height / 5;
                        for (let y = 0; y < canvas.height * 1.6; y += stepY) {
                            for (let x = -canvas.width; x < canvas.width * 1.5; x += stepX) {
                                ctx.fillText(watermark, x, y);
                            }
                        }
                        ctx.restore();
                    }

                    async function render() {
                        if (rendering) { queued = true; return; }
                        rendering = true;

                        const page = await pdfDoc.getPage(pageNum);
                        const ratio = window.devicePixelRatio || 1;
                        const viewport = page.getViewport({ scale: scale * ratio });

                        canvas.width = Math.floor(viewport.width);
                        canvas.height = Math.floor(viewport.height);
                        canvas.style.width = Math.floor(viewport.width / ratio) + 'px';
                        canvas.style.height = Math.floor(viewport.height / ratio) + 'px';

                        await page.render({ canvasContext: ctx, viewport }).promise;
                        drawWatermark();

                        pageInput.value = pageNum;
                        zoomLabel.textContent = Math.round(scale * 100) + '%';
                        rendering = false;

                        if (queued) { queued = false; render(); }
                    }

                    function goTo(n) {
                        n = Math.min(Math.max(1, n), pdfDoc.numPages);
                        if (n === pageNum) { pageInput.value = pageNum; return; }
                        pageNum = n;
                        stage.scrollTop = 0;
                        render();
                    }

                    async function fitWidth() {
                        const page = await pdfDoc.getPage(pageNum);
                        const base = page.getViewport({ scale: 1 });
                        scale = Math.min(3, Math.max(0.5, (stage.clientWidth - 32) / base.width));
                        render();
                    }

                    function zoom(delta) {
                        scale = Math.min(3, Math.max(0.5, +(scale + delta).toFixed(2)));
                        render();
                    }

                    document.getElementById('prev').addEventListener('click', () => goTo(pageNum - 1));
                    document.getElementById('next').addEventListener('click', () => goTo(pageNum + 1));
                    document.getElementById('zoom-in').addEventListener('click', () => zoom(0.25));
                    document.getElementById('zoom-out').addEventListener('click', () => zoom(-0.25));
                    document.getElementById('fit').addEventListener('click', fitWidth);
                    pageInput.addEventListener('change', () => goTo(parseInt(pageInput.value, 10) || 1));

                    document.addEventListener('keydown', (e) => {
                        const key = e.key.toLowerCase();

                        if ((e.ctrlKey || e.metaKey) && ['p', 's'].includes(key)) {
                            e.preventDefault();
                            return;
                        }
                        if (document.activeElement && document.activeElement.tagName === 'INPUT') return;

                        if (['arrowright', 'pagedown'].includes(key)) goTo(pageNum + 1);
                        if (['arrowleft', 'pageup'].includes(key)) goTo(pageNum - 1);
                    });

                    root.addEventListener('contextmenu', (e) => e.preventDefault());
                    root.addEventListener('dragstart', (e) => e.preventDefault());

                    try {
                        pdfDoc = await pdfjsLib.getDocument({ url: root.dataset.url }).promise;
                        pageCount.textContent = pdfDoc.numPages;
                        pageInput.max = pdfDoc.numPages;
                        statusEl.remove();
                        await fitWidth();
                    } catch (error) {
                        console.error(error);
                        statusEl.textContent = 'Gagal memuat buku. Pastikan akses pinjaman masih aktif.';
                    }
                </script>
            @endpush
        @elseif ($loan->book->file_type === 'epub')
            <div id="epub-reader" class="flex flex-col gap-3"
                 data-url="{{ route('read.stream', $loan) }}"
                 data-watermark="{{ auth()->user()->email }} · {{ now()->format('d/m/Y') }}">

                <div class="flex flex-wrap items-center justify-center gap-2 rounded-lg border border-zinc-200 p-2 dark:border-zinc-700">
                    <flux:button id="epub-prev" size="sm" icon="chevron-left" title="Halaman sebelumnya" />
                    <span id="epub-progress" class="w-28 text-center text-sm text-zinc-500">–</span>
                    <flux:button id="epub-next" size="sm" icon="chevron-right" title="Halaman berikutnya" />

                    <span class="mx-2 h-5 w-px bg-zinc-300 dark:bg-zinc-700"></span>

                    <flux:button id="epub-font-down" size="sm" icon="minus" title="Perkecil huruf" />
                    <span id="epub-font-label" class="w-12 text-center text-sm">100%</span>
                    <flux:button id="epub-font-up" size="sm" icon="plus" title="Perbesar huruf" />
                </div>

                <div class="relative overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700" style="height: 78vh">
                    <div id="epub-viewer" class="h-full w-full"></div>
                    <div id="epub-watermark" class="pointer-events-none absolute inset-0"></div>
                    <div id="epub-status" class="absolute inset-0 flex items-center justify-center bg-white text-sm text-zinc-500">{{ __('Memuat buku…') }}</div>
                </div>
            </div>

            @push('styles')
                <style>
                    #epub-reader { -webkit-user-select: none; user-select: none; }
                    @media print {
                        #epub-reader { display: none !important; }
                        body::before { content: 'Buku ini tidak dapat dicetak.'; display: block; padding: 2rem; font-size: 1.25rem; }
                    }
                </style>
            @endpush

            @push('scripts')
                <script src="https://cdn.jsdelivr.net/npm/jszip@3.10.1/dist/jszip.min.js"></script>
                <script src="https://cdn.jsdelivr.net/npm/epubjs@0.3.93/dist/epub.min.js"></script>
                <script>
                    (async () => {
                        const root = document.getElementById('epub-reader');
                        const statusEl = document.getElementById('epub-status');
                        const progressEl = document.getElementById('epub-progress');
                        const fontLabel = document.getElementById('epub-font-label');
                        const blockedKeys = ['p', 's'];
                        let fontSize = 100;

                        // Watermark: ubin teks miring yang menutupi halaman, tidak bisa diklik
                        (() => {
                            const tile = document.createElement('canvas');
                            tile.width = 420;
                            tile.height = 260;
                            const c = tile.getContext('2d');
                            c.globalAlpha = 0.18;
                            c.fillStyle = '#808080';
                            c.font = '16px sans-serif';
                            c.translate(20, 200);
                            c.rotate(-Math.PI / 8);
                            c.fillText(root.dataset.watermark, 0, 0);
                            document.getElementById('epub-watermark').style.backgroundImage = 'url(' + tile.toDataURL() + ')';
                        })();

                        try {
                            // ePub dimuat sebagai ArrayBuffer lewat fetch supaya tidak dianggap folder hasil ekstrak
                            const response = await fetch(root.dataset.url, { credentials: 'same-origin' });
                            if (! response.ok) throw new Error('HTTP ' + response.status);

                            const book = ePub(await response.arrayBuffer());
                            const rendition = book.renderTo('epub-viewer', {
                                width: '100%',
                                height: '100%',
                                flow: 'paginated',
                                spread: 'none',
                                allowScriptedContent: false,
                            });

                            // Pembatasan ringan di dalam iframe isi buku (bukan DRM)
                            rendition.hooks.content.register((contents) => {
                                const doc = contents.document;
                                ['contextmenu', 'dragstart', 'copy', 'cut'].forEach((name) => {
                                    doc.addEventListener(name, (e) => e.preventDefault());
                                });
                                doc.addEventListener('keydown', (e) => {
                                    if ((e.ctrlKey || e.metaKey) && blockedKeys.includes(e.key.toLowerCase())) e.preventDefault();
                                });
                                contents.addStylesheetRules({
                                    body: { '-webkit-user-select': 'none', 'user-select': 'none' },
                                    img: { 'max-width': '100%' },
                                });
                            });

                            const prev = () => rendition.prev();
                            const next = () => rendition.next();

                            document.getElementById('epub-prev').addEventListener('click', prev);
                            document.getElementById('epub-next').addEventListener('click', next);

                            const changeFont = (delta) => {
                                fontSize = Math.min(200, Math.max(70, fontSize + delta));
                                rendition.themes.fontSize(fontSize + '%');
                                fontLabel.textContent = fontSize + '%';
                            };
                            document.getElementById('epub-font-up').addEventListener('click', () => changeFont(10));
                            document.getElementById('epub-font-down').addEventListener('click', () => changeFont(-10));

                            const onKey = (e) => {
                                const key = e.key.toLowerCase();
                                if ((e.ctrlKey || e.metaKey) && blockedKeys.includes(key)) { e.preventDefault(); return; }
                                if (key === 'arrowright' || key === 'pagedown') next();
                                if (key === 'arrowleft' || key === 'pageup') prev();
                            };
                            document.addEventListener('keydown', onKey);
                            rendition.on('keydown', onKey);

                            root.addEventListener('contextmenu', (e) => e.preventDefault());
                            root.addEventListener('dragstart', (e) => e.preventDefault());

                            let hasLocations = false;
                            rendition.on('relocated', (location) => {
                                if (hasLocations) {
                                    const pct = book.locations.percentageFromCfi(location.start.cfi);
                                    progressEl.textContent = Math.round(pct * 100) + '%';
                                } else {
                                    progressEl.textContent = '…';
                                }
                            });

                            await rendition.display();
                            statusEl.remove();

                            // Persentase bacaan dihitung di latar belakang; kalau gagal, bacaan tetap jalan
                            book.ready
                                .then(() => book.locations.generate(1600))
                                .then(() => { hasLocations = true; })
                                .catch(() => { progressEl.textContent = ''; });
                        } catch (error) {
                            console.error(error);
                            statusEl.textContent = 'Gagal memuat buku. Pastikan akses pinjaman masih aktif.';
                        }
                    })();
                </script>
            @endpush
        @else
            <flux:callout icon="information-circle" variant="secondary">
                <flux:callout.text>Format file buku ini belum didukung pembaca di halaman ini.</flux:callout.text>
            </flux:callout>
        @endif
    </div>
</x-layouts::app>