<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use InvalidArgumentException;
use Throwable;

final class StaffApiController
{
    public function __invoke(Request $request)
    {
        $avatarFile=null;
        try{
            $action=$this->field($request,'action');
            if(!in_array($action,['upsert','toggle','rename_id','update_email','update_password','update_profile'],true))
                return $this->error(400,'Aksi tidak dikenali.');
            $nip=$this->field($request,'nip');
            if($nip===''||strlen($nip)>100)throw new InvalidArgumentException('NIP wajib diisi.');
            if(str_starts_with(strtoupper($nip),'SYSTEM-'))abort(403,'Akun sistem tidak bisa diubah.');
            $linkRaw=$this->field($request,'almutqon_user_id');
            if($linkRaw!==''&&(!ctype_digit($linkRaw)||filter_var($linkRaw,FILTER_VALIDATE_INT)===false))
                throw new InvalidArgumentException('Tautan ID tidak valid.');
            $link=(int)$linkRaw?:null;$legacy=$this->field($request,'legacy_nip');
            $actor=$request->attributes->get('system_actor');
            [$row,$created]=DB::transaction(function()use($request,$action,$nip,$link,$legacy,$actor,&$avatarFile){
                DB::select('SELECT pg_advisory_xact_lock(7310002)');
                $row=$link!==null?DB::table('staff')->where('almutqon_user_id',$link)->lockForUpdate()->first():null;
                $row??=DB::table('staff')->where('nip',$nip)->lockForUpdate()->first();
                if(!$row&&$legacy!=='')$row=DB::table('staff')->where('nip',$legacy)->lockForUpdate()->first();
                if($row&&str_starts_with(strtoupper($row->nip),'SYSTEM-'))abort(403,'Akun sistem tidak bisa diubah.');
                if($row&&$link!==null&&$row->almutqon_user_id!==null&&(int)$row->almutqon_user_id!==$link)
                    abort(409,'Tautan ID staff tidak cocok.');
                $created=null;$changes=[];$audit='staff_edit';
                if($action==='upsert'){
                    $name=$this->field($request,'nama_lengkap')?:$this->field($request,'nama');
                    $position=$this->field($request,'jabatan');$email=$this->email($request);
                    $role=$this->field($request,'role')?:'staff';
                    if($name===''||strlen($name)>255||$position===''||strlen($position)>255)throw new InvalidArgumentException('Nama atau jabatan tidak valid.');
                    if(!in_array($role,['staff','admin'],true)||$row?->role==='direktur')abort(403,'Peran direktur hanya lewat dashboard.');
                    $this->checkUnique($nip,$link,$row?->id);
                    $changes=['nip'=>$nip,'nama_lengkap'=>$name,'jabatan'=>$position,'email'=>$email,'role'=>$role,
                        'is_active'=>$request->has('is_active')?((int)$request->input('is_active')===1?1:0):1,'almutqon_user_id'=>$link];
                    $created=$row===null;
                    if($created){
                        $id=DB::table('staff')->insertGetId([...$changes,'password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);
                        $row=DB::table('staff')->find($id);$audit='staff_add';$changes=[];
                    }
                }elseif($action==='rename_id'){
                    if(!$row||$link===null||(int)$row->almutqon_user_id!==$link)abort(409,'Tautan staff belum cocok.');
                    if(!preg_match('/^[0-9]{2}90[0-9]{6}$/',$nip))throw new InvalidArgumentException('Format Staff ID baru tidak valid.');
                    $this->checkUnique($nip,$link,$row->id);$changes=['nip'=>$nip];
                }else{
                    if(!$row)abort(404,'Staff tidak ditemukan.');
                    if($row->role==='direktur'&&($action==='toggle'||$link===null||(int)$row->almutqon_user_id!==$link))
                        abort(403,'Baris direktur dilindungi.');
                    if($action==='toggle'){
                        $changes=['is_active'=>$request->has('is_active')?((int)$request->input('is_active')===1?1:0):((int)$row->is_active===1?0:1)];
                        if($request->boolean('hapus_tautan'))$changes['almutqon_user_id']=null;
                        $audit='staff_toggle';
                    }elseif($action==='update_email'){
                        $changes=['email'=>$this->email($request)];
                    }elseif($action==='update_password'){
                        $hash=$this->field($request,'password_hash');
                        if($hash===''||strlen($hash)>255||empty(password_get_info($hash)['algo']))throw new InvalidArgumentException('Hash password tidak valid.');
                        $changes=['password'=>$hash];$audit='staff_password';
                    }else{
                        $name=$this->field($request,'nama_lengkap');$email=$this->email($request);
                        if($name===''||strlen($name)>255)throw new InvalidArgumentException('Nama profil tidak valid.');
                        $changes=['nama_lengkap'=>$name,'email'=>$email];
                        if($request->hasFile('avatar')){
                            $file=$request->file('avatar');$map=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                            $mime=$file->getMimeType();
                            if(!$file->isValid()||$file->getSize()>1048576||!isset($map[$mime]))throw new InvalidArgumentException('Avatar tidak valid.');
                            $dir=config('verification.avatar_dir');
                            if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))throw new \RuntimeException('Avatar storage unavailable.');
                            $filename='av_api_'.(int)$row->id.'_'.bin2hex(random_bytes(12)).'.'.$map[$mime];
                            $file->move($dir,$filename);$avatarFile=$dir.'/'.$filename;$changes['avatar']='assets/avatars/'.$filename;
                            // Keep the old avatar until a separate storage reconciliation confirms it is unreferenced.
                        }
                    }
                }
                if($changes)DB::table('staff')->where('id',$row->id)->update($changes);
                DB::table('activity_log')->insert(['staff_id'=>null,'system_actor_id'=>$actor->id,'action'=>$audit,'dokumen_id'=>null,
                    'description'=>'Perubahan staff via API v1: '.$nip,'ip_address'=>$request->ip()??'unknown']);
                return [DB::table('staff')->find($row->id),$created];
            });
            $result=['success'=>true,'action'=>$action];if($created!==null)$result['created']=$created;
            $result['data']=['id'=>(int)$row->id,'nip'=>$row->nip,'nama_lengkap'=>$row->nama_lengkap,'role'=>$row->role,
                'is_active'=>(int)$row->is_active,'almutqon_user_id'=>$row->almutqon_user_id===null?null:(int)$row->almutqon_user_id];
            return response()->json($result);
        }catch(InvalidArgumentException $e){if($avatarFile)@unlink($avatarFile);return $this->error(400,$e->getMessage());}
        catch(HttpExceptionInterface $e){if($avatarFile)@unlink($avatarFile);return $this->error($e->getStatusCode(),$e->getMessage());}
        catch(Throwable $e){if($avatarFile)@unlink($avatarFile);report($e);return $this->error(500,'Gagal menyimpan data staff.');}
    }

    private function field(Request $r,string $key):string{
        $v=$r->input($key,'');if(!is_scalar($v)&&$v!==null)throw new InvalidArgumentException('Format input tidak valid.');
        return trim((string)$v);
    }
    private function email(Request $r):string{
        $email=$this->field($r,'email');if(strlen($email)>255||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Email tidak valid.');return $email;
    }
    private function checkUnique(string $nip,?int $link,?int $id):void{
        $q=DB::table('staff')->where(fn($q)=>$q->where('nip',$nip)->when($link!==null,fn($q)=>$q->orWhere('almutqon_user_id',$link)));
        if($id!==null)$q->where('id','<>',$id);
        if($q->exists())abort(409,'NIP atau tautan ID sudah dipakai.');
    }
    private function error(int $status,string $message){return response()->json(['success'=>false,'message'=>$message],$status);}
}
