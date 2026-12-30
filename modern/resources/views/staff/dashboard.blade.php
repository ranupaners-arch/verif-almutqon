<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Portal staf · Verif Al-Mutqon</title>
</head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem">
<main style="max-width:32rem;margin:5vh auto;padding:1.5rem;background:white;border-radius:1rem">
    <a href="{{ route('verify') }}">Verifikasi publik</a> · <a href="{{ route('staff.invoices') }}">Data invoice</a> · <a href="{{ route('staff.number-recap') }}">Rekap nomor</a> · <a href="{{ route('staff.profile') }}">Profil</a> @if(in_array($staff->role,['admin','direktur'],true)) · <a href="{{ route('staff.audit') }}">Jejak audit</a> · <a href="{{ route('staff.manage') }}">Manajemen staf</a>@endif
    <h1>Dashboard staf</h1>
    <p>{{ $staff->nama_lengkap }} · {{ $staff->jabatan }}</p>
    <dl>
        <dt>Dokumen saya</dt><dd>{{ $stats->personal }}</dd>
        <dt>Seluruh dokumen lembaga</dt><dd>{{ $stats->total }}</dd>
        <dt>Seluruh invoice lembaga</dt><dd>{{ $stats->invoices }}</dd>
    </dl>
    
    @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <section aria-labelledby="create-document-title">
        <h2 id="create-document-title">Buat dokumen baru</h2>
        <form method="post" action="{{ route('staff.documents.manage') }}">
            @csrf<input type="hidden" name="action" value="create_document">
            <p><label for="no_surat">Nomor surat</label><br><input id="no_surat" name="no_surat" value="{{ old('no_surat') }}" maxlength="255" required></p>
            <p><label for="perihal">Perihal</label><br><input id="perihal" name="perihal" value="{{ old('perihal') }}" maxlength="255" required></p>
            <p><label for="penerima">Penerima</label><br><input id="penerima" name="penerima" value="{{ old('penerima') }}" maxlength="255" required></p>
            <p><label for="tanggal_dokumen">Tanggal dokumen</label><br><input id="tanggal_dokumen" type="date" name="tanggal_dokumen" value="{{ old('tanggal_dokumen') }}" required></p>
            <p><label for="jabatan_ttd">Jabatan penandatangan</label><br><input id="jabatan_ttd" name="jabatan_ttd" value="{{ old('jabatan_ttd',$staff->jabatan) }}" maxlength="255" required></p>
            <button type="submit">Buat kode verifikasi</button>
        </form>
    </section>
    <section aria-labelledby="documents-title">
        <h2 id="documents-title">Riwayat dokumen</h2>
        <form method="get" action="{{ route('staff.dashboard') }}">
            <label for="document-search">Cari nomor, perihal, atau penerima</label>
            <input id="document-search" name="q" value="{{ $q }}">
            <label for="document-status">Status</label>
            <select id="document-status" name="status"><option value="">Semua</option><option value="active" @selected($status==='active')>Aktif</option><option value="revoked" @selected($status==='revoked')>Dicabut</option></select>
            <button type="submit">Cari</button>
        </form>
        @forelse($documents as $document)
            <article style="border-top:1px solid #dce4dc;padding:1rem 0">
                <h3>{{ $document->no_surat }}</h3>
                <p>{{ $document->perihal }} · {{ $document->penerima }} · {{ $document->tanggal_dokumen }}</p>
                <p>Kode {{ $document->verification_code }} · {{ $document->status }} · {{ $document->pdf_path ? 'PDF terlampir' : 'Menunggu PDF' }} · {{ $document->staff_name ?? '—' }}</p>
                <p><a href="{{ route('verify',['token'=>$document->token]) }}" target="_blank" rel="noopener">Lihat verifikasi</a></p>
                @if(in_array($staff->role,['admin','direktur'],true)||(int)$document->staff_id===(int)$staff->id)
                <form method="post" action="{{ route('staff.documents.manage') }}" enctype="multipart/form-data">
                    @csrf<input type="hidden" name="action" value="upload_pdf"><input type="hidden" name="doc_id" value="{{ $document->id }}">
                    <label for="file-{{ $document->id }}">PDF (maksimal 10 MB)</label>
                    <input id="file-{{ $document->id }}" type="file" name="file_surat" accept="application/pdf,.pdf" required>
                    <button type="submit">Unggah PDF</button>
                </form>
                @endif
                @if(in_array($staff->role,['admin','direktur'],true))
                <form method="post" action="{{ route('staff.documents.manage') }}">
                    @csrf<input type="hidden" name="doc_id" value="{{ $document->id }}">
                    <button name="action" value="{{ $document->status==='active'?'revoke_document':'restore_document' }}">{{ $document->status==='active'?'Cabut':'Aktifkan kembali' }}</button>
                    <button name="action" value="delete_document">Hapus</button>
                </form>
                @endif
            </article>
        @empty<p>Belum ada dokumen yang cocok.</p>@endforelse
        {{ $documents->links() }}
    </section>
    <form method="post" action="{{ route('staff.login') }}">
        @csrf
        <button name="action" value="logout">Keluar</button>
    </form>
</main>
</body>
</html>
