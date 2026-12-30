<?php
declare(strict_types=1);
namespace App\Domain\Verification;

use Illuminate\Support\Facades\DB;

final class DocumentLookup
{
    public function lookup(string $token,string $code,string $ip): array
    {
        $token=strtolower(trim($token)); $code=strtoupper(trim($code));
        $result=['status'=>200,'valid'=>false,'message'=>'','document'=>null,'download'=>null];
        if ($token==='' && $code==='') return $result;
        $allowed=app(RateGate::class)->allow('public_verify',$ip,config('verification.max_attempts'),config('verification.window_seconds'));
        if (!$allowed) return array_replace($result,['status'=>429,'message'=>'Terlalu banyak percobaan verifikasi.']);
        if ($token!=='') {
            if(strlen($token)!==64 || !ctype_xdigit($token)) return array_replace($result,['message'=>'Format token tidak valid.']);
            $column='token';$value=$token;
        } else {
            if(strlen($code)!==6 || !ctype_alnum($code)) return array_replace($result,['message'=>'Format kode verifikasi tidak valid.']);
            $column='verification_code';$value=$code;
        }
        $row=DB::table('dokumen')->where($column,$value)->first([
            'id','pdf_path','no_surat','perihal','penerima','tanggal_dokumen','penandatangan','jabatan','status','verification_code',
        ]);
        if(!$row) return array_replace($result,['message'=>'Dokumen tidak ditemukan.']);
        if($row->status!=='active') return array_replace($result,['message'=>'Dokumen ini telah dicabut dan tidak lagi valid.']);
        if($token===''){
            $words=preg_split('/\s+/u',trim($row->penerima),-1,PREG_SPLIT_NO_EMPTY)?:[];
            $row->penerima=implode(' ',array_map(static fn(string $word):string=>mb_substr($word,0,1).str_repeat('*',max(0,mb_strlen($word)-1)),$words));
        }
        $download=null;$secret=(string)config('verification.secret');
        if($token!==''&&!empty($row->pdf_path)&&strlen($secret)>=32){
            $download=route('download',['id'=>$row->id,'t'=>hash_hmac('sha256','download:'.$row->id,$secret)],false);
        }
        unset($row->id,$row->pdf_path);
        return array_replace($result,['valid'=>true,'document'=>$row,'download'=>$download]);
    }
}
