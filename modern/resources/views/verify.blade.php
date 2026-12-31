<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AL MUTQON - Validasi Dokumen Digital</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/favicon.png') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/portal.css') }}">
    <style>[hidden] { display: none !important; }</style>
</head>
<body>
@if (!$result['valid'] && $result['message'] === '')
<main class="beranda">
    <aside class="beranda__side">
        <a class="beranda__brand" href="{{ request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/').'/index.php' }}">
            <img src="{{ asset('assets/1.png') }}" alt="" class="beranda__logo">
            <span class="beranda__title">AL MUTQON ARABIC LEARNING<span class="beranda__sub">Sistem Validasi Dokumen Digital</span></span>
        </a>
        <footer class="beranda__foot">Al-Mutqon Validation System - Secure HMAC-SHA256</footer>
    </aside>
    <section class="beranda__main">
        <div class="landing">
            <div class="landing__nav" role="tablist" aria-label="Menu utama">
                <button type="button" id="btn-check" class="landing__tab tab-active" role="tab" aria-selected="true" aria-controls="section-check" onclick="switchTab('check')">Cek Dokumen</button>
                <button type="button" id="btn-scan" class="landing__tab" role="tab" aria-selected="false" aria-controls="scan" onclick="switchTab('scan')">Scan QR</button>
                <button type="button" id="btn-staff" class="landing__tab" role="tab" aria-selected="false" aria-controls="section-staff" onclick="switchTab('staff')">Portal Staff</button>
            </div>
            <section id="section-check" class="landing__panel" role="tabpanel" aria-labelledby="btn-check">
                <div class="landing__icon"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg></div>
                <h2>Validasi Dokumen</h2>
                <p>Periksa keaslian dokumen dengan memasukkan kode 6 digit yang tertera pada dokumen.</p>
                <form id="check" method="GET" action="{{ request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/').'/index.php' }}" class="stack">
                    <input id="code" type="text" name="code" placeholder="X X X X X X" maxlength="6" class="input code-input" required pattern="[A-Za-z0-9]{6}" oninput="this.value = this.value.replace(/[^a-zA-Z0-9]/g, '').toUpperCase()">
                    <button type="submit" class="btn btn-primary btn-block">Verifikasi Dokumen</button>
                </form>
            </section>
            <section id="scan" class="landing__panel hidden" role="tabpanel" aria-labelledby="btn-scan" hidden>
                <h2>Scan QR Code</h2>
                <p>Arahkan kamera ke QR Code pada dokumen AL MUTQON.</p>
                <div class="scan-frame">
                    <div class="scan-inner">
                        <video id="reader" aria-label="Pratinjau kamera untuk memindai QR" muted playsinline hidden></video>
                        <div id="qr-fallback" style="width:100%;min-width:0" data-qr-fallback hidden aria-label="Pratinjau kamera QR"></div>
                        <div id="scan-empty" class="scan-empty">
                            <span class="scan-empty__icon"><svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M7 2h10a2 2 0 012 2v15a2 2 0 01-2 2H7a2 2 0 01-2-2V4a2 2 0 012-2z"/><path d="M9 6h6v9.5H9z"/><path d="M9 20h6"/></svg></span>
                            <p class="scan-empty__title">Request Camera Permissions</p>
                            <button type="button" class="scan-empty__file" data-scan-start>Aktifkan kamera</button>
                            <label class="scan-empty__file" for="scan-file">Scan an Image File</label>
                            <input type="file" id="scan-file" accept="image/*" capture="environment" class="hidden" disabled>
                        </div>
                        <div class="scan-line"></div>
                    </div>
                </div>
                <button type="button" class="btn btn-outline" data-scan-stop hidden disabled>Hentikan kamera</button>
                <p id="scan-status" class="faint" style="font-size:13px;margin:14px 0" role="status">Kamera akan aktif setelah tombol diaktifkan.</p>
            </section>
            <section id="section-staff" class="landing__panel landing__panel--staff hidden" role="tabpanel" aria-labelledby="btn-staff" hidden>
                <div class="landing__icon"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg></div>
                <h2>Selamat Datang.</h2>
                <p>Login ke portal manajemen dan pengesahan dokumen.</p>
                @if ($errors->any())<div class="alert alert-err" role="alert">{{ $errors->first() }}</div>@endif
                <form method="POST" action="{{ request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/').'/staff.php' }}" class="stack">
                    @csrf
                    <div class="field"><label class="field__label" for="s-nip">ID Pengguna</label><input class="input" id="s-nip" type="text" name="nip" placeholder="Masukkan ID Anda" autocomplete="username" required></div>
                    <div class="field"><label class="field__label" for="s-pass">Kata Sandi</label><input class="input" id="s-pass" type="password" name="password" placeholder="Masukkan kata sandi Anda" autocomplete="current-password" required></div>
                    <button type="submit" class="btn btn-primary btn-block">Masuk ke Sistem</button>
                </form>
            </section>
        </div>
    </section>
</main>
<script src="{{ asset('assets/vendor/html5-qrcode.min.js') }}"></script>
<script type="module">
    import { setupScanner } from "{{ asset('scan.mjs') }}";
    const panel = document.getElementById('scan');
    const form = document.getElementById('check');
    const video = panel.querySelector('video');
    const empty = document.getElementById('scan-empty');
    setupScanner(panel, form, {Html5Qrcode: window.Html5Qrcode});
    const fallback = panel.querySelector('[data-qr-fallback]');
    const syncScanOverlay = () => {
        empty.hidden = !video.hidden || !fallback.hidden;
        panel.querySelector('.scan-frame').classList.toggle('scanning', empty.hidden);
    };
    const observer = new MutationObserver(syncScanOverlay);
    for (const target of [video, fallback]) observer.observe(target, {attributes: true, attributeFilter: ['hidden']});
    syncScanOverlay();
    function switchTab(name) {
        const panels = {check: document.getElementById('section-check'), scan: panel, staff: document.getElementById('section-staff')};
        if (name !== 'scan') panel.querySelector('[data-scan-stop]').click();
        for (const key of Object.keys(panels)) {
            const active = key === name;
            panels[key].hidden = !active;
            panels[key].classList.toggle('hidden', !active);
            document.getElementById('btn-' + key).classList.toggle('tab-active', active);
            document.getElementById('btn-' + key).setAttribute('aria-selected', active ? 'true' : 'false');
        }
        if (name === 'scan') syncScanOverlay();
    }
    window.switchTab = switchTab;
    if (location.hash === '#scan') switchTab('scan');
</script>
@elseif ($result['valid'])
<div class="verify-wrap">
    <div class="verify-sheet">
        <div class="verify-head">
            <img src="{{ asset('assets/1.png') }}" alt="Logo Al Mutqon" class="verify-head__logo">
            <h1 class="verify-head__title">Sertifikat Validasi Digital</h1>
            <span class="verify-head__org">AL MUTQON ARABIC LEARNING</span>
        </div>
        <div class="verify-body">
            <div class="verify-kicker"><div class="seal"><svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg></div>
                <h2>Dokumen Sah &amp; Terverifikasi</h2>
                <p>Keaslian dokumen ini dijamin melalui token kriptografi HMAC-SHA256 anti-pemalsuan yang divalidasi secara real-time terhadap catatan database terpusat AL MUTQON.</p>
            </div>
            <div class="verify-actions">
                @if ($result['download'])<a href="{{ $result['download'] }}" target="_blank" rel="noopener" class="btn btn-primary">Lihat / Unduh Surat Fisik Asli</a>
                @else<button class="btn" disabled>PDF tersedia lewat pindai QR pada dokumen</button>@endif
            </div>
            <div class="doc-grid">
                <div class="doc-cell"><p class="doc-cell__label">Kode Verifikasi</p><p class="doc-cell__value mono" style="letter-spacing:.14em">{{ $result['document']->verification_code }}</p></div>
                <div class="doc-cell"><p class="doc-cell__label">Tanggal Dokumen</p><p class="doc-cell__value">{{ date('d F Y', strtotime($result['document']->tanggal_dokumen)) }}</p></div>
                <div class="doc-cell"><p class="doc-cell__label">Nomor Surat</p><p class="doc-cell__value">{{ $result['document']->no_surat }}</p></div>
                <div class="doc-cell"><p class="doc-cell__label">Perihal</p><p class="doc-cell__value">{{ $result['document']->perihal }}</p></div>
                <div class="doc-cell"><p class="doc-cell__label">Penerima</p><p class="doc-cell__value">{{ $result['document']->penerima }}</p></div>
                <div class="doc-cell"><p class="doc-cell__label">Disahkan Secara Digital Oleh</p><p class="doc-cell__value">{{ $result['document']->penandatangan }} · {{ $result['document']->jabatan }}</p></div>
            </div>
            <div class="legal"><h4>Pernyataan Hukum</h4><p>Dokumen ini telah ditandatangani secara elektronik yang diterbitkan oleh AL MUTQON Arabic Learning sesuai dengan UU ITE No. 11 Tahun 2008. Informasi dokumen dapat dilihat menggunakan aplikasi pembaca PDF, dan pembuktian keasliannya dapat dilakukan melalui sistem validasi digital resmi AL MUTQON Arabic Learning.</p></div>
        </div>
        <div class="verify-back"><a class="verify-back__link" href="{{ request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/').'/index.php' }}">&larr; Kembali ke Beranda</a></div>
    </div>
</div>
@else
<div class="verify-wrap" style="align-items:center">
    <div class="verify-sheet" style="max-width:460px">
        <div class="verify-body textc" style="padding:40px 28px">
            <div class="seal" style="border-color:#ECC4C0;background:var(--err-soft);color:var(--err)"><svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M6 18L18 6M6 6l12 12"/></svg></div>
            <h2 style="font-size:21px">Dokumen Tidak Tervalidasi</h2>
            <p class="muted" style="font-size:13.5px;margin:10px 0 22px">{{ $result['message'] }}</p>
            <a href="{{ request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/').'/index.php' }}" class="btn btn-primary">Coba Lagi</a>
        </div>
    </div>
</div>
@endif
</body>
</html>