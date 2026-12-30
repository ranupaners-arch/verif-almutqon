<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ganti password · Verif Al-Mutqon</title></head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem"><main style="max-width:38rem;margin:2rem auto;padding:1.5rem;background:white;border-radius:1rem">
<nav><a href="{{ route('staff.profile') }}">Profil staf</a> · <a href="{{ route('staff.dashboard') }}">Dashboard</a></nav><h1>Ubah kata sandi</h1>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post">@csrf<label>Password lama</label><br><input type="password" name="password_lama" required autocomplete="current-password"><br>
<label>Password baru (minimal 8 karakter, huruf dan angka)</label><br><input type="password" name="password_baru" required minlength="8" autocomplete="new-password"><br>
<label>Konfirmasi password baru</label><br><input type="password" name="password_konfirmasi" required minlength="8" autocomplete="new-password"><br><button>Simpan password baru</button></form>
<p>Password terakhir diubah: {{ $lastPassword ? \Illuminate\Support\Carbon::parse($lastPassword)->format('d M Y H:i') : 'Belum pernah' }}</p>
</main></body></html>