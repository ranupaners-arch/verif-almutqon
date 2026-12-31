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
<main class="page profile-page">
    @php
        $roleMeta = ['direktur'=>['Direktur','badge-gold'], 'admin'=>['Admin','badge-blue'], 'staff'=>['Staff','badge-ok']];
        [$roleLabel, $roleBadge] = $roleMeta[$staff->role] ?? [$staff->role, 'badge-muted'];
    @endphp
    @if(session('success'))<div class="alert alert-ok" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-err" role="alert">{{ $errors->first() }}</div>@endif

    <section class="profile-card" style="overflow-wrap:anywhere">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:20px">
            <div><div class="profile-card__title" aria-label="Profil staf">Profil</div><p class="profile-card__sub">Foto dan nama untuk akun dashboard Anda.</p></div>
            <span class="badge {{ $roleBadge }}">{{ $roleLabel }}</span>
        </div>
        <div style="display:flex;align-items:center;gap:16px;margin-bottom:20px">
            <span class="user-chip__av" style="width:72px;height:72px;overflow:hidden;flex:none">
                @if($staff->avatar)<img src="{{ asset($staff->avatar) }}" alt="Avatar" style="width:100%;height:100%;object-fit:cover">
                @else{{ mb_strtoupper(mb_substr($staff->nama_lengkap, 0, 1)) }}@endif
            </span>
            <div><strong>{{ $staff->nama_lengkap }}</strong><p class="profile-card__sub">{{ $staff->jabatan }} · {{ $roleLabel }}</p></div>
        </div>
        <form method="post" action="{{ route('staff.avatar') }}" enctype="multipart/form-data" class="row" style="gap:12px;align-items:flex-start;flex-wrap:wrap">
            @csrf
            <div class="u-flex-field"><label class="field__label" for="avatar">Ganti Avatar</label>
                <input class="input" id="avatar" type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" required>
                <p class="faint u-font-12 u-mt-6">JPG, PNG, atau WebP, maksimal 1 MB.</p></div>
            <button type="submit" class="btn btn-primary">Simpan Avatar</button>
        </form>
        <form method="post" class="row" style="gap:12px;align-items:end;flex-wrap:wrap;margin-top:20px">
            @csrf<input type="hidden" name="action" value="save_name">
            <div class="u-flex-field"><label class="field__label" for="nama_lengkap">Nama Lengkap</label>
                <input class="input" id="nama_lengkap" name="nama_lengkap" value="{{ $staff->nama_lengkap }}" maxlength="255" required></div>
            <button type="submit" class="btn btn-primary">Simpan Nama</button>
        </form>
    </section>

    <section class="profile-card" style="overflow-wrap:anywhere">
        <div class="profile-card__title">Info Akun</div>
        <div class="profile-card__table">
            <div class="profile-card__row"><span>ID Pengguna / NIP</span><code>{{ $staff->nip }}</code></div>
            <div class="profile-card__row"><span>Email</span><span>{{ $staff->email }}</span></div>
        </div>
        <button type="button" id="btn-ganti-email" class="btn btn-light" style="margin-top:20px">Ganti Email</button>
        <form method="post" id="form-ganti-email" class="stack" style="margin-top:20px;display:none">
            @csrf<input type="hidden" name="action" value="save_email">
            <label class="field__label" for="email_baru">Email Baru</label>
            <input class="input" id="email_baru" name="email_baru" type="email" value="{{ $staff->email }}" maxlength="255" required>
            <label class="field__label" for="password_lama">Password Saat Ini</label>
            <input class="input" id="password_lama" name="password_lama" type="password" required autocomplete="current-password">
            <div class="btn-row"><button type="submit" class="btn btn-primary">Simpan Email</button>
                <button type="button" id="btn-batal-email" class="btn btn-light">Batal</button></div>
        </form>
    </section>

    <section class="profile-card" style="overflow-wrap:anywhere">
        <div class="profile-card__title">Keamanan</div>
        <p class="profile-card__sub">Gunakan password yang kuat dan jangan bagikan kepada orang lain.</p>
        <p>Password terakhir diubah: {{ $lastPassword ? \Illuminate\Support\Carbon::parse($lastPassword)->format('d M Y H:i') : 'Belum pernah' }}</p>
        <a class="btn btn-primary btn-block" href="{{ route('staff.password') }}">Ganti Password</a>
        @if(config('staff.recovery_enabled'))<a href="{{ route('staff.recovery') }}">Lupa password</a>@endif
    </section>
</main>
<script>
(() => {
    const button = document.getElementById('btn-ganti-email');
    const form = document.getElementById('form-ganti-email');
    const cancel = document.getElementById('btn-batal-email');
    if (!button || !form || !cancel) return;
    button.addEventListener('click', () => { button.style.display = 'none'; form.style.display = 'flex'; document.getElementById('password_lama').focus(); });
    cancel.addEventListener('click', () => { form.style.display = 'none'; button.style.display = 'inline-flex'; });
})();
</script>
<script src="{{ asset('assets/nav.js') }}"></script>
</body>
</html>
