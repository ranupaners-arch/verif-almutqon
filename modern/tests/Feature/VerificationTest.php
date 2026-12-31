<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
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
                ->assertSee('capture="environment"', false)->assertSee('data-scan-start', false)
                ->assertSee('data-scan-stop', false)->assertSee('<video', false)->assertSee('scan.mjs')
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
    public function test_staff_document_ui_enforces_upload_ownership_and_admin_actions(): void
    {
        $dir=sys_get_temp_dir().'/verif-staff-'.bin2hex(random_bytes(8));mkdir($dir,0700,true);
        config(['staff.max_attempts'=>20]);$this->withServerVariables(['REMOTE_ADDR'=>'198.51.100.20']);
        config(['verification.upload_dir'=>$dir,'verification.max_upload_bytes'=>10485760]);
        $makeStaff=fn(string $role,string $suffix)=>(int)DB::table('staff')->insertGetId([
            'nip'=>'PILOT-'.$suffix,'nama_lengkap'=>'Pilot '.$suffix,'jabatan'=>'Pengajar',
            'email'=>$suffix.'@example.test','role'=>$role,'is_active'=>1,'password'=>password_hash('synthetic-password',PASSWORD_BCRYPT),
        ]);
        $teacher=$makeStaff('staff','teacher');$other=$makeStaff('staff','other');$admin=$makeStaff('admin','admin');
        $makeDocument=fn(int $staff,string $number)=>(int)DB::table('dokumen')->insertGetId([
            'token'=>bin2hex(random_bytes(32)),'verification_code'=>strtoupper(bin2hex(random_bytes(3))),
            'jenis'=>'dokumen','no_surat'=>$number,'perihal'=>'Pilot document','penerima'=>'Synthetic User',
            'tanggal_dokumen'=>'2026-12-30','penandatangan'=>'Pilot','jabatan'=>'Pengajar','staff_id'=>$staff,
        ]);
        $mine=$makeDocument($teacher,'PILOT-OWN-'.bin2hex(random_bytes(3)));
        $theirs=$makeDocument($other,'PILOT-OTHER-'.bin2hex(random_bytes(3)));
        $invoice=(int)DB::table('dokumen')->insertGetId(['token'=>bin2hex(random_bytes(32)),
            'verification_code'=>strtoupper(bin2hex(random_bytes(3))),'jenis'=>'invoice','no_surat'=>'INV-PILOT-'.bin2hex(random_bytes(3)),
            'perihal'=>'Synthetic invoice','penerima'=>'Synthetic User','tanggal_dokumen'=>'2026-12-30',
            'penandatangan'=>'Finance','jabatan'=>'Admin','staff_id'=>$other]);
        try{
            $this->post('/staff.php',['nip'=>'PILOT-teacher','password'=>'synthetic-password'])->assertRedirect(route('staff.dashboard'));
            $this->get('/dashboard.php')->assertOk()->assertSee('Riwayat Dokumen')->assertSee('Buat Dokumen Baru')->assertSee('Upload PDF')->assertSee('Dokumen Anda')->assertSee('Dashboard')->assertSee('Rekap Nomor')->assertSee('Data Invoice')->assertSee('Keluar');
            $this->get('/data_invoice.php')->assertOk()->assertSee('Data Invoice')->assertSee('Synthetic invoice');
            $this->get('/audit_log.php')->assertForbidden();
            $this->post('/data_invoice.php',['doc_id'=>$invoice])->assertForbidden();
            $number='PILOT-CREATED-'.bin2hex(random_bytes(3));
            $this->post('/dashboard.php',['action'=>'create_document','no_surat'=>$number,'perihal'=>'Synthetic operator test',
                'penerima'=>'Synthetic Recipient','tanggal_dokumen'=>'2026-12-30','jabatan_ttd'=>'Pengajar'])->assertSessionHas('success');
            $created=DB::table('dokumen')->where('no_surat',$number)->first();
            $this->assertNotNull($created);$this->assertSame((string)$teacher,(string)$created->staff_id);
            $this->assertSame(64,strlen($created->token));$this->assertSame(6,strlen($created->verification_code));
            $this->get('/dashboard.php')->assertOk()->assertSee('QR Code Verifikasi')->assertSee($created->verification_code);
            $pdf=UploadedFile::fake()->createWithContent('pilot.pdf',"%PDF-1.4\\n%%EOF");
            $this->post('/dashboard.php',['action'=>'upload_pdf','doc_id'=>$mine,'file_surat'=>$pdf])->assertSessionHas('success');
            $this->assertNotNull(DB::table('dokumen')->where('id',$mine)->value('pdf_path'));
            $this->post('/dashboard.php',['action'=>'upload_pdf','doc_id'=>$theirs,
                'file_surat'=>UploadedFile::fake()->createWithContent('blocked.pdf',"%PDF-1.4\\n%%EOF")])->assertForbidden();
            $this->post('/dashboard.php',['action'=>'revoke_document','doc_id'=>$mine])->assertForbidden();
            $this->post('/staff.php',['action'=>'logout'])->assertSessionMissing('staff_id');
            $this->post('/staff.php',['nip'=>'PILOT-admin','password'=>'synthetic-password'])->assertRedirect(route('staff.dashboard'));
            $this->get('/audit_log.php')->assertOk()->assertSee('Jejak Audit')->assertSee('create_doc');
            $this->get('/manage_staff.php')->assertOk()->assertSee('Manajemen staf');
            $newNip='PILOT-NEW-'.bin2hex(random_bytes(3));
            $this->post('/manage_staff.php',['action'=>'add','nip'=>$newNip,'nama_lengkap'=>'Synthetic New Staff',
                'jabatan'=>'Pengajar','email'=>$newNip.'@example.test','role'=>'staff','password'=>'synthetic123'])->assertSessionHas('success');
            $this->assertTrue(password_verify('synthetic123',(string)DB::table('staff')->where('nip',$newNip)->value('password')));
            $this->post('/manage_staff.php',['action'=>'add','nip'=>'PILOT-DIR-'.bin2hex(random_bytes(3)),
                'nama_lengkap'=>'Denied Director','jabatan'=>'Direktur','email'=>'denied@example.test','role'=>'direktur','password'=>'synthetic123'])->assertForbidden();
            $this->post('/manage_staff.php',['action'=>'toggle_status','staff_id'=>$other])->assertForbidden();
            $this->post('/manage_staff.php',['action'=>'reset_password','staff_id'=>$other,'new_password'=>'newpass123'])->assertForbidden();
            $this->post('/dashboard.php',['action'=>'revoke_document','doc_id'=>$mine])->assertSessionHas('success');
            $this->assertSame('revoked',DB::table('dokumen')->where('id',$mine)->value('status'));
            $this->post('/dashboard.php',['action'=>'delete_document','doc_id'=>$theirs])->assertSessionHas('success');
            $this->assertFalse(DB::table('dokumen')->where('id',$theirs)->exists());
            $this->post('/data_invoice.php',['doc_id'=>$invoice])->assertSessionHas('success');
            $this->assertFalse(DB::table('dokumen')->where('id',$invoice)->exists());
        }finally{
            foreach(glob($dir.'/*')?:[] as $file)unlink($file);
            if(is_dir($dir))rmdir($dir);
        }
    }

    public function test_staff_profile_password_and_gated_recovery_use_synthetic_accounts(): void
    {
        $dir=sys_get_temp_dir().'/verif-avatar-'.bin2hex(random_bytes(8));mkdir($dir,0700,true);
        config(['verification.avatar_dir'=>$dir,'staff.max_attempts'=>20,'staff.recovery_enabled'=>false]);
        $this->withServerVariables(['REMOTE_ADDR'=>'198.51.100.35']);
        $make=fn(string $nip,string $email)=>(int)DB::table('staff')->insertGetId([
            'nip'=>$nip,'nama_lengkap'=>'Pilot Staff','jabatan'=>'Pengajar','email'=>$email,
            'role'=>'staff','is_active'=>1,'password'=>password_hash('synthetic-password',PASSWORD_BCRYPT),
        ]);
        $id=$make('PILOT-PROFILE','profile@example.test');
        $other=$make('PILOT-OTHER-EMAIL','other@example.test');
        try{
            $this->post('/staff.php',['nip'=>'PILOT-PROFILE','password'=>'synthetic-password'])->assertRedirect(route('staff.dashboard'));
            $this->get('/profil.php')->assertOk()->assertSee('Profil staf')->assertSee('profile@example.test');
            $this->post('/profil.php',['action'=>'save_name','nama_lengkap'=>'Updated Pilot'])->assertSessionHas('success');
            $this->assertSame('Updated Pilot',DB::table('staff')->where('id',$id)->value('nama_lengkap'));
            $this->post('/profil.php',['action'=>'save_email','email_baru'=>'other@example.test','password_lama'=>'bad-password'])->assertSessionHasErrors('password_lama');
            $this->post('/profil.php',['action'=>'save_email','email_baru'=>'other@example.test','password_lama'=>'synthetic-password'])->assertSessionHasErrors('email_baru');
            $this->post('/profil.php',['action'=>'save_email','email_baru'=>'new-profile@example.test','password_lama'=>'synthetic-password'])->assertSessionHas('success');
            $this->assertSame('new-profile@example.test',DB::table('staff')->where('id',$id)->value('email'));
            $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+nm4sAAAAASUVORK5CYII=');
            $this->post('/api/avatar.php',['avatar'=>UploadedFile::fake()->createWithContent('avatar.png',$png)])->assertSessionHas('success');
            $avatar=DB::table('staff')->where('id',$id)->value('avatar');
            $this->assertStringStartsWith('assets/avatars/av_'.$id.'_',$avatar);
            $this->assertFileExists($dir.'/'.basename($avatar));
            $this->get('/'.$avatar)->assertOk()->assertHeader('Content-Type','image/png');
            $this->post('/api/avatar.php',['avatar'=>UploadedFile::fake()->create('bad.txt',1,'text/plain')])->assertSessionHasErrors('avatar');
            $this->get('/change_password.php')->assertOk()->assertSee('Password lama');
            $this->post('/change_password.php',['password_lama'=>'wrong','password_baru'=>'replacement123','password_konfirmasi'=>'replacement123'])->assertSessionHasErrors('password_lama');
            $this->post('/change_password.php',['password_lama'=>'synthetic-password','password_baru'=>'replacement123','password_konfirmasi'=>'replacement123'])->assertSessionHas('success');
            $this->assertTrue(password_verify('replacement123',(string)DB::table('staff')->where('id',$id)->value('password')));
            $this->get('/lupa_password.php')->assertOk()->assertSee('belum tersedia');
            \Illuminate\Support\Facades\Mail::fake();
            $this->post('/lupa_password.php',['email'=>'new-profile@example.test'])->assertOk()->assertSee('belum tersedia');
            config(['staff.recovery_enabled'=>true,'staff.max_reset_attempts'=>20]);
            $this->post('/lupa_password.php',['email'=>'new-profile@example.test'])->assertOk()->assertSee('link reset sudah dikirim');
            $this->assertTrue(DB::table('password_resets')->where('email','new-profile@example.test')->exists());
            $token=bin2hex(random_bytes(32));
            $resetId=DB::table('password_resets')->insertGetId(['email'=>'new-profile@example.test','token'=>hash('sha256',$token),'expires_at'=>now()->addMinutes(30),'used'=>0]);
            $this->get('/reset_password.php?token='.$token)->assertOk()->assertSee('Buat password baru');
            $this->post('/reset_password.php',['token'=>$token,'password'=>'resetpass123','konfirmasi_password'=>'resetpass123'])->assertRedirect(route('staff.login'));
            $this->assertTrue(password_verify('resetpass123',(string)DB::table('staff')->where('id',$id)->value('password')));
            $this->assertSame(1,(int)DB::table('password_resets')->where('id',$resetId)->value('used'));
            $this->post('/reset_password.php',['token'=>$token,'password'=>'replaypass123','konfirmasi_password'=>'replaypass123'])->assertSessionHasErrors('token');
            $this->assertTrue(DB::table('activity_log')->where('staff_id',$id)->whereIn('action',['change_name','change_email','change_avatar','change_password','reset_password'])->exists());
        }finally{
            foreach(glob($dir.'/*')?:[] as $file)unlink($file);
            if(is_dir($dir))rmdir($dir);
        }
    }

    public function test_staff_number_recap_handles_large_ranges_and_excludes_invoices(): void
    {
        config(['staff.max_attempts'=>20]);
        $this->withServerVariables(['REMOTE_ADDR'=>'198.51.100.77']);
        $staff=(int)DB::table('staff')->insertGetId(['nip'=>'PILOT-RECAP','nama_lengkap'=>'Recap Pilot',
            'jabatan'=>'Pengajar','email'=>'recap@example.test','role'=>'staff','is_active'=>1,
            'password'=>password_hash('synthetic-password',PASSWORD_BCRYPT)]);
        foreach([[1,'PILOT-NUM-001','active'],[3,'PILOT-NUM-003','revoked']] as [$number,$no,$status]){
            DB::table('dokumen')->insert(['token'=>bin2hex(random_bytes(32)),'verification_code'=>strtoupper(bin2hex(random_bytes(3))),
                'nomor_urut'=>$number,'jenis'=>'dokumen','no_surat'=>$no,'perihal'=>'Synthetic recap row',
                'penerima'=>'Test','tanggal_dokumen'=>'2026-12-30','penandatangan'=>'Recap Pilot',
                'jabatan'=>'Pengajar','staff_id'=>$staff,'status'=>$status]);
        }
        DB::table('dokumen')->insert(['token'=>bin2hex(random_bytes(32)),'verification_code'=>strtoupper(bin2hex(random_bytes(3))),
            'jenis'=>'invoice','no_surat'=>'PILOT-INVOICE-NO-RECAP','perihal'=>'Synthetic invoice',
            'penerima'=>'Test','tanggal_dokumen'=>'2026-12-30','penandatangan'=>'Finance','jabatan'=>'Admin','staff_id'=>$staff]);
        $this->post('/staff.php',['nip'=>'PILOT-RECAP','password'=>'synthetic-password'])->assertRedirect(route('staff.dashboard'));
        $this->get('/rekap_nomor.php')->assertOk()->assertSee('Rekap nomor dokumen')
            ->assertSee('#003')->assertSee('PILOT-NUM-001')->assertSee('PILOT-NUM-003')
            ->assertSee('Rentang nomor terlalu besar')->assertSee('Lompat / belum terpakai')
            ->assertDontSee('PILOT-INVOICE-NO-RECAP');
    }

    public function test_staff_number_recap_keeps_all_documents_with_duplicate_numbers(): void
    {
        config(['staff.max_attempts'=>20]);
        $this->withServerVariables(['REMOTE_ADDR'=>'198.51.100.78']);
        $nip='PILOT-DUP-'.bin2hex(random_bytes(3));
        $staff=(int)DB::table('staff')->insertGetId([
            'nip'=>$nip,'nama_lengkap'=>'Duplicate Recap Pilot','jabatan'=>'Pengajar',
            'email'=>$nip.'@example.test','role'=>'staff','is_active'=>1,
            'password'=>password_hash('synthetic-password',PASSWORD_BCRYPT),
        ]);
        $suffix=bin2hex(random_bytes(3));
        foreach (['PILOT-DUP-A-'.$suffix,'PILOT-DUP-B-'.$suffix] as $number) {
            DB::table('dokumen')->insert([
                'token'=>bin2hex(random_bytes(32)),
                'verification_code'=>strtoupper(bin2hex(random_bytes(3))),
                'nomor_urut'=>1,'jenis'=>'dokumen','no_surat'=>$number,
                'perihal'=>'Synthetic duplicate number','penerima'=>'Test',
                'tanggal_dokumen'=>'2026-12-30','penandatangan'=>'Recap Pilot',
                'jabatan'=>'Pengajar','staff_id'=>$staff,'status'=>'active',
            ]);
        }
        DB::table('dokumen')->insert([
            'token'=>bin2hex(random_bytes(32)),
            'verification_code'=>strtoupper(bin2hex(random_bytes(3))),
            'jenis'=>'invoice','no_surat'=>'PILOT-DUP-INVOICE-'.$suffix,
            'perihal'=>'Synthetic invoice','penerima'=>'Test',
            'tanggal_dokumen'=>'2026-12-30','penandatangan'=>'Finance',
            'jabatan'=>'Admin','staff_id'=>$staff,
        ]);

        $this->post('/staff.php',[
            'nip'=>$nip,'password'=>'synthetic-password',
        ])->assertRedirect(route('staff.dashboard'));

        $response=$this->get('/rekap_nomor.php')->assertOk()
            ->assertSeeInOrder(['PILOT-DUP-A-'.$suffix,'PILOT-DUP-B-'.$suffix])
            ->assertDontSee('PILOT-DUP-INVOICE-'.$suffix);
        $this->assertSame(2,substr_count($response->getContent(),'PILOT-DUP-A-'.$suffix)+substr_count($response->getContent(),'PILOT-DUP-B-'.$suffix));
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
        $this->get('/dashboard.php')->assertOk()->assertSee('Pilot Staff')->assertSee('Dokumen Anda');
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
