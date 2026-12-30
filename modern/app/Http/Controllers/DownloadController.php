<?php
declare(strict_types=1);
namespace App\Http\Controllers;
use App\Domain\Verification\PdfFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DownloadController
{
    public function __invoke(Request $request,PdfFiles $pdf)
    {
        $id=filter_var($request->query('id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        abort_unless($id,404);
        $secret=(string)config('verification.secret');$provided=$request->query('t','');
        abort_unless(strlen($secret)>=32&&is_string($provided)&&hash_equals(hash_hmac('sha256','download:'.$id,$secret),$provided),403);
        $row=DB::table('dokumen')->where('status','active')->find($id);
        $file=$row?$pdf->resolve($row->pdf_path):null;abort_unless($file,404);
        return response()->file($file,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="dokumen-'.$id.'.pdf"',
            'Cache-Control'=>'no-store, private','Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff']);
    }
}
