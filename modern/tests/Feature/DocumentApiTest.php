<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class DocumentApiTest extends TestCase
{
    private string $dir;
    protected function setUp():void{
        parent::setUp();$this->assertSame('testing',app()->environment());
        $this->assertSame('verif_test',DB::connection()->getDatabaseName());DB::beginTransaction();
        $this->dir=sys_get_temp_dir().'/verif-pilot-'.bin2hex(random_bytes(8));mkdir($this->dir,0700,true);
        config(['verification.upload_dir'=>$this->dir,'verification.max_api_attempts'=>1000,'verification.max_attempts'=>1000]);
    }
    protected function tearDown():void{
        if(DB::transactionLevel()>0)DB::rollBack();
        foreach(glob($this->dir.'/*')?:[] as $f)unlink($f);rmdir($this->dir);parent::tearDown();
    }
    public function test_document_contract_pdf_and_signed_download():void{
        $url='/api/v1/dokumen.php';$headers=['Authorization'=>'Bearer '.config('verification.api_token')];
        $this->getJson($url,$headers)->assertStatus(405);
        $this->postJson($url,['action'=>'create'])->assertUnauthorized();
        $fields=['action'=>'create','jenis'=>'invoice','no_surat'=>'PILOT-'.bin2hex(random_bytes(5)),
            'perihal'=>'Invoice test','penerima'=>'Test Recipient','tanggal_dokumen'=>'2026-12-30','jabatan_ttd'=>'Finance'];
        $first=$this->postJson($url,$fields,$headers)->assertOk()->assertJsonPath('created',true)->json('data');
        $this->assertSame($first['code_6digit'],$first['verification_code']);
        $this->postJson($url,$fields,$headers)->assertOk()->assertJsonPath('created',false)->assertJsonPath('data.token',$first['token']);
        $file=UploadedFile::fake()->createWithContent('receipt.pdf',"%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
        $this->post($url,['action'=>'replace_pdf','token'=>$first['token'],'pdf'=>$file],$headers)->assertOk()->assertJsonPath('data.has_pdf',true);
        $id=$first['id'];$signature=hash_hmac('sha256','download:'.$id,config('verification.secret'));
        $this->get('/download.php?id='.$id)->assertForbidden();
        $this->get('/index.php?code='.$first['code_6digit'])->assertOk()->assertDontSee($signature)->assertDontSee('Test Recipient');
        $this->get('/index.php?token='.$first['token'])->assertOk()->assertSee($signature);
        $this->get('/download.php?id='.$id.'&t='.$signature)->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->postJson($url,['action'=>'revoke','token'=>$first['token']],$headers)->assertOk()->assertJsonPath('data.status','revoked');
        $this->get('/download.php?id='.$id.'&t='.$signature)->assertNotFound();
        $this->postJson($url,['action'=>'restore','token'=>$first['token']],$headers)->assertOk()->assertJsonPath('data.status','active');
        $this->get('/download.php?id='.$id.'&t='.$signature)->assertOk();
        $this->assertGreaterThanOrEqual(4,DB::table('activity_log')->where('dokumen_id',$id)->count());
    }
}
