<?php
namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AccountUiRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('verif_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    public function test_profile_and_password_keep_legacy_controls_and_laravel_routes(): void
    {
        // The legacy rate-limit suite deliberately fills the loopback bucket first.
        // Give this independent UI fixture its own documentation-only address.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.79']);
        config(['staff.recovery_enabled' => true]);
        $id = DB::table('staff')->insertGetId([
            'nip' => 'SYNTHETIC-ACCOUNT-'.bin2hex(random_bytes(3)),
            'nama_lengkap' => 'Synthetic Staff', 'jabatan' => 'Pengajar',
            'email' => 'staff-'.bin2hex(random_bytes(4)).'@example.test',
            'role' => 'staff', 'is_active' => 1,
            'password' => password_hash('synthetic-password', PASSWORD_BCRYPT),
        ]);
        $this->post('/staff.php', [
            'nip' => DB::table('staff')->where('id', $id)->value('nip'),
            'password' => 'synthetic-password',
        ])->assertRedirect(route('staff.dashboard'));

        $this->get('/profil.php')->assertOk()
            ->assertSee('profile-card')->assertSee('Profil staf')
            ->assertSee('Ganti Avatar')->assertSee('Simpan Nama')->assertSee('Simpan Email')
            ->assertSee(route('staff.password'))->assertSee('Lupa password');
        $this->get('/change_password.php')->assertOk()
            ->assertSee('name="password_lama"', false)
            ->assertSee('name="password_baru"', false)
            ->assertSee('name="password_konfirmasi"', false)
            ->assertSee('strength-bar')->assertSee('match-text')
            ->assertSee('Tips Keamanan');
    }
}
