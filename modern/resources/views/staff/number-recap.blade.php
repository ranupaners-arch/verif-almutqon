<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rekap nomor · Verif Al-Mutqon</title></head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem"><main style="max-width:70rem;margin:2rem auto;padding:1.5rem;background:white;border-radius:1rem">
<nav><a href="{{ route('staff.dashboard') }}">Dashboard staf</a> · <a href="{{ route('staff.invoices') }}">Invoice</a> · <a href="{{ route('staff.profile') }}">Profil</a></nav>
<h1>Rekap nomor dokumen</h1>
<div style="display:flex;gap:2rem;flex-wrap:wrap"><p>Nomor terakhir <strong>#{{ str_pad((string)$max,3,'0',STR_PAD_LEFT) }}</strong></p><p>Nomor terpakai <strong>{{ count($byNumber) }}</strong></p><p>Lompat / belum terpakai <strong>{{ $gaps }}</strong></p></div>
@if($max>0)
<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th>Nomor</th><th>No. Surat</th><th>Perihal</th><th>Tanggal</th><th>Status</th></tr></thead><tbody>
@foreach($numbers as $number)
@if(isset($byNumber[$number]))
@php($row=$byNumber[$number])
<tr><td>#{{ str_pad((string)$number,3,'0',STR_PAD_LEFT) }}</td><td><strong>{{ $row->no_surat }}</strong><br><small>{{ $row->verification_code }}</small></td><td>{{ $row->perihal }}</td><td>{{ \Illuminate\Support\Carbon::parse($row->tanggal_dokumen)->format('d M Y') }}</td><td>{{ $row->status==='active'?'Aktif':'Dicabut' }}</td></tr>
@else
<tr><td>#{{ str_pad((string)$number,3,'0',STR_PAD_LEFT) }}</td><td colspan="4">Belum terpakai</td></tr>
@endif
@endforeach
</tbody></table></div>
@if($max>5000)<p>Rentang nomor terlalu besar; hanya nomor yang terpakai yang ditampilkan.</p>@endif
<p>Hanya dokumen bernomor. Invoice / struk tidak memakai nomor urut dan tidak tampil di sini.</p>
@else<p>Belum ada nomor terpakai.</p>@endif
</main></body></html>