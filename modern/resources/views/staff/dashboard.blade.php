<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard - AL MUTQON</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">

<style>
    .copy-row { min-width: 0; flex-wrap: wrap; }
    .copy-row code, .kv__value { min-width: 0; overflow-wrap: anywhere; word-break: break-word; }
    .staff-file-input {
        position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
        overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0;
    }
    .staff-file-input:focus-visible + .staff-file-label {
        outline: 3px solid var(--gold, #f59e0b); outline-offset: 3px;
    }
    #qr-code-container { min-width: 0; max-width: 100%; overflow: hidden; }
    #qr-code-container svg, #qr-code-container canvas { max-width: 100%; height: auto; }
    @media (max-width: 480px) {
        .qr-download { max-width: 100%; box-sizing: border-box; white-space: normal; }
    }
</style>

<style>
@media (max-width: 480px) {
    .dashboard-page .table-wrap {
        box-sizing: border-box;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        margin-left: 0;
        margin-right: 0;
        overflow-x: auto;
    }
}
</style>
</head>
<body>
@include('staff._legacy-navigation', ['active' => 'dashboard'])

<header class="masthead">
    <div class="masthead__inner">
        <button type="button" class="nav-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="appSidebar" aria-label="Buka menu navigasi">
            <span class="material-symbols-rounded" aria-hidden="true">menu</span>
        </button>
        <h1 class="masthead__title">Dashboard</h1>
    </div>
</header>

<main class="page page--wide dashboard-page">
    <div class="grid4 u-mb-24">
        <div class="stat"><span class="stat__icon stat__icon--green material-symbols-rounded" aria-hidden="true">article</span><span class="stat__body"><span class="stat__value">{{ (int) ($stats->total ?? 0) }}</span><span class="stat__label">Total Dokumen</span></span></div>
        <div class="stat"><span class="stat__icon stat__icon--amber material-symbols-rounded" aria-hidden="true">receipt_long</span><span class="stat__body"><span class="stat__value">{{ (int) ($stats->invoices ?? 0) }}</span><span class="stat__label">Invoice / Struk</span></span></div>
        <div class="stat"><span class="stat__icon material-symbols-rounded" aria-hidden="true">person</span><span class="stat__body"><span class="stat__value">{{ (int) ($stats->personal ?? 0) }}</span><span class="stat__label">Dokumen Anda</span></span></div>
        <div class="stat"><span class="stat__icon stat__icon--teal material-symbols-rounded" aria-hidden="true">format_list_numbered</span><span class="stat__body"><span class="stat__value">#{{ str_pad((string) ($stats->last_num ?? 0), 3, '0', STR_PAD_LEFT) }}</span><span class="stat__label">Nomor Urut Terakhir</span></span></div>
    </div>

    @if(session('success'))<div class="alert alert-ok" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-err" role="alert">{{ $errors->first() }}</div>@endif

    @if(in_array($staff->role, ['admin', 'direktur'], true))
        <section class="ops-grid u-mb-24" aria-label="Ringkasan operasional">
            <div class="panel ops-panel"><div class="ops-panel__icon material-symbols-rounded" aria-hidden="true">upload_file</div><div><p class="ops-panel__label">Perlu PDF</p><p class="ops-panel__value">{{ (int) ($operational->missing_pdf ?? 0) }}</p><p class="ops-panel__note">Dokumen aktif belum memiliki lampiran</p></div></div>
            <div class="panel ops-panel"><div class="ops-panel__icon ops-panel__icon--warn material-symbols-rounded" aria-hidden="true">gpp_maybe</div><div><p class="ops-panel__label">Dokumen Dicabut</p><p class="ops-panel__value">{{ (int) ($operational->revoked ?? 0) }}</p><p class="ops-panel__note">Tinjau alasan dan tindak lanjutnya</p></div></div>
            <div class="panel ops-panel"><div class="ops-panel__icon ops-panel__icon--slate material-symbols-rounded" aria-hidden="true">today</div><div><p class="ops-panel__label">Aktivitas Hari Ini</p><p class="ops-panel__value">{{ (int) ($operational->today ?? 0) }}</p><p class="ops-panel__note">Dokumen dan invoice yang baru dibuat</p></div></div>
            <a class="panel ops-panel ops-panel--link" href="{{ route('staff.audit') }}"><div class="ops-panel__icon ops-panel__icon--dark material-symbols-rounded" aria-hidden="true">history</div><div><p class="ops-panel__label">Jejak Audit</p><p class="ops-panel__value ops-panel__value--link">Lihat aktivitas</p><p class="ops-panel__note">Perubahan dokumen dan akun</p></div></a>
        </section>
    @endif

    @if($staff->role === 'direktur')
        <section class="panel u-mb-24" aria-labelledby="staff-summary-title">
            <div class="panel__hd"><div><h2 class="panel__title" id="staff-summary-title">Ringkasan Produktivitas Staf</h2><p class="faint u-font-12-5 u-mt-3">Enam akun aktif dengan aktivitas dokumen terbanyak.</p></div><a class="btn btn-soft btn-sm" href="{{ route('staff.manage') }}">Kelola Staff</a></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Staff</th><th>Dokumen</th><th>Invoice</th><th>Aktivitas Terakhir</th></tr></thead>
                <tbody>
                @forelse($staffSummary as $summary)
                    <tr><td><strong>{{ $summary->nama_lengkap }}</strong><br><span class="faint u-font-12">{{ $summary->jabatan }}</span></td><td>{{ (int) $summary->document_count }}</td><td>{{ (int) $summary->invoice_count }}</td><td>{{ $summary->last_document_at ? \Illuminate\Support\Carbon::parse($summary->last_document_at)->format('d M Y, H:i') : 'Belum ada' }}</td></tr>
                @empty
                    <tr><td colspan="4">Belum ada aktivitas staf.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
    @endif

    @if($createdDocument)
        @php($verifyUrl = route('verify', ['token' => $createdDocument->token]))
        <section class="panel u-mb-24" aria-labelledby="created-qr-title">
            <div class="panel__hd"><h2 class="panel__title" id="created-qr-title">Dokumen berhasil dibuat</h2><span class="badge badge-ok">Token &amp; QR dibuat</span></div>
            <div class="panel__bd grid2">
                <div class="stack"><div class="kv"><p class="kv__label">Kode Verifikasi 6 Digit</p><p class="kv__value">{{ $createdDocument->verification_code }}</p></div><div><p class="kv__label">Link Verifikasi</p><div class="copy-row"><code>{{ $verifyUrl }}</code><button type="button" class="btn btn-soft btn-sm" data-copy="{{ $verifyUrl }}">Copy</button></div></div></div>
                <div class="panel" style="text-align:center"><p class="kv__label">QR Code Verifikasi</p><div id="qr-code-container" style="display:flex;justify-content:center"></div><button class="btn btn-primary btn-block qr-download" type="button" style="margin-top:14px" onclick="downloadCreatedQR()">Download QR (HD PNG)</button></div>
            </div>
        </section>
        <script src="{{ asset('assets/vendor/qr-code-styling.js') }}"></script>
        <script>
            const createdVerifyUrl = @json($verifyUrl);
            const createdQrCode = @json($createdDocument->verification_code);
            const qrPreview = new QRCodeStyling({width:220,height:220,type:"svg",data:createdVerifyUrl,image:@json(asset('assets/1.png')),margin:8,qrOptions:{errorCorrectionLevel:"H"},dotsOptions:{color:"#000000",type:"rounded"},backgroundOptions:{color:"#ffffff"},imageOptions:{crossOrigin:"anonymous",margin:4,imageSize:0.24},cornersSquareOptions:{color:"#000000",type:"extra-rounded"},cornersDotOptions:{color:"#000000",type:"dot"}});
            qrPreview.append(document.getElementById("qr-code-container"));
            function downloadCreatedQR() {
                new QRCodeStyling({width:1000,height:1000,type:"canvas",data:createdVerifyUrl,image:@json(asset('assets/1.png')),margin:32,qrOptions:{errorCorrectionLevel:"H"},dotsOptions:{color:"#000000",type:"rounded"},backgroundOptions:{color:"#ffffff"},imageOptions:{crossOrigin:"anonymous",margin:12,imageSize:0.24},cornersSquareOptions:{color:"#000000",type:"extra-rounded"},cornersDotOptions:{color:"#000000",type:"dot"}}).download({name:"QR-ALMUTQON-"+createdQrCode+"-HD",extension:"png"});
            }
        </script>
    @endif

    <div class="dash-grid">
        <section class="panel panel--edge panel--sticky" aria-labelledby="create-document-title">
            <div class="panel__hd"><h2 class="panel__title" id="create-document-title">Buat Dokumen Baru</h2></div>
            <div class="panel__bd">
                <p class="faint" style="font-size:12.5px;margin-bottom:18px">Generate QR Code &amp; token terlebih dahulu. File PDF dapat diupload menyusul.</p>
                <form method="post" action="{{ route('staff.documents.manage') }}" class="stack">
                    @csrf
                    <input type="hidden" name="action" value="create_document">
                    <div class="field"><label class="field__label" for="no_surat">Nomor Surat</label><input class="input" id="no_surat" name="no_surat" value="{{ old('no_surat') }}" maxlength="255" required></div>
                    <div class="field"><label class="field__label" for="perihal">Perihal</label><input class="input" id="perihal" name="perihal" value="{{ old('perihal') }}" maxlength="255" required></div>
                    <div class="field"><label class="field__label" for="penerima">Penerima</label><input class="input" id="penerima" name="penerima" value="{{ old('penerima') }}" maxlength="255" required></div>
                    <div class="field"><label class="field__label" for="tanggal_dokumen">Tanggal Dokumen</label><input class="input" id="tanggal_dokumen" type="date" name="tanggal_dokumen" value="{{ old('tanggal_dokumen') }}" required></div>
                    <div class="field"><label class="field__label" for="jabatan_ttd">Jabatan Penandatangan</label><input class="input" id="jabatan_ttd" name="jabatan_ttd" value="{{ old('jabatan_ttd', $staff->jabatan) }}" maxlength="255" required></div>
                    <button class="btn btn-primary btn-block" type="submit">Buat kode verifikasi</button>
                </form>
            </div>
        </section>

        <section class="panel" aria-labelledby="documents-title">
            <div class="panel__hd">
                <h2 class="panel__title" id="documents-title">Riwayat Dokumen</h2>
                <span class="badge badge-forest">{{ $documents->total() }} dokumen</span>
            </div>
            <div class="panel__bd">
                <div class="row" style="justify-content:space-between;gap:10px;margin-bottom:14px;align-items:center">
                    <nav class="filter-tabs" aria-label="Filter status dokumen">
                        <a class="filter-tab {{ $status === '' ? 'active' : '' }}" href="{{ route('staff.dashboard', array_filter(['q' => $q])) }}">Semua</a>
                        <a class="filter-tab {{ $status === 'active' ? 'active' : '' }}" href="{{ route('staff.dashboard', array_filter(['q' => $q, 'status' => 'active'])) }}">Aktif</a>
                        <a class="filter-tab {{ $status === 'revoked' ? 'active' : '' }}" href="{{ route('staff.dashboard', array_filter(['q' => $q, 'status' => 'revoked'])) }}">Dicabut</a>
                    </nav>
                    <form method="get" action="{{ route('staff.dashboard') }}" class="row u-gap-6" role="search">
                        <input type="hidden" name="status" value="{{ $status }}">
                        <input type="search" class="input search-input" name="q" value="{{ $q }}" placeholder="Cari nomor / perihal / penerima..." autocomplete="off">
                        <button class="btn btn-light btn-sm" type="submit">Cari</button>
                    </form>
                </div>

                @forelse($documents as $document)
                    <article class="doc {{ $document->status !== 'active' ? 'is-off' : '' }}">
                        <div class="doc__top">
                            <div style="min-width:0">
                                <div class="doc__meta">
                                    @if($document->nomor_urut === null)<span class="badge badge-muted">Invoice</span>@else<span class="badge badge-forest mono">#{{ str_pad((string) $document->nomor_urut, 3, '0', STR_PAD_LEFT) }}</span>@endif
                                    <span class="mono" style="color:var(--gold);font-weight:700;font-size:12.5px">{{ $document->verification_code }}</span>
                                    @if($document->pdf_path)<span class="badge badge-ok">PDF Terlampir</span>@else<span class="badge badge-muted">Menunggu PDF</span>@endif
                                    @if($document->status !== 'active')<span class="badge badge-err">Dicabut</span>@endif
                                </div>
                                <h3 class="doc__title">{{ $document->no_surat }}</h3>
                                <p class="doc__sub">{{ $document->perihal }}</p>
                            </div>
                            <div class="row u-gap-6">
                                <a href="{{ route('verify', ['token' => $document->token]) }}" target="_blank" rel="noopener" class="btn btn-soft btn-sm">Lihat</a>
                                @if(in_array($staff->role, ['admin', 'direktur'], true) || (int) $document->staff_id === (int) $staff->id)
                                    <form method="post" action="{{ route('staff.documents.manage') }}" enctype="multipart/form-data">
                                        @csrf<input type="hidden" name="action" value="upload_pdf"><input type="hidden" name="doc_id" value="{{ $document->id }}">
                                        <input class="staff-file-input" id="file-{{ $document->id }}" type="file" name="file_surat" accept="application/pdf,.pdf" required onchange="this.form.requestSubmit()">
                                        <label class="btn btn-primary btn-sm staff-file-label" for="file-{{ $document->id }}">Upload PDF</label>
                                    </form>
                                @endif
                                @if(in_array($staff->role, ['admin', 'direktur'], true))
                                    <form method="post" action="{{ route('staff.documents.manage') }}" class="row u-gap-6" onsubmit="return confirm('Yakin ingin mencabut, mengaktifkan kembali, atau menghapus dokumen ini?')">
                                        @csrf<input type="hidden" name="doc_id" value="{{ $document->id }}">
                                        <button class="btn {{ $document->status === 'active' ? 'btn-warn' : 'btn-soft' }} btn-sm" name="action" value="{{ $document->status === 'active' ? 'revoke_document' : 'restore_document' }}" type="submit">{{ $document->status === 'active' ? 'Revoke' : 'Aktifkan' }}</button>
                                        <button class="btn btn-danger btn-sm" name="action" value="delete_document" type="submit">Hapus</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        <div class="doc__foot">
                            <span><strong>{{ $document->penerima }}</strong></span>
                            <span>{{ \Illuminate\Support\Carbon::parse($document->tanggal_dokumen)->format('d M Y') }}</span>
                            @if($document->staff_name)<span class="mono badge badge-muted" style="margin-left:auto">Oleh: {{ $document->staff_name }}</span>@endif
                        </div>
                    </article>
                @empty
                    <div class="textc u-py-48"><p class="faint">Belum ada dokumen yang cocok.</p></div>
                @endforelse
                {{ $documents->links() }}
            </div>
        </section>
    </div>
</main>

<script src="{{ asset('assets/nav.js') }}"></script>

<script>
document.addEventListener('click', async function (event) {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    event.preventDefault();

    const value = button.getAttribute('data-copy') || '';
    const label = button.textContent;
    let copied = false;

    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
            copied = true;
        }
    } catch (_) {}

    if (!copied) {
        const field = document.createElement('textarea');
        field.value = value;
        field.readOnly = true;
        field.setAttribute('aria-label', 'Tautan verifikasi untuk disalin');
        field.style.position = 'fixed';
        field.style.left = '-10000px';
        field.style.top = '0';
        document.body.appendChild(field);
        field.focus();
        field.select();
        try {
            copied = document.execCommand('copy');
        } catch (_) {}
        if (copied) field.remove();
    }

    button.textContent = copied ? 'Tersalin' : 'Tautan dipilih — salin manual';
    button.setAttribute('aria-live', 'polite');
    window.setTimeout(() => { button.textContent = label; }, 2500);
});
</script>

</body>
</html>
