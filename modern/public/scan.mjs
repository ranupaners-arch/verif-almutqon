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

export function setupScanner(panel, form, dependencies = {}) {
    const status = panel.querySelector('[role=status]');
    const video = panel.querySelector('video');
    const startButton = panel.querySelector('[data-scan-start]');
    const stopButton = panel.querySelector('[data-scan-stop]');
    const inputs = panel.querySelectorAll('input[type="file"]');
    const browser = dependencies.window ?? globalThis.window;
    const doc = dependencies.document ?? globalThis.document;
    const Detector = dependencies.BarcodeDetector ?? browser?.BarcodeDetector ?? globalThis.BarcodeDetector;
    const makeBitmap = dependencies.createImageBitmap ?? browser?.createImageBitmap?.bind(browser) ?? globalThis.createImageBitmap;
    const media = dependencies.mediaDevices ?? browser?.navigator?.mediaDevices ?? globalThis.navigator?.mediaDevices;
    const requestFrame = dependencies.requestAnimationFrame ?? browser?.requestAnimationFrame?.bind(browser);
    const cancelFrame = dependencies.cancelAnimationFrame ?? browser?.cancelAnimationFrame?.bind(browser);
    const navigate = dependencies.navigate ?? (url => browser.location.assign(url));
    let stream = null;
    let frameId = null;
    let starting = false;
    let disposed = false;
    let generation = 0;

    const canDecode = typeof Detector === 'function';
    const canCamera = canDecode && typeof media?.getUserMedia === 'function'
        && video && startButton && stopButton && typeof requestFrame === 'function';

    if (startButton) startButton.disabled = !canCamera;
    if (stopButton) {
        stopButton.disabled = true;
        stopButton.hidden = true;
    }
    inputs.forEach(input => {
        input.disabled = !canDecode;
        input.addEventListener('change', scanFile);
    });

    if (!canDecode) {
        status.textContent = 'Pemindai tidak tersedia di peramban ini. Masukkan kode secara manual.';
    } else if (!canCamera) {
        status.textContent = 'Kamera tidak tersedia. Pilih gambar QR atau masukkan kode secara manual.';
    } else {
        status.textContent = 'Pilih “Aktifkan kamera” untuk meminta izin kamera. Pemindaian berlangsung di perangkat ini.';
    }

    async function scanFile(event) {
        const input = event.currentTarget ?? event.target;
        const file = input?.files?.[0];
        if (!file) return;
        input.value = '';
        if (file.size > 12 * 1024 * 1024) {
            status.textContent = 'Ukuran gambar maksimal 12 MB.';
            return;
        }
        if (!canDecode || typeof makeBitmap !== 'function') {
            status.textContent = 'Pemindai gambar tidak tersedia. Masukkan kode secara manual.';
            return;
        }

        stopCamera(false);
        let bitmap;
        try {
            status.textContent = 'Membaca QR di perangkat…';
            bitmap = await makeBitmap(file);
            const detector = new Detector({formats: ['qr_code']});
            const results = await detector.detect(bitmap);
            if (results.length !== 1) throw new Error('Expected one QR');
            submitCredential(results[0].rawValue);
        } catch {
            status.textContent = 'Gunakan foto jelas berisi satu QR atau masukkan kode secara manual.';
        } finally {
            bitmap?.close();
        }
    }

    async function startCamera() {
        if (!canCamera || starting || stream || disposed) return;
        starting = true;
        const epoch = ++generation;
        startButton.disabled = true;
        status.textContent = 'Menunggu izin kamera…';
        try {
            const opened = await media.getUserMedia({
                audio: false,
                video: {facingMode: {ideal: 'environment'}},
            });
            if (disposed || epoch !== generation) {
                opened.getTracks().forEach(track => track.stop());
                return;
            }
            stream = opened;
            video.srcObject = stream;
            video.hidden = false;
            video.muted = true;
            video.playsInline = true;
            await video.play();
            if (disposed || epoch !== generation || !stream) {
                opened.getTracks().forEach(track => track.stop());
                return;
            }
            const detector = new Detector({formats: ['qr_code']});
            stopButton.disabled = false;
            stopButton.hidden = false;
            status.textContent = 'Kamera aktif. Arahkan ke QR dokumen.';
            await scanFrame(detector);
        } catch {
            stopCamera(false);
            status.textContent = 'Kamera gagal dibuka atau izin ditolak. Pilih foto QR atau masukkan kode manual.';
        } finally {
            starting = false;
            if (!stream && startButton && !disposed) startButton.disabled = !canCamera;
        }
    }

    async function scanFrame(detector) {
        if (!stream || disposed) return;
        try {
            const results = await detector.detect(video);
            if (!stream || disposed) return;
            if (results.length > 0) {
                if (results.length !== 1) throw new Error('Expected one QR');
                submitCredential(results[0].rawValue);
                return;
            }
            frameId = requestFrame(() => {
                frameId = null;
                void scanFrame(detector);
            });
        } catch {
            stopCamera(false);
            status.textContent = 'Pemindaian berhenti karena galat. Coba foto QR atau masukkan kode manual.';
        }
    }

    function submitCredential(raw) {
        const [key, value] = readCredential(raw);
        stopCamera(false);
        status.textContent = 'QR ditemukan. Membuka hasil verifikasi…';
        const target = new URL(form.action, dependencies.baseUrl ?? 'http://localhost');
        target.search = '';
        target.searchParams.set(key, value);
        navigate(target.href);
    }

    function stopCamera(updateStatus = true) {
        generation++;
        if (frameId !== null && typeof cancelFrame === 'function') cancelFrame(frameId);
        frameId = null;
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        if (video) {
            video.pause?.();
            video.srcObject = null;
            video.hidden = true;
        }
        if (startButton) startButton.disabled = !canCamera || disposed;
        if (stopButton) {
            stopButton.disabled = true;
            stopButton.hidden = true;
        }
        if (updateStatus && !disposed) status.textContent = 'Kamera dihentikan. Anda dapat mengaktifkannya kembali atau memakai foto/manual.';
    }

    const onPageHide = () => stopCamera(false);
    const onVisibility = () => {
        if (doc?.hidden) stopCamera(false);
    };
    startButton?.addEventListener('click', startCamera);
    stopButton?.addEventListener('click', () => stopCamera());
    browser?.addEventListener?.('pagehide', onPageHide);
    doc?.addEventListener?.('visibilitychange', onVisibility);

    return () => {
        disposed = true;
        stopCamera(false);
        browser?.removeEventListener?.('pagehide', onPageHide);
        doc?.removeEventListener?.('visibilitychange', onVisibility);
        inputs.forEach(input => input.removeEventListener?.('change', scanFile));
        startButton?.removeEventListener?.('click', startCamera);
    };
}
