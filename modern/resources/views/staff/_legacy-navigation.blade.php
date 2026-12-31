@php
    $isAdmin = in_array($staff->role, ['admin', 'direktur'], true);
    $active = $active ?? 'dashboard';
    $displayName = (string) ($staff->nama_lengkap ?? $staff->name ?? 'Staf');
    $displayRole = (string) ($staff->jabatan ?? $staff->role ?? 'Staf');
    $initial = mb_strtoupper(mb_substr($displayName, 0, 1));
@endphp
<div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>
<aside class="sidebar" id="appSidebar" aria-label="Menu navigasi utama" aria-hidden="true">
    <div class="sidebar__brand">
        <img src="{{ asset('assets/1.png') }}" alt="Logo AL MUTQON" class="sidebar__brand-img">
        <span class="sidebar__brand-text">AL MUTQON<span class="sidebar__brand-sub">VALIDATION SYSTEM</span></span>
    </div>

    <nav class="sidebar__nav">
        <div class="sidebar__group">Utama</div>
        <a class="sidebar__nav-link {{ $active === 'dashboard' ? 'active' : '' }}" href="{{ route('staff.dashboard') }}" @if($active === 'dashboard') aria-current="page" @endif>
            <span class="material-symbols-rounded" aria-hidden="true">home</span> Dashboard
        </a>
        <a class="sidebar__nav-link {{ $active === 'rekap_nomor' ? 'active' : '' }}" href="{{ route('staff.number-recap') }}" @if($active === 'rekap_nomor') aria-current="page" @endif>
            <span class="material-symbols-rounded" aria-hidden="true">format_list_numbered</span> Rekap Nomor
        </a>
        <a class="sidebar__nav-link {{ $active === 'data_invoice' ? 'active' : '' }}" href="{{ route('staff.invoices') }}" @if($active === 'data_invoice') aria-current="page" @endif>
            <span class="material-symbols-rounded" aria-hidden="true">receipt_long</span> Data Invoice
        </a>
        @if($isAdmin)
            <div class="sidebar__group">Administrasi</div>
            <a class="sidebar__nav-link {{ $active === 'manage_staff' ? 'active' : '' }}" href="{{ route('staff.manage') }}" @if($active === 'manage_staff') aria-current="page" @endif>
                <span class="material-symbols-rounded" aria-hidden="true">group</span> Manajemen Staff
            </a>
            <a class="sidebar__nav-link {{ $active === 'audit_log' ? 'active' : '' }}" href="{{ route('staff.audit') }}" @if($active === 'audit_log') aria-current="page" @endif>
                <span class="material-symbols-rounded" aria-hidden="true">history</span> Jejak Audit
            </a>
        @endif
    </nav>

    <div class="sidebar__foot">
        <a class="sidebar__user" href="{{ route('staff.profile') }}">
            <span class="sidebar__user-av">{{ $initial }}</span>
            <span style="min-width:0;display:flex;flex-direction:column">
                <span class="sidebar__user-name">{{ $displayName }}</span>
                <span class="sidebar__user-role">{{ $displayRole }}</span>
            </span>
        </a>
        <a class="sidebar__nav-link {{ $active === 'change_password' ? 'active' : '' }}" href="{{ route('staff.password') }}" @if($active === 'change_password') aria-current="page" @endif>
            <span class="material-symbols-rounded" aria-hidden="true">key</span> Ubah kata sandi
        </a>
        <form method="post" action="{{ route('staff.login') }}" style="margin:0">
            @csrf
            <input type="hidden" name="action" value="logout">
            <button class="sidebar__logout" type="submit">
                <span class="material-symbols-rounded" aria-hidden="true">logout</span> Keluar
            </button>
        </form>
    </div>
</aside>
