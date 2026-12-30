<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Lupa password · Verif Al-Mutqon</title></head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem"><main style="max-width:34rem;margin:3rem auto;padding:1.5rem;background:white;border-radius:1rem">
<h1>Reset password staf</h1><p>Jika email aktif terdaftar, instruksi reset akan dikirim. Link reset berlaku 30 menit.</p>
@if($disabled)<p role="status">Layanan reset melalui email belum tersedia. Silakan hubungi administrator.</p>
@else
@if($sent)<p role="status">Jika email terdaftar, link reset sudah dikirim. Periksa inbox dan spam.</p>@endif
@if($error)<p role="alert">{{ $error }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post">@csrf<label for="email">Email terdaftar</label><br><input id="email" type="email" name="email" required autocomplete="email"><button>Kirim link reset</button></form>
@endif
<p><a href="{{ route('staff.login') }}">Kembali ke halaman masuk</a></p></main></body></html>