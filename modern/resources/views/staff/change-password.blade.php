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
<main class="page change-password-page" style="max-width:560px">
    <div class="panel" style="margin-bottom:18px"><div class="panel__bd row">
        @if($staff->avatar)<img src="{{ asset($staff->avatar) }}" alt="" style="width:44px;height:44px;border-radius:50%;object-fit:cover">
        @else<span class="user-chip__av" style="background:var(--forest);color:#fff;width:44px;height:44px;font-size:18px">{{ mb_strtoupper(mb_substr($staff->nama_lengkap,0,1)) }}</span>@endif
        <span><strong>{{ $staff->nama_lengkap }}</strong><span class="faint" style="display:block;font-size:12px">{{ $staff->jabatan }}</span></span>
    </div></div>
    <section class="panel panel--edge">
    <div class="panel__bd">
    <h2 class="panel__title" style="font-size:18px;margin-bottom:4px">Ubah Kata Sandi</h2>
    <p class="faint" style="font-size:12.5px;margin-bottom:20px">Masukkan password lama untuk verifikasi, lalu buat password baru.</p>


@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post" class="stack" id="form-pass">@csrf
<div class="field"><label class="field__label" for="pass-lama" aria-label="Password lama">Password Lama</label>
<input class="input" type="password" name="password_lama" id="pass-lama" required autocomplete="current-password" placeholder="Masukkan password saat ini"></div>
<div class="field"><label class="field__label" for="pass-baru">Password Baru</label>
<input class="input" type="password" name="password_baru" id="pass-baru" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter">
<div class="strength"><div id="strength-bar" class="strength__fill" style="width:0"></div></div><p id="strength-text" class="faint u-font-12" aria-live="polite"></p></div>
<div class="field"><label class="field__label" for="pass-konf">Konfirmasi Password Baru</label>
<input class="input" type="password" name="password_konfirmasi" id="pass-konf" required minlength="8" autocomplete="new-password" placeholder="Ulangi password baru">
<p id="match-text" class="hidden u-font-12 u-mt-6" aria-live="polite"></p></div>
<button type="submit" class="btn btn-primary btn-block">Simpan Password Baru</button></form>
<div class="alert alert-warn" style="margin-top:18px"><div><strong class="u-font-12">Tips Keamanan</strong>
<ul style="font-size:12px;margin:6px 0 0;padding-left:18px"><li>Gunakan kombinasi huruf besar, kecil, angka, dan simbol.</li><li>Jangan gunakan password yang sama dengan akun lain.</li><li>Ganti password secara berkala (minimal 3 bulan sekali).</li></ul></div></div>
<p>Password terakhir diubah: {{ $lastPassword ? \Illuminate\Support\Carbon::parse($lastPassword)->format('d M Y H:i') : 'Belum pernah' }}</p>

    </div>
</section></main>
<script>
document.getElementById('pass-baru').addEventListener('input', function() {
    const val = this.value;
    const bar = document.getElementById('strength-bar');
    const text = document.getElementById('strength-text');
    let strength = 0;
    if (val.length >= 8) strength++;
    if (val.length >= 12) strength++;
    if (/[A-Z]/.test(val)) strength++;
    if (/[0-9]/.test(val)) strength++;
    if (/[^A-Za-z0-9]/.test(val)) strength++;
    const levels = [
        { w: '0%',   lv: '',   label: '' },
        { w: '20%',  lv: 'wk', label: 'Sangat Lemah' },
        { w: '40%',  lv: 'wk', label: 'Lemah' },
        { w: '60%',  lv: 'md', label: 'Cukup' },
        { w: '80%',  lv: 'ok', label: 'Kuat' },
        { w: '100%', lv: 'ok', label: 'Sangat Kuat' }
    ];
    const level = val.length === 0 ? levels[0] : levels[Math.min(strength, 5)];
    bar.style.width = level.w;
    bar.dataset.lv = level.lv;
    bar.classList.toggle('hidden-fill', level.w === '0%');
    text.textContent = level.label;
    text.className = strength <= 2 && val.length > 0 ? 'err-text' : 'ok-text';
    text.style.fontSize = '12px';
    if (val.length === 0) text.className = 'faint';
    document.getElementById('pass-konf').dispatchEvent(new Event('input'));
});
document.getElementById('pass-konf').addEventListener('input', function() {
    const baru = document.getElementById('pass-baru').value;
    const konf = this.value;
    const text = document.getElementById('match-text');
    if (konf.length === 0) { text.classList.add('hidden'); return; }
    text.classList.remove('hidden');
    if (baru === konf) {
        text.textContent = 'Password cocok';
        text.className = 'ok-text';
    } else {
        text.textContent = 'Password tidak cocok';
        text.className = 'err-text';
    }
    text.style.fontSize = '12px';
    text.style.marginTop = '6px';
});
</script>

<script src="{{ asset('assets/nav.js') }}"></script>
</body>
</html>