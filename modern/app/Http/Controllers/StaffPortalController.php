<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Verification\RateGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class StaffPortalController
{
    public function login(Request $request, RateGate $gate): RedirectResponse
    {
        if ($request->input('action') === 'logout') {
            return $this->logout($request);
        }
        $input = $request->validate([
            'nip' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:1024'],
        ]);
        $ip = $request->ip() ?? 'unknown';
        // Reserve before checking credentials so simultaneous attempts share the same limit.
        $attempt = $gate->reserve('login_failed', $ip, config('staff.max_attempts'), config('staff.window_seconds'));
        if ($attempt === null) {
            return redirect()->route('staff.login')->withErrors(['nip'=>'Terlalu banyak percobaan. Coba lagi nanti.']);
        }
        $staff = DB::table('staff')->where('nip', $input['nip'])->where('is_active', 1)->first();
        $valid = $staff && password_verify($input['password'], (string) $staff->password);
        DB::table('activity_log')->insert([
            'staff_id' => $valid ? $staff->id : null,
            'action' => $valid ? 'login' : 'login_failed',
            'description' => $valid ? 'Staff login berhasil' : 'Percobaan login gagal',
            'ip_address' => $ip,
        ]);
        if (!$valid) {
            return redirect()->route('staff.login')->withErrors(['nip'=>'ID pengguna atau kata sandi salah.']);
        }
        DB::table('rate_limits')->where('id', $attempt)->delete();
        $request->session()->regenerate(true);
        $request->session()->put('staff_id', $staff->id);

        return redirect()->route('staff.dashboard');
    }

    public function dashboard(Request $request): Response|RedirectResponse
    {
        $staff = DB::table('staff')->where('id', $request->session()->get('staff_id'))
            ->where('is_active', 1)->first(['id', 'nama_lengkap', 'jabatan']);
        if (!$staff) {
            return $this->logout($request);
        }
        $stats = DB::table('dokumen')->selectRaw("
            COUNT(*) FILTER (WHERE jenis = 'dokumen') AS total,
            COUNT(*) FILTER (WHERE jenis = 'invoice') AS invoices,
            COUNT(*) FILTER (WHERE jenis = 'dokumen' AND staff_id = ?) AS personal
        ", [$staff->id])->first();

        return response()->view('staff.dashboard', compact('staff', 'stats'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staff.login');
    }
}
