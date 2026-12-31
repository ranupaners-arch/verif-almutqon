<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manajemen Staff - AL MUTQON</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>

<body class="staff-page">
@include('staff._legacy-navigation', ['staff' => $actor, 'active' => 'manage_staff'])
<header class="masthead">
    <div class="masthead__inner">
        <button type="button" class="nav-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="appSidebar" aria-label="Buka menu navigasi">
            <span class="material-symbols-rounded" aria-hidden="true">menu</span>
        </button>
        <h1 class="masthead__title">Manajemen Staff</h1>
    </div>
</header>
<main class="page page--wide staff-management"><section class="panel">
    <div class="panel__hd"><h2 class="panel__title">Manajemen staf</h2></div>
    <div class="panel__bd stack">


@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<section><h2>Tambah staf</h2><form method="post" action="{{ route('staff.manage.action') }}" class="stack">@csrf<input type="hidden" name="action" value="add">
<p><label class="field__label">NIP / ID pengguna <input class="input" name="nip" maxlength="100" required></label></p>
<p><label class="field__label">Nama lengkap <input class="input" name="nama_lengkap" maxlength="255" required></label></p>
<p><label class="field__label">Jabatan <input class="input" name="jabatan" maxlength="255" required></label></p>
<p><label class="field__label">Email <input class="input" type="email" name="email" maxlength="255" required></label></p>
<p><label class="field__label">Peran <select class="select" name="role"><option value="staff">Staf</option><option value="admin">Admin</option>@if($actor->role==='direktur')<option value="direktur">Direktur</option>@endif</select></label></p>
<p><label class="field__label">Kata sandi awal <input class="input" type="password" name="password" minlength="8" required></label> <small>Minimal 8 karakter, memuat huruf dan angka.</small></p><button class="btn btn-primary btn-sm">Tambah staf</button></form></section>
<section><h2>Daftar staf · {{ $staffList->count() }} akun</h2>
@forelse($staffList as $staff)
<article class="panel u-mt-18"><h3>{{ $staff->nama_lengkap }} · {{ $staff->role }} · {{ $staff->is_active?'Aktif':'Nonaktif' }}</h3><p>{{ $staff->nip }} · {{ $staff->jabatan }} · {{ $staff->email }}</p>
@if($actor->role==='direktur'||$staff->role!=='direktur')
<form method="post" action="{{ route('staff.manage.action') }}" class="stack">@csrf<input type="hidden" name="action" value="edit"><input type="hidden" name="staff_id" value="{{ $staff->id }}">
<p><label class="field__label">Nama <input class="input" name="nama_lengkap" value="{{ $staff->nama_lengkap }}" maxlength="255" required></label></p><p><label class="field__label">Jabatan <input class="input" name="jabatan" value="{{ $staff->jabatan }}" maxlength="255" required></label></p><p><label class="field__label">Email <input class="input" type="email" name="email" value="{{ $staff->email }}" maxlength="255" required></label></p>
@if($actor->role==='direktur')<p><label class="field__label">Peran <select class="select" name="role">@foreach(['staff','admin','direktur'] as $role)<option value="{{ $role }}" @selected($staff->role===$role)>{{ ucfirst($role) }}</option>@endforeach</select></label></p>@endif<button class="btn btn-primary btn-sm">Simpan perubahan</button></form>
@endif
@if($actor->role==='direktur')
<form method="post" action="{{ route('staff.manage.action') }}" class="stack">@csrf<input type="hidden" name="staff_id" value="{{ $staff->id }}">
<button class="btn btn-primary btn-sm" name="action" value="toggle_status" formnovalidate @disabled((int)$staff->id===(int)$actor->id)>{{ $staff->is_active?'Nonaktifkan':'Aktifkan' }}</button>
<label class="field__label">Reset kata sandi <input class="input" type="password" name="new_password" minlength="8" required></label><button class="btn btn-primary btn-sm" name="action" value="reset_password">Reset</button>
</form>
@endif
</article>
@empty<p>Belum ada akun staf.</p>@endforelse
</section>


    </div>
</section></main>
<script src="{{ asset('assets/nav.js') }}"></script>
</body>
</html>
