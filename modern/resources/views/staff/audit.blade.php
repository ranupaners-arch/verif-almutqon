<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Jejak Audit - AL MUTQON</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>

<body class="staff-page">
@include('staff._legacy-navigation', ['staff' => $staff, 'active' => 'audit_log'])
<header class="masthead">
    <div class="masthead__inner">
        <button type="button" class="nav-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="appSidebar" aria-label="Buka menu navigasi">
            <span class="material-symbols-rounded" aria-hidden="true">menu</span>
        </button>
        <h1 class="masthead__title">Jejak Audit</h1>
    </div>
</header>
<main class="page page--wide audit-page"><section class="panel">
    
    <div class="panel__bd stack">


<form method="get" action="{{ route('staff.audit') }}" class="stack">
<label class="field__label" for="audit-search">Cari pelaku atau keterangan</label><br><input class="input" id="audit-search" type="search" name="q" value="{{ $q }}">
<label class="field__label" for="audit-action">Jenis aktivitas</label><select class="select" id="audit-action" name="action"><option value="">Semua</option>@foreach($actions as $item)<option value="{{ $item }}" @selected($action===$item)>{{ str_replace('_',' ',ucfirst($item)) }}</option>@endforeach</select>
<button class="btn btn-primary btn-sm" type="submit">Filter</button>
</form>
<div class="table-wrap"><table class="table audit-table">
<thead><tr><th>Waktu</th><th>Pelaku</th><th>Aktivitas</th><th>Keterangan</th><th>IP</th></tr></thead><tbody>
@forelse($logs as $log)<tr><td>{{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d M Y, H:i') }}</td><td>{{ $log->actor_name }}</td><td><span class="badge badge-muted">{{ str_replace("_", " ", $log->action) }}</span></td><td>{{ $log->description }}</td><td class="mono faint">{{ $log->ip_address }}</td></tr>
@empty<tr><td colspan="5">Tidak ada aktivitas yang cocok.</td></tr>@endforelse
</tbody></table></div>
{{ $logs->links() }}


    </div>
</section></main>
<script src="{{ asset('assets/nav.js') }}"></script>
</body>
</html>
