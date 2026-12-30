<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class VerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing',app()->environment());
        $this->assertSame('verif_test',DB::connection()->getDatabaseName());
        DB::beginTransaction();
    }
    protected function tearDown(): void
    {
        if(DB::transactionLevel()>0) DB::rollBack();
        parent::tearDown();
    }
    public function test_scan_and_manual_lookup_share_the_verification_page(): void
    {
        foreach (['/', '/index.php'] as $path) {
            $this->get($path)->assertOk()->assertSee('id="scan"', false)
                ->assertSee('capture="environment"', false)->assertSee('scan.mjs')
                ->assertSee('name="code"', false);
        }
    }

    public function test_lookup_token_code_revocation_and_privacy(): void
    {
        $token=bin2hex(random_bytes(32));$code=strtoupper(bin2hex(random_bytes(3)));
        $id=DB::table('dokumen')->insertGetId([
            'token'=>$token,'verification_code'=>$code,'jenis'=>'invoice','no_surat'=>'PILOT-'.$code,
            'perihal'=>'TEST RECEIPT','penerima'=>'PRIVATE RECIPIENT','tanggal_dokumen'=>'2026-01-01',
            'penandatangan'=>'Test','jabatan'=>'Admin','pdf_path'=>'secret-file.pdf',
        ]);
        $this->get('/index.php?code='.$code)->assertOk()->assertSee('Dokumen Sah')->assertSee('P****** R********')
            ->assertDontSee('PRIVATE RECIPIENT')->assertDontSee($token)->assertDontSee('secret-file.pdf');
        $this->get('/index.php?token='.$token)->assertOk()->assertSee('PRIVATE RECIPIENT')->assertDontSee('secret-file.pdf');
        DB::table('dokumen')->where('id',$id)->update(['status'=>'revoked']);
        $this->get('/index.php?token='.$token)->assertOk()->assertSee('dicabut')->assertDontSee('PRIVATE RECIPIENT');
    }
    public function test_rate_limit_and_invalid_token(): void
    {
        config(['verification.max_attempts'=>1]);
        DB::table('rate_limits')->where('action','public_verify')->where('identifier','127.0.0.1')->delete();
        $this->get('/index.php?token=bad')->assertOk()->assertSee('Format token tidak valid');
        $this->get('/index.php?token=bad')->assertStatus(429);
    }

    public function test_staff_portal_login_logout_and_deactivation(): void
    {
        config(['staff.max_attempts' => 2]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.41']);
        $nip = 'P'.bin2hex(random_bytes(4));
        $credentials = ['nip'=>$nip, 'password'=>'synthetic-password'];
        $id = DB::table('staff')->insertGetId([
            'nip'=>$nip, 'nama_lengkap'=>'Pilot Staff', 'jabatan'=>'Pengajar',
            'email'=>$nip.'@example.test', 'role'=>'staff', 'is_active'=>1,
            'password'=>password_hash($credentials['password'], PASSWORD_BCRYPT),
        ]);
        $this->get('/')->assertSee(route('staff.login'));
        $this->get('/dashboard.php')->assertRedirect(route('staff.login'));
        $this->get('/staff.php')->assertOk()->assertSee('name="nip"', false);
        $this->post('/staff.php', ['password'=>'wrong'] + $credentials)->assertSessionHasErrors('nip');
        $this->post('/staff.php', $credentials)->assertRedirect(route('staff.dashboard'));
        $this->get('/dashboard.php')->assertOk()->assertSee('Pilot Staff')->assertSee('Dokumen saya');
        $this->post('/staff.php', ['action'=>'logout'])->assertSessionMissing('staff_id');
        $this->post('/staff.php', $credentials)->assertRedirect(route('staff.dashboard'));
        DB::table('staff')->where('id', $id)->update(['is_active'=>0]);
        $this->get('/dashboard.php')->assertRedirect(route('staff.login'))->assertSessionMissing('staff_id');
        $this->post('/staff.php', $credentials)->assertSessionHasErrors('nip');
        $this->post('/staff.php', $credentials)->assertSessionHasErrors([
            'nip' => 'Terlalu banyak percobaan. Coba lagi nanti.',
        ]);
    }
}
