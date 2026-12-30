<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Profil staf · Verif Al-Mutqon</title></head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem"><main style="max-width:48rem;margin:2rem auto;padding:1.5rem;background:white;border-radius:1rem">
<nav><a href="{{ route('staff.dashboard') }}">Dashboard staf</a> · <a href="{{ route('staff.invoices') }}">Invoice</a></nav><h1>Profil staf</h1>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<p><strong>{{ $staff->nama_lengkap }}</strong> · {{ $staff->jabatan }} · {{ $staff->role }}</p>
@if($staff->avatar)<img src="{{ asset($staff->avatar) }}" alt="Avatar staf" width="88" height="88" style="object-fit:cover;border-radius:50%">@endif
<p>NIP: {{ $staff->nip }} · Email: {{ $staff->email }}</p>
<form method="post" action="{{ route('staff.avatar') }}" enctype="multipart/form-data">@csrf<label for="avatar">Avatar JPG, PNG, WebP · maksimal 1 MB</label><br><input id="avatar" type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" required><button>Simpan avatar</button></form>
<form method="post" style="margin-top:1rem">@csrf<input type="hidden" name="action" value="save_name"><label for="nama_lengkap">Nama lengkap</label><br><input id="nama_lengkap" name="nama_lengkap" value="{{ $staff->nama_lengkap }}" maxlength="255" required><button>Simpan nama</button></form>
<form method="post" style="margin-top:1rem">@csrf<input type="hidden" name="action" value="save_email"><label for="email_baru">Email baru</label><br><input id="email_baru" name="email_baru" type="email" value="{{ $staff->email }}" maxlength="255" required><label for="password_lama">Password saat ini</label><br><input id="password_lama" name="password_lama" type="password" required><button>Simpan email</button></form>
<p>Password terakhir diubah: {{ $lastPassword ? \Illuminate\Support\Carbon::parse($lastPassword)->format('d M Y H:i') : 'Belum pernah' }}</p>
<a href="{{ route('staff.password') }}">Ganti password</a> · <a href="{{ route('staff.recovery') }}">Lupa password</a>
<form method="post" action="{{ route('staff.login') }}" style="margin-top:1rem">@csrf<button name="action" value="logout">Keluar</button></form>
</main></body></html>
