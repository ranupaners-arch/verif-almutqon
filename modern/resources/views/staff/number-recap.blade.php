<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rekap Nomor - AL MUTQON</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>

<body class="staff-page">@include('staff._legacy-navigation', ['staff' => $staff, 'active' => 'rekap_nomor'])
<header class="masthead">
    <div class="masthead__inner">
        <button type="button" class="nav-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="appSidebar" aria-label="Buka menu navigasi">
            <span class="material-symbols-rounded" aria-hidden="true">menu</span>
        </button>
        <h1 class="masthead__title">Rekap Nomor</h1>
    </div>
</header>
<main class="page page--wide"><section class="panel">
    <div class="panel__hd"><h2 class="panel__title">Rekap nomor dokumen</h2></div>
    <div class="panel__bd stack">


<div style="display:flex;gap:2rem;flex-wrap:wrap"><p>Nomor terakhir <strong>#{{ str_pad((string)$max,3,'0',STR_PAD_LEFT) }}</strong></p><p>Nomor terpakai <strong>{{ count($byNumber) }}</strong></p><p>Lompat / belum terpakai <strong>{{ $gaps }}</strong></p></div>
@if($max>0)
<div class="table-wrap"><table class="table"><thead><tr><th>Nomor</th><th>No. Surat</th><th>Perihal</th><th>Tanggal</th><th>Status</th></tr></thead><tbody>
@foreach($numbers as $number)
@if(isset($byNumber[$number]))
@foreach($byNumber[$number] as $row)
<tr><td>#{{ str_pad((string)$number,3,'0',STR_PAD_LEFT) }}</td><td><strong>{{ $row->no_surat }}</strong><br><small>{{ $row->verification_code }}</small></td><td>{{ $row->perihal }}</td><td>{{ \Illuminate\Support\Carbon::parse($row->tanggal_dokumen)->format('d M Y') }}</td><td>{{ $row->status==='active'?'Aktif':'Dicabut' }}</td></tr>
@endforeach
@else
<tr><td>#{{ str_pad((string)$number,3,'0',STR_PAD_LEFT) }}</td><td colspan="4">Belum terpakai</td></tr>
@endif
@endforeach
</tbody></table></div>
@if($max>5000)<p>Rentang nomor terlalu besar; hanya nomor yang terpakai yang ditampilkan.</p>@endif
<p>Hanya dokumen bernomor. Invoice / struk tidak memakai nomor urut dan tidak tampil di sini.</p>
@else<p>Belum ada nomor terpakai.</p>@endif

    </div>
</section></main>
<script src="{{ asset('assets/nav.js') }}"></script>
</body>
</html>