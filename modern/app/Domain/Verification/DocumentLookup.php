<?php
declare(strict_types=1);
namespace App\Domain\Verification;

use Illuminate\Support\Facades\DB;

final class DocumentLookup
{
    public function lookup(string $token,string $code,string $ip): array
    {
        $token=strtolower(trim($token)); $code=strtoupper(trim($code));
        $result=['status'=>200,'valid'=>false,'message'=>'','document'=>null];
        if ($token==='' && $code==='') return $result;
        $allowed=DB::transaction(function() use ($ip): bool {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))',['public_verify:'.$ip]);
            $count=DB::table('rate_limits')->where('action','public_verify')->where('identifier',$ip)
                ->whereRaw('created_at > NOW() - make_interval(secs => ?)',[config('verification.window_seconds')])->count();
            if ($count>=config('verification.max_attempts')) return false;
            DB::table('rate_limits')->insert(['action'=>'public_verify','identifier'=>$ip]);
            return true;
        });
        if (!$allowed) return array_replace($result,['status'=>429,'message'=>'Terlalu banyak percobaan verifikasi.']);
        if ($token!=='') {
            if(strlen($token)!==64 || !ctype_xdigit($token)) return array_replace($result,['message'=>'Format token tidak valid.']);
            $column='token';$value=$token;
        } else {
            if(strlen($code)!==6 || !ctype_alnum($code)) return array_replace($result,['message'=>'Format kode verifikasi tidak valid.']);
            $column='verification_code';$value=$code;
        }
        $row=DB::table('dokumen')->where($column,$value)->first([
            'no_surat','perihal','penerima','tanggal_dokumen','penandatangan','jabatan','status','verification_code',
        ]);
        if(!$row) return array_replace($result,['message'=>'Dokumen tidak ditemukan.']);
        if($row->status!=='active') return array_replace($result,['message'=>'Dokumen ini telah dicabut dan tidak lagi valid.']);
        $row->penerima=$token!=='' ? $row->penerima : 'Disamarkan';
        return array_replace($result,['valid'=>true,'document'=>$row]);
    }
}
