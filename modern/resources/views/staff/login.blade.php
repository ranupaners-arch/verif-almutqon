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
    <h1>Masuk sebagai staf</h1>
    @if ($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <form method="post" action="{{ route('staff.login') }}">
        @csrf
        <p><label>ID pengguna<br><input name="nip" autocomplete="username" required></label></p>
        <p><label>Kata sandi<br><input type="password" name="password" autocomplete="current-password" required></label></p>
        <button type="submit">Masuk</button>
    </form>
    @if (config('staff.recovery_enabled'))<p><a href="{{ request()->getSchemeAndHttpHost().rtrim(request()->getBasePath(), '/').'/lupa_password.php' }}">Lupa password?</a></p>@endif
</main>
</body>
</html>
