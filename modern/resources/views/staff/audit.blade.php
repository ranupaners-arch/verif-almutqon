<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Jejak Audit · Verif Al-Mutqon</title></head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem">
<main style="max-width:70rem;margin:2rem auto;padding:1.5rem;background:white;border-radius:1rem">
<nav><a href="{{ route('staff.dashboard') }}">Dashboard staf</a> · <a href="{{ route('staff.invoices') }}">Data invoice</a></nav>
<h1>Jejak audit</h1>
<form method="get" action="{{ route('staff.audit') }}">
<label for="audit-search">Cari pelaku atau keterangan</label><br><input id="audit-search" type="search" name="q" value="{{ $q }}">
<label for="audit-action">Jenis aktivitas</label><select id="audit-action" name="action"><option value="">Semua</option>@foreach($actions as $item)<option value="{{ $item }}" @selected($action===$item)>{{ str_replace('_',' ',ucfirst($item)) }}</option>@endforeach</select>
<button type="submit">Filter</button>
</form>
<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;text-align:left">
<thead><tr><th>Waktu</th><th>Pelaku</th><th>Aktivitas</th><th>Keterangan</th><th>IP</th></tr></thead><tbody>
@forelse($logs as $log)<tr><td>{{ $log->created_at }}</td><td>{{ $log->actor_name }}</td><td>{{ str_replace('_',' ',$log->action) }}</td><td>{{ $log->description }}</td><td>{{ $log->ip_address }}</td></tr>
@empty<tr><td colspan="5">Tidak ada aktivitas yang cocok.</td></tr>@endforelse
</tbody></table></div>
{{ $logs->links() }}
<form method="post" action="{{ route('staff.login') }}">@csrf<button name="action" value="logout">Keluar</button></form>
</main></body></html>
