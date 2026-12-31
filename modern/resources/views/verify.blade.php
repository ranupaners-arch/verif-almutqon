<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verifikasi Al-Mutqon</title></head>
<body style="font-family:system-ui;background:#f5f7f5;color:#17251d;margin:0;padding:24px"><main style="max-width:640px;margin:4vh auto;background:white;padding:24px;border:1px solid #dce4dc;border-radius:10px">
<p style="color:#166534;font-weight:700">AL MUTQON · VERIF PILOT</p><h1>Validasi Dokumen</h1>
<form id="check" method="get" action="{{ request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/').'/index.php' }}"><label for="code">Kode verifikasi 6 karakter</label><br><input id="code" name="code" maxlength="6" required pattern="[A-Za-z0-9]{6}"><button>Periksa</button></form>
<section id="scan">
    <h2>Pindai QR</h2>
    <p>Aktifkan kamera untuk pemindaian langsung, atau gunakan foto QR. Pemrosesan gambar berlangsung di perangkat.</p>
    <div class="scan-controls">
        <button type="button" data-scan-start>Aktifkan kamera</button>
        <button type="button" data-scan-stop hidden disabled>Hentikan kamera</button>
    </div>
    <video aria-label="Pratinjau kamera untuk memindai QR" muted playsinline hidden></video>
    <p><label>Ambil foto QR <input type="file" accept="image/*" capture="environment" disabled></label></p>
    <p><label>Pilih gambar QR <input type="file" accept="image/*" disabled></label></p>
    <p role="status">Pemindaian kamera dimulai setelah tombol diaktifkan.</p>
</section>
<script type="module">
    import { setupScanner } from "{{ asset('scan.mjs') }}";
    setupScanner(document.getElementById('scan'), document.getElementById('check'));
</script>
@if($result['message']!=='')<p role="alert">{{ $result['message'] }}</p>@endif
@if($result['valid'])<h2>Dokumen Sah &amp; Terverifikasi</h2><dl>
@foreach(['no_surat'=>'Nomor dokumen','perihal'=>'Perihal','penerima'=>'Penerima','tanggal_dokumen'=>'Tanggal dokumen','penandatangan'=>'Penandatangan','jabatan'=>'Jabatan','verification_code'=>'Kode verifikasi'] as $key=>$label)
<dt>{{ $label }}</dt><dd>{{ $result['document']->{$key} }}</dd>
@endforeach</dl>@if($result['download'])<a href="{{ $result['download'] }}">Unduh PDF</a>@else<p>Untuk PDF, pindai QR pada dokumen asli.</p>@endif @endif
<p><a id="staff" href="{{ request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/').'/staff.php' }}">Masuk sebagai staf</a></p></main></body></html>
