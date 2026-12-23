// Scan barcode lewat kamera. Pemindai USB tetap bekerja seperti biasa (bertindak sebagai keyboard).
const KEY = 'scanLanjut';
let controls = null, panel = null, session = 0;

function stop() {
    session++;
    controls?.stop();
    panel?.remove();
    controls = panel = null;
}

async function start(button, skip = '') {
    stop();
    const current = session;
    const form = button.closest('form');
    const input = form?.querySelector(`[name="${button.dataset.scan}"]`);
    if (!input) return;

    panel = document.createElement('div');
    panel.className = 'my-2 max-w-sm space-y-2';
    panel.innerHTML = '<video class="w-full rounded-lg bg-black" muted playsinline></video>'
        + '<p class="text-sm" role="status">Arahkan kamera ke barcode…</p>'
        + '<button type="button" class="text-sm underline">Tutup kamera</button>';
    button.parentElement.after(panel);
    panel.querySelector('button').onclick = () => { sessionStorage.removeItem(KEY); stop(); };
    const status = panel.querySelector('p');

    try {
        if (!navigator.mediaDevices?.getUserMedia) throw new Error('insecure');
        const [{ BrowserMultiFormatReader }, { BarcodeFormat, DecodeHintType }] =
            await Promise.all([import('@zxing/browser'), import('@zxing/library')]);
        if (current !== session) return;

        const formats = button.dataset.scan === 'isbn'
            ? [BarcodeFormat.EAN_13] : [BarcodeFormat.QR_CODE, BarcodeFormat.CODE_128];
        const reader = new BrowserMultiFormatReader(new Map([[DecodeHintType.POSSIBLE_FORMATS, formats]]));

        const started = await reader.decodeFromConstraints(
            { video: { facingMode: 'environment' } },
            panel.querySelector('video'),
            (result) => {
                const code = result?.getText().trim();
                // "skip": kode yang baru dicatat, supaya tidak terkirim berulang
                if (!code || code === skip || current !== session) return;

                input.value = code;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                navigator.vibrate?.(100);
                stop();

                if (!button.hasAttribute('data-scan-submit')) return;
                const invalid = form.querySelector(':invalid');
                if (invalid) return invalid.focus();
                if (button.hasAttribute('data-scan-continue')) sessionStorage.setItem(KEY, code);
                form.requestSubmit();
            },
        );
        if (current !== session) return started.stop();
        controls = started;
    } catch (error) {
        if (current !== session) return;
        sessionStorage.removeItem(KEY);
        status.textContent = error.message === 'insecure'
            ? 'Kamera hanya bisa dipakai lewat HTTPS atau localhost.'
            : 'Kamera tidak bisa dibuka. Periksa izin kamera, atau ketik kodenya.';
    }
}

// Mode beruntun (stock opname): buka lagi kamera setelah halaman dimuat ulang
function resume() {
    const button = document.querySelector('[data-scan-continue]');
    const last = sessionStorage.getItem(KEY);
    if (button && last) start(button, last);
    else if (!button) sessionStorage.removeItem(KEY);
}

document.addEventListener('click', (e) => {
    const button = e.target.closest('[data-scan]');
    if (button) start(button);
});
document.addEventListener('livewire:navigating', stop);
window.addEventListener('pagehide', stop);
document.addEventListener('DOMContentLoaded', resume);
