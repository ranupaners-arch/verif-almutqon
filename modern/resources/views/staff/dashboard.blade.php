<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Portal staf · Verif Al-Mutqon</title>
</head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem">
<main style="max-width:32rem;margin:5vh auto;padding:1.5rem;background:white;border-radius:1rem">
    <a href="{{ route('verify') }}">Verifikasi publik</a>
    <h1>Dashboard staf</h1>
    <p>{{ $staff->nama_lengkap }} · {{ $staff->jabatan }}</p>
    <dl>
        <dt>Dokumen saya</dt><dd>{{ $stats->personal }}</dd>
        <dt>Seluruh dokumen lembaga</dt><dd>{{ $stats->total }}</dd>
        <dt>Seluruh invoice lembaga</dt><dd>{{ $stats->invoices }}</dd>
    </dl>
    <form method="post" action="{{ route('staff.login') }}">
        @csrf
        <button name="action" value="logout">Keluar</button>
    </form>
</main>
</body>
</html>
