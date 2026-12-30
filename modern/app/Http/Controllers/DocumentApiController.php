<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Domain\Verification\PdfFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class DocumentApiController
{
    public function __invoke(Request $request,PdfFiles $pdf)
    {
        $action=$request->input('action');
        if(!is_string($action)||!in_array($action,['create','revoke','restore','replace_pdf'],true))
            return $this->error(400,'Aksi tidak dikenali.');
        $actor=$request->attributes->get('system_actor');$ip=$request->ip()??'unknown';$newFile=null;
        try{
            if($action==='create'){
                $number=$this->field($request,'no_surat');
                $type=strtolower($this->field($request,'jenis')?:'dokumen');
                if($number===''||strlen($number)>255)throw new InvalidArgumentException('Nomor surat wajib diisi.');
                $typeRow=DB::table('document_types')->where('code',$type)->where('is_active',1)->first();
                if(!$typeRow)throw new InvalidArgumentException('Jenis tidak dikenali ('.DB::table('document_types')->where('is_active',1)->orderBy('sort_order')->pluck('code')->implode('|').').');
                $old=DB::table('dokumen')->where('no_surat',$number)->first();
                if($old)return $this->success('create',$old,false);
                $subject=$this->field($request,'perihal');$recipient=$this->field($request,'penerima');
                $date=$this->field($request,'tanggal_dokumen');$position=$this->field($request,'jabatan_ttd')?:$this->field($request,'jabatan');
                $signer=$this->field($request,'penandatangan')?:$actor->display_name;
                foreach([$subject,$recipient,$position,$signer] as $value)if($value===''||strlen($value)>255)throw new InvalidArgumentException('Isian dokumen tidak valid.');
                if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$date,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))throw new InvalidArgumentException('Tanggal dokumen tidak valid.');
                if($request->hasFile('pdf'))$pdf->validate($request->file('pdf'));
                [$doc,$created]=DB::transaction(function()use($number,$type,$typeRow,$subject,$recipient,$date,$position,$signer,$actor,$ip,$request,$pdf,&$newFile){
                    DB::select('SELECT pg_advisory_xact_lock(7310001)');
                    $old=DB::table('dokumen')->where('no_surat',$number)->first();
                    if($old)return [$old,false];
                    $sequence=null;
                    if((int)$typeRow->uses_sequence===1){
                        $sequence=preg_match('/^(\d+)/',$number,$m)?(int)$m[1]:(int)DB::table('dokumen')->where('jenis',$type)->max('nomor_urut')+1;
                    }
                    $secret=(string)config('verification.secret');
                    if(strlen($secret)<32)throw new RuntimeException('Secret not configured');
                    for($i=0;$i<5;$i++){
                        $token=hash_hmac('sha256',$number.$recipient.$date.bin2hex(random_bytes(16)),$secret);
                        $code=strtoupper(bin2hex(random_bytes(3)));
                        $insert=DB::selectOne("INSERT INTO dokumen (token,verification_code,nomor_urut,jenis,no_surat,perihal,penerima,tanggal_dokumen,penandatangan,jabatan,system_actor_id,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,'active') ON CONFLICT DO NOTHING RETURNING id",
                            [$token,$code,$sequence,$type,$number,$subject,$recipient,$date,$signer,$position,$actor->id]);
                        if($insert){
                            if($request->hasFile('pdf')){
                                $newFile=$pdf->store($request->file('pdf'));
                                DB::table('dokumen')->where('id',$insert->id)->update(['pdf_path'=>$newFile]);
                            }
                            $this->audit($actor->id,$insert->id,'create_doc','Membuat dokumen via API v1: '.$number,$ip);
                            return [DB::table('dokumen')->find($insert->id),true];
                        }
                        $old=DB::table('dokumen')->where('no_surat',$number)->first();if($old)return [$old,false];
                    }
                    throw new RuntimeException('Gagal membuat kode unik.');
                });
                return $this->success('create',$doc,$created);
            }
            $token=strtolower($this->field($request,'token'));$number=$this->field($request,'no_surat');
            if($token!==''&&(strlen($token)!==64||!ctype_xdigit($token)))throw new InvalidArgumentException('Format token tidak valid.');
            if($token===''&&$number==='')throw new InvalidArgumentException('Sertakan token atau nomor surat.');
            if($action==='replace_pdf')$pdf->validate($request->file('pdf'));
            $doc=DB::transaction(function()use($action,$token,$number,$actor,$ip,$request,$pdf,&$newFile){
                $row=$token!==''?DB::table('dokumen')->where('token',$token)->lockForUpdate()->first():null;
                if(!$row&&$number!=='')$row=DB::table('dokumen')->where('no_surat',$number)->lockForUpdate()->first();
                if(!$row)return null;
                if($action==='replace_pdf'){
                    $newFile=$pdf->store($request->file('pdf'));
                    DB::table('dokumen')->where('id',$row->id)->update(['pdf_path'=>$newFile]);
                    $this->audit($actor->id,$row->id,'replace_pdf','Mengganti PDF via API v1: '.$row->no_surat,$ip);
                    $previous=$row->pdf_path;
                    DB::afterCommit(fn()=>$pdf->deletePrivate($previous));
                }else{
                    $status=$action==='revoke'?'revoked':'active';
                    DB::table('dokumen')->where('id',$row->id)->update(['status'=>$status]);
                    $this->audit($actor->id,$row->id,$action==='revoke'?'revoke_document':'restore_document','Perubahan status via API v1: '.$row->no_surat,$ip);
                }
                return DB::table('dokumen')->find($row->id);
            });
            return $doc?$this->success($action,$doc):$this->error(404,'Dokumen tidak ditemukan.');
        }catch(InvalidArgumentException $e){
            if($newFile)$pdf->deletePrivate($newFile);
            return $this->error(400,$e->getMessage());
        }catch(Throwable $e){
            if($newFile)$pdf->deletePrivate($newFile);
            report($e);return $this->error(500,'Gagal menyimpan dokumen.');
        }
    }
    private function field(Request $r,string $key):string
    {
        $value=$r->input($key,'');if(!is_scalar($value)&&$value!==null)throw new InvalidArgumentException('Format input tidak valid.');
        return trim((string)$value);
    }
    private function audit(int $actor,int $document,string $action,string $description,string $ip):void
    {
        DB::table('activity_log')->insert(['system_actor_id'=>$actor,'staff_id'=>null,'action'=>$action,'dokumen_id'=>$document,'description'=>$description,'ip_address'=>$ip]);
    }
    private function error(int $status,string $message){return response()->json(['success'=>false,'message'=>$message],$status);}
    private function success(string $action,object $doc,?bool $created=null){
        $payload=['success'=>true,'action'=>$action];if($created!==null)$payload['created']=$created;
        $payload['data']=['id'=>(int)$doc->id,'no_surat'=>$doc->no_surat,'jenis'=>$doc->jenis,'token'=>$doc->token,
            'code_6digit'=>$doc->verification_code,'verification_code'=>$doc->verification_code,
            'verify_url'=>rtrim(config('app.url'),'/').'/index.php?token='.$doc->token,
            'status'=>$doc->status,'has_pdf'=>!empty($doc->pdf_path)];
        return response()->json($payload);
    }
}
