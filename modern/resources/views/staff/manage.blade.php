<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Manajemen staf · Verif Al-Mutqon</title></head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem">
<main style="max-width:68rem;margin:2rem auto;padding:1.5rem;background:white;border-radius:1rem">
<nav><a href="{{ route('staff.dashboard') }}">Dashboard staf</a> · <a href="{{ route('staff.audit') }}">Jejak audit</a></nav><h1>Manajemen staf</h1>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<section><h2>Tambah staf</h2><form method="post" action="{{ route('staff.manage.action') }}">@csrf<input type="hidden" name="action" value="add">
<p><label>NIP / ID pengguna <input name="nip" maxlength="100" required></label></p>
<p><label>Nama lengkap <input name="nama_lengkap" maxlength="255" required></label></p>
<p><label>Jabatan <input name="jabatan" maxlength="255" required></label></p>
<p><label>Email <input type="email" name="email" maxlength="255" required></label></p>
<p><label>Peran <select name="role"><option value="staff">Staf</option><option value="admin">Admin</option>@if($actor->role==='direktur')<option value="direktur">Direktur</option>@endif</select></label></p>
<p><label>Kata sandi awal <input type="password" name="password" minlength="8" required></label> <small>Minimal 8 karakter, memuat huruf dan angka.</small></p><button>Tambah staf</button></form></section>
<section><h2>Daftar staf · {{ $staffList->count() }} akun</h2>
@forelse($staffList as $staff)
<article style="border-top:1px solid #dce4dc;padding:1rem 0"><h3>{{ $staff->nama_lengkap }} · {{ $staff->role }} · {{ $staff->is_active?'Aktif':'Nonaktif' }}</h3><p>{{ $staff->nip }} · {{ $staff->jabatan }} · {{ $staff->email }}</p>
@if($actor->role==='direktur'||$staff->role!=='direktur')
<form method="post" action="{{ route('staff.manage.action') }}">@csrf<input type="hidden" name="action" value="edit"><input type="hidden" name="staff_id" value="{{ $staff->id }}">
<p><label>Nama <input name="nama_lengkap" value="{{ $staff->nama_lengkap }}" maxlength="255" required></label></p><p><label>Jabatan <input name="jabatan" value="{{ $staff->jabatan }}" maxlength="255" required></label></p><p><label>Email <input type="email" name="email" value="{{ $staff->email }}" maxlength="255" required></label></p>
@if($actor->role==='direktur')<p><label>Peran <select name="role">@foreach(['staff','admin','direktur'] as $role)<option value="{{ $role }}" @selected($staff->role===$role)>{{ ucfirst($role) }}</option>@endforeach</select></label></p>@endif<button>Simpan perubahan</button></form>
@endif
@if($actor->role==='direktur')
<form method="post" action="{{ route('staff.manage.action') }}">@csrf<input type="hidden" name="staff_id" value="{{ $staff->id }}">
<button name="action" value="toggle_status" @disabled((int)$staff->id===(int)$actor->id)>{{ $staff->is_active?'Nonaktifkan':'Aktifkan' }}</button>
<label>Reset kata sandi <input type="password" name="new_password" minlength="8" required></label><button name="action" value="reset_password">Reset</button>
</form>
@endif
</article>
@empty<p>Belum ada akun staf.</p>@endforelse
</section>
<form method="post" action="{{ route('staff.login') }}">@csrf<button name="action" value="logout">Keluar</button></form>
</main></body></html>
