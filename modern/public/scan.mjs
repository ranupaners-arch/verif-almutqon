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
    const QrScanner = dependencies.Html5Qrcode ?? browser?.Html5Qrcode ?? globalThis.Html5Qrcode;
    const qrFormat = browser?.Html5QrcodeSupportedFormats?.QR_CODE;
    const qrOptions = qrFormat == null ? {verbose:false} : {verbose:false, formatsToSupport:[qrFormat]};
    const fallbackHost = panel.querySelector('[data-qr-fallback]');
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
    let fallbackScanner = null;
    let closing = Promise.resolve();

    const canDecode = typeof Detector === 'function' || typeof QrScanner === 'function';
    const canCamera = Boolean(video && startButton && stopButton && (
        (typeof Detector === 'function' && typeof media?.getUserMedia === 'function'
            && typeof requestFrame === 'function')
        || (typeof QrScanner === 'function' && fallbackHost)
    ));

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

        stopCamera(false);
        const epoch = generation;
        if (typeof Detector === 'function' && typeof makeBitmap === 'function') {
            let bitmap;
            try {
                status.textContent = 'Membaca QR di perangkat…';
                bitmap = await makeBitmap(file);
                const detector = new Detector({formats: ['qr_code']});
                const results = await detector.detect(bitmap);
                if (results.length !== 1) throw new Error('Expected one QR');
                if (!disposed && generation === epoch) submitCredential(results[0].rawValue);
            } catch {
                status.textContent = 'Gunakan foto jelas berisi satu QR atau masukkan kode manual.';
            } finally {
                bitmap?.close();
            }
            return;
        }

        if (typeof QrScanner !== 'function' || !doc?.createElement || !panel.appendChild) {
            status.textContent = 'Pemindai gambar tidak tersedia. Masukkan kode secara manual.';
            return;
        }
        let scanner;
        let host;
        try {
            status.textContent = 'Membaca QR di perangkat…';
            host = doc.createElement('div');
            host.id = 'qr-file-' + Math.random().toString(36).slice(2);
            host.style.cssText = 'position:fixed;left:-10000px;top:0;width:640px;visibility:hidden';
            panel.appendChild(host);
            scanner = new QrScanner(host.id, qrOptions);
            let raw;
            try {
                raw = await scanner.scanFile(file, false);
            } catch (error) {
                // Match the camera decoder's mirrored-frame retry for saved QR images.
                if (!makeBitmap || disposed || generation !== epoch) throw error;
                const image = await makeBitmap(file);
                const canvas = doc.createElement('canvas');
                try {
                    const scale = Math.min(1, 2048 / Math.max(image.width, image.height));
                    canvas.width = Math.max(1, Math.round(image.width * scale));
                    canvas.height = Math.max(1, Math.round(image.height * scale));
                    const ctx = canvas.getContext('2d');
                    ctx.translate(canvas.width, 0);
                    ctx.scale(-1, 1);
                    ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
                } finally { image.close(); }
                const png = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
                if (!png || disposed || generation !== epoch) return;
                raw = await scanner.scanFile(new File([png], 'qr.png', {type:'image/png'}), false);
            }
            if (!disposed && generation === epoch) submitCredential(raw);
        } catch {
            status.textContent = 'Gunakan foto jelas berisi satu QR atau masukkan kode manual.';
        } finally {
            if (scanner) {
                try { await scanner.clear(); } catch {}
            }
            host?.remove?.();
        }
    }

    async function startLibraryCamera(epoch) {
        let scanner;
        try {
            await closing;
            if (disposed || generation !== epoch) return;
            fallbackHost.hidden = false;
            scanner = new QrScanner(fallbackHost.id, qrOptions);
            fallbackScanner = scanner;
            await scanner.start(
                {facingMode: 'environment'},
                {fps: 5},
                raw => {
                    if (disposed || epoch !== generation) return;
                    try {
                        submitCredential(raw);
                    } catch {
                        status.textContent = 'QR tidak berisi kode verifikasi yang valid. Kamera tetap aktif.';
                    }
                },
                () => {}
            );
            // The library resolves start() before the preview's play() settles.
            // Don't remove a video that's still starting on a quick stop/tab change.
            const preview = fallbackHost.querySelector?.('video');
            if (preview && preview.readyState < 3) {
                await new Promise(resolve => {
                    const finish = () => {
                        preview.removeEventListener('playing', finish);
                        clearTimeout(timeout);
                        resolve();
                    };
                    const timeout = setTimeout(finish, 400);
                    preview.addEventListener('playing', finish);
                });
            }
            if (disposed || epoch !== generation) {
                try { await scanner.stop(); } catch {}
                try { await scanner.clear(); } catch {}
                if (fallbackScanner === scanner) fallbackScanner = null;
                return;
            }
            stopButton.disabled = false;
            stopButton.hidden = false;
            status.textContent = 'Kamera aktif. Arahkan ke QR dokumen.';
        } catch (error) {
            if (fallbackScanner === scanner) fallbackScanner = null;
            if (scanner) {
                try { await scanner.stop(); } catch {}
                try { await scanner.clear(); } catch {}
            }
            throw error;
        }
    }

    async function startCamera() {
        if (!canCamera || starting || stream || fallbackScanner || disposed) return;
        starting = true;
        const epoch = ++generation;
        startButton.disabled = true;
        stopButton.disabled = false;
        stopButton.hidden = false;
        status.textContent = 'Menunggu izin kamera…';
        try {
            if (typeof Detector !== 'function' && typeof QrScanner === 'function') {
                await startLibraryCamera(epoch);
                return;
            }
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
            if (!stream && !fallbackScanner && startButton && !disposed) startButton.disabled = !canCamera;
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
        if (fallbackScanner) {
            const scanner = fallbackScanner;
            fallbackScanner = null;
            if (!starting) {
                const tracks = fallbackHost.querySelector?.('video')?.srcObject?.getTracks() ?? [];
                try {
                    closing = Promise.resolve(scanner.stop()).catch(() => tracks.forEach(track => track.stop())).finally(async () => {
                        if (!fallbackScanner) try { await scanner.clear(); } catch {}
                    });
                } catch { tracks.forEach(track => track.stop()); }
            }
        }
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        if (fallbackHost) fallbackHost.hidden = true;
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
    const onStop = () => stopCamera();
    stopButton?.addEventListener('click', onStop);
    browser?.addEventListener?.('pagehide', onPageHide);
    doc?.addEventListener?.('visibilitychange', onVisibility);

    return () => {
        disposed = true;
        stopCamera(false);
        browser?.removeEventListener?.('pagehide', onPageHide);
        doc?.removeEventListener?.('visibilitychange', onVisibility);
        inputs.forEach(input => input.removeEventListener?.('change', scanFile));
        startButton?.removeEventListener?.('click', startCamera);
        stopButton?.removeEventListener?.('click', onStop);
    };
}
