<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class StaffApiTest extends TestCase
{
    protected function setUp():void{
        parent::setUp();$this->assertSame('testing',app()->environment());$this->assertSame('verif_test',DB::connection()->getDatabaseName());
        DB::beginTransaction();config(['verification.max_api_attempts'=>1000]);
    }
    protected function tearDown():void{if(DB::transactionLevel()>0)DB::rollBack();parent::tearDown();}
    public function test_staff_contract_and_director_protection():void{
        $url='/api/v1/staf.php';$headers=['Authorization'=>'Bearer '.config('verification.api_token')];
        $nip='PILOT-'.bin2hex(random_bytes(5));$link=random_int(100000000,999999999);
        $base=['nip'=>$nip,'nama_lengkap'=>'Test Staff','jabatan'=>'Pengajar','email'=>'test-'.$nip.'@example.test','role'=>'staff','almutqon_user_id'=>$link];
        $this->postJson($url,['action'=>'upsert']+$base)->assertUnauthorized();
        $row=$this->postJson($url,['action'=>'upsert']+$base,$headers)->assertOk()->assertJsonPath('created',true)->json('data');
        $this->assertSame(['id','nip','nama_lengkap','role','is_active','almutqon_user_id'],array_keys($row));
        $this->postJson($url,['action'=>'upsert','nama_lengkap'=>'Changed']+$base,$headers)->assertOk()->assertJsonPath('created',false);
        $this->postJson($url,['action'=>'toggle','nip'=>$nip,'is_active'=>0],$headers)->assertOk()->assertJsonPath('data.is_active',0);
        $this->postJson($url,['action'=>'update_email','nip'=>$nip,'email'=>'changed@example.test'],$headers)->assertOk();
        $hash=password_hash('TestPass123',PASSWORD_DEFAULT);
        $this->postJson($url,['action'=>'update_password','nip'=>$nip,'password_hash'=>$hash],$headers)->assertOk()->assertJsonMissingPath('data.password');
        $this->assertSame($hash,DB::table('staff')->where('id',$row['id'])->value('password'));
        $this->postJson($url,['action'=>'update_profile','nip'=>$nip,'nama_lengkap'=>'Profile','email'=>'profile@example.test'],$headers)->assertOk()->assertJsonPath('data.nama_lengkap','Profile');
        $next='9890'.str_pad((string)random_int(1,999999),6,'0',STR_PAD_LEFT);
        $this->postJson($url,['action'=>'rename_id','nip'=>$next,'almutqon_user_id'=>$link],$headers)->assertOk()->assertJsonPath('data.nip',$next);
        $this->postJson($url,['action'=>'toggle','nip'=>'DIR-UJI'],$headers)->assertForbidden();
        $this->postJson($url,['action'=>'upsert','role'=>'direktur']+$base,$headers)->assertForbidden();
        $this->postJson($url,['action'=>'upsert','nip'=>'system-x']+$base,$headers)->assertForbidden();
        $this->postJson($url,['action'=>'update_password','nip'=>'DIR-UJI','password_hash'=>$hash],$headers)->assertForbidden();
    }
}
