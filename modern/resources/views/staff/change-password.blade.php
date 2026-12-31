<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ganti Password - AL MUTQON</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>

<body class="staff-page">@include('staff._legacy-navigation', ['staff' => $staff, 'active' => 'change_password'])
<header class="masthead">
    <div class="masthead__inner">
        <button type="button" class="nav-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="appSidebar" aria-label="Buka menu navigasi">
            <span class="material-symbols-rounded" aria-hidden="true">menu</span>
        </button>
        <h1 class="masthead__title">Ganti Password</h1>
    </div>
</header>
<main class="page change-password-page"><section class="panel panel--edge">
    <div class="panel__hd"><h2 class="panel__title">Ubah kata sandi</h2></div>
    <div class="panel__bd stack">


@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post" class="stack">@csrf<label class="field__label">Password lama</label><br><input class="input" type="password" name="password_lama" required autocomplete="current-password"><br>
<label class="field__label">Password baru (minimal 8 karakter, huruf dan angka)</label><br><input class="input" type="password" name="password_baru" required minlength="8" autocomplete="new-password"><br>
<label class="field__label">Konfirmasi password baru</label><br><input class="input" type="password" name="password_konfirmasi" required minlength="8" autocomplete="new-password"><br><button class="btn btn-primary btn-sm">Simpan password baru</button></form>
<p>Password terakhir diubah: {{ $lastPassword ? \Illuminate\Support\Carbon::parse($lastPassword)->format('d M Y H:i') : 'Belum pernah' }}</p>

    </div>
</section></main>
<script src="{{ asset('assets/nav.js') }}"></script>
</body>
</html>