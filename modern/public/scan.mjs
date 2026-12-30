export function readCredential(raw) {
    let value = raw.trim();
    if (/^https?:\/\//i.test(value)) {
        const params = new URL(value).searchParams;
        value = params.get('token') || params.get('code') || '';
    }
    if (/^[a-f0-9]{64}$/i.test(value)) return ['token', value];
    if (/^[a-z0-9]{6}$/i.test(value)) return ['code', value];
    throw new Error('Invalid credential');
}

export function setupScanner(panel, form) {
    const status = panel.querySelector('[role=status]');
    const inputs = panel.querySelectorAll('input');
    if (!window.BarcodeDetector || !window.createImageBitmap) {
        status.textContent = 'Pemindai tidak tersedia di peramban ini. Masukkan kode secara manual.';
        return;
    }
    async function scan(event) {
        const file = event.target.files[0];
        if (!file) return;
        event.target.value = '';
        inputs.forEach(input => input.disabled = true);
        let bitmap;
        try {
            if (file.size > 12 * 1024 * 1024) {
                status.textContent = 'Ukuran gambar maksimal 12 MB.';
                return;
            }
            status.textContent = 'Membaca QR…';
            bitmap = await createImageBitmap(file);
            const detector = new BarcodeDetector({formats: ['qr_code']});
            const results = await detector.detect(bitmap);
            if (results.length !== 1) throw new Error('Expected one QR');
            const [key, value] = readCredential(results[0].rawValue);
            const target = new URL(form.action);
            target.search = new URLSearchParams([[key, value]]);
            window.location.assign(target.href);
        } catch {
            status.textContent = 'Gunakan foto jelas berisi satu QR atau masukkan kode secara manual.';
        } finally {
            bitmap?.close();
            inputs.forEach(input => input.disabled = false);
        }
    }
    inputs.forEach(input => {
        input.disabled = false;
        input.addEventListener('change', scan);
    });
    status.textContent = 'Gambar dibaca di perangkat Anda. Hanya kode atau token yang dikirim untuk verifikasi.';
}
