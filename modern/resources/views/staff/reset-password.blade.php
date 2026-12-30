<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title>Reset password · Verif Al-Mutqon</title></head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem"><main style="max-width:34rem;margin:3rem auto;padding:1.5rem;background:white;border-radius:1rem">
<h1>Buat password baru</h1>
@if($disabled)<p role="status">Layanan reset melalui email belum tersedia. Silakan hubungi administrator.</p>
@elseif(!$valid)<p role="alert">Token tidak valid, sudah dipakai, atau kedaluwarsa. Minta link baru.</p>
@else
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post">@csrf<input type="hidden" name="token" value="{{ $token }}"><label>Password baru</label><br><input type="password" name="password" required minlength="8" autocomplete="new-password"><br><label>Konfirmasi password baru</label><br><input type="password" name="konfirmasi_password" required minlength="8" autocomplete="new-password"><button>Simpan password</button></form>
@endif
<p><a href="{{ route('staff.login') }}">Kembali ke halaman masuk</a></p></main></body></html>