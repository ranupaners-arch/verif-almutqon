<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Profil Saya - AL MUTQON</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>

<body class="staff-page">@include('staff._legacy-navigation', ['staff' => $staff, 'active' => 'profil'])
<header class="masthead">
    <div class="masthead__inner">
        <button type="button" class="nav-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="appSidebar" aria-label="Buka menu navigasi">
            <span class="material-symbols-rounded" aria-hidden="true">menu</span>
        </button>
        <h1 class="masthead__title">Profil Saya</h1>
    </div>
</header>
<main class="page profile-page"><section class="panel">
    <div class="panel__hd"><h2 class="panel__title">Profil staf</h2></div>
    <div class="panel__bd stack">


@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<p><strong>{{ $staff->nama_lengkap }}</strong> · {{ $staff->jabatan }} · {{ $staff->role }}</p>
@if($staff->avatar)<img src="{{ asset($staff->avatar) }}" alt="Avatar staf" width="88" height="88" style="object-fit:cover;border-radius:50%">@endif
<p>NIP: {{ $staff->nip }} · Email: {{ $staff->email }}</p>
<form method="post" action="{{ route('staff.avatar') }}" enctype="multipart/form-data" class="stack">@csrf<label class="field__label" for="avatar">Avatar JPG, PNG, WebP · maksimal 1 MB</label><br><input class="input" id="avatar" type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" required><button class="btn btn-primary btn-sm">Simpan avatar</button></form>
<form method="post" style="margin-top:1rem" class="stack">@csrf<input type="hidden" name="action" value="save_name"><label class="field__label" for="nama_lengkap">Nama lengkap</label><br><input class="input" id="nama_lengkap" name="nama_lengkap" value="{{ $staff->nama_lengkap }}" maxlength="255" required><button class="btn btn-primary btn-sm">Simpan nama</button></form>
<form method="post" style="margin-top:1rem" class="stack">@csrf<input type="hidden" name="action" value="save_email"><label class="field__label" for="email_baru">Email baru</label><br><input class="input" id="email_baru" name="email_baru" type="email" value="{{ $staff->email }}" maxlength="255" required><label class="field__label" for="password_lama">Password saat ini</label><br><input class="input" id="password_lama" name="password_lama" type="password" required><button class="btn btn-primary btn-sm">Simpan email</button></form>
<p>Password terakhir diubah: {{ $lastPassword ? \Illuminate\Support\Carbon::parse($lastPassword)->format('d M Y H:i') : 'Belum pernah' }}</p>
<a href="{{ route('staff.password') }}">Ganti password</a> · <a href="{{ route('staff.recovery') }}">Lupa password</a>


    </div>
</section></main>
<script src="{{ asset('assets/nav.js') }}"></script>
</body>
</html>
