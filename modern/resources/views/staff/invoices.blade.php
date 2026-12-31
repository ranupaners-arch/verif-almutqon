<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Invoice - AL MUTQON</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>

<body class="staff-page">
@include('staff._legacy-navigation', ['staff' => $staff, 'active' => 'data_invoice'])
<header class="masthead">
    <div class="masthead__inner">
        <button type="button" class="nav-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="appSidebar" aria-label="Buka menu navigasi">
            <span class="material-symbols-rounded" aria-hidden="true">menu</span>
        </button>
        <h1 class="masthead__title">Data Invoice</h1>
    </div>
</header>
<main class="page page--wide"><section class="panel">
    
    <div class="panel__bd stack">

<p>{{ $total }} invoice tercatat. Invoice dibuat otomatis saat pembayaran dikonfirmasi lunas.</p>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@forelse($invoices as $invoice)
<article class="panel u-mt-18">
<h2>{{ $invoice->no_surat }}</h2>
<p>{{ $invoice->perihal }} · {{ $invoice->penerima }} · {{ $invoice->tanggal_dokumen }}</p>
<p>Kode {{ $invoice->verification_code }} · {{ $invoice->status }} · {{ $invoice->pdf_path ? 'PDF terlampir' : 'Tanpa PDF' }} · {{ $invoice->staff_name ?? 'Sistem' }}</p>
<a href="{{ route('verify',['token'=>$invoice->token]) }}" target="_blank" rel="noopener">Lihat verifikasi</a>
@if(in_array($staff->role,['admin','direktur'],true))
<form method="post" action="{{ route('staff.invoices.delete') }}" onsubmit="return confirm('Hapus invoice ini?')" class="stack">
@csrf<input type="hidden" name="doc_id" value="{{ $invoice->id }}"><button class="btn btn-primary btn-sm" type="submit">Hapus invoice</button>
</form>
@endif
</article>
@empty<p>Belum ada invoice.</p>@endforelse
{{ $invoices->links() }}


    </div>
</section></main>
<script src="{{ asset('assets/nav.js') }}"></script>
</body>
</html>
