<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Data Invoice · Verif Al-Mutqon</title></head>
<body style="font-family:system-ui;color:#17251d;background:#f5f7f5;margin:0;padding:1rem">
<main style="max-width:60rem;margin:2rem auto;padding:1.5rem;background:white;border-radius:1rem">
<nav><a href="{{ route('staff.dashboard') }}">Dashboard staf</a> · <a href="{{ route('staff.invoices') }}">Invoice</a></nav>
<h1>Data invoice</h1><p>{{ $total }} invoice tercatat. Invoice dibuat otomatis saat pembayaran dikonfirmasi lunas.</p>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@forelse($invoices as $invoice)
<article style="border-top:1px solid #dce4dc;padding:1rem 0">
<h2>{{ $invoice->no_surat }}</h2>
<p>{{ $invoice->perihal }} · {{ $invoice->penerima }} · {{ $invoice->tanggal_dokumen }}</p>
<p>Kode {{ $invoice->verification_code }} · {{ $invoice->status }} · {{ $invoice->pdf_path ? 'PDF terlampir' : 'Tanpa PDF' }} · {{ $invoice->staff_name ?? 'Sistem' }}</p>
<a href="{{ route('verify',['token'=>$invoice->token]) }}" target="_blank" rel="noopener">Lihat verifikasi</a>
@if(in_array($staff->role,['admin','direktur'],true))
<form method="post" action="{{ route('staff.invoices.delete') }}" onsubmit="return confirm('Hapus invoice ini?')">
@csrf<input type="hidden" name="doc_id" value="{{ $invoice->id }}"><button type="submit">Hapus invoice</button>
</form>
@endif
</article>
@empty<p>Belum ada invoice.</p>@endforelse
{{ $invoices->links() }}
<form method="post" action="{{ route('staff.login') }}">@csrf<button name="action" value="logout">Keluar</button></form>
</main>
</body></html>
