<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Verification\RateGate;
use App\Domain\Verification\PdfFiles;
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
            ->where('is_active', 1)->first(['id', 'nama_lengkap', 'jabatan', 'role']);
        if (!$staff) {
            return $this->logout($request);
        }
        $stats = DB::table('dokumen')->selectRaw("
            COUNT(*) FILTER (WHERE jenis = 'dokumen') AS total,
            COUNT(*) FILTER (WHERE jenis = 'invoice') AS invoices,
            COUNT(*) FILTER (WHERE jenis = 'dokumen' AND staff_id = ?) AS personal
        ", [$staff->id])->first();

        $q=trim((string)$request->query('q',''));
        $status=$request->query('status','');
        if(!in_array($status,['active','revoked'],true))$status='';
        $documents=DB::table('dokumen as d')->leftJoin('staff as s','s.id','=','d.staff_id')
            ->leftJoin('system_actors as sa','sa.id','=','d.system_actor_id')->where('d.jenis','dokumen')
            ->when($q!=='',fn($query)=>$query->where(fn($query)=>$query->where('d.no_surat','ilike','%'.$q.'%')
                ->orWhere('d.perihal','ilike','%'.$q.'%')->orWhere('d.penerima','ilike','%'.$q.'%')))
            ->when($status!=='',fn($query)=>$query->where('d.status',$status))
            ->orderByDesc('d.created_at')->orderByDesc('d.id')
            ->select('d.*',DB::raw("COALESCE(s.nama_lengkap, sa.display_name) AS staff_name"))
            ->paginate(10)->withQueryString();
        return response()->view('staff.dashboard', compact('staff', 'stats','documents','q','status'))
            ->header('Cache-Control', 'private, no-store');
    }


    public function manageDocuments(Request $request, PdfFiles $pdf, RateGate $gate): RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))->where('is_active',1)->first(['id','role']);
        if(!$staff)return redirect()->route('staff.login');
        $admin=in_array($staff->role,['admin','direktur'],true);
        $action=$request->input('action');
        if(!is_string($action)||!in_array($action,['upload_pdf','revoke_document','restore_document','delete_document'],true))abort(400);
        $data=$request->validate(['doc_id'=>['required','integer','min:1'],'file_surat'=>['nullable','file']]);
        $doc=DB::table('dokumen')->where('id',$data['doc_id'])->where('jenis','dokumen')->first();
        abort_unless($doc,404);
        if($action==='upload_pdf'){
            if(!$admin&&(int)$doc->staff_id!==(int)$staff->id)abort(403);
            if(!$gate->allow('upload_attempt',$request->ip()??'unknown',10,60))return back()->withErrors(['file_surat'=>'Terlalu banyak unggahan dalam waktu singkat.']);
            $request->validate(['file_surat'=>['required','file']]);$pdf->validate($request->file('file_surat'));
            $stored=$pdf->store($request->file('file_surat'));
            try{
                DB::transaction(function()use($staff,$doc,$stored,$request):void{
                    DB::table('dokumen')->where('id',$doc->id)->update(['pdf_path'=>$stored]);
                    DB::table('activity_log')->insert(['staff_id'=>$staff->id,'system_actor_id'=>null,'action'=>'upload_pdf','dokumen_id'=>$doc->id,
                        'description'=>'Mengupload PDF untuk dokumen ID: '.$doc->id,'ip_address'=>$request->ip()??'unknown']);
                });
            }catch(\Throwable $e){$pdf->deletePrivate($stored);throw $e;}
            if($doc->pdf_path)$pdf->deletePrivate($doc->pdf_path);
            return back()->with('success','File PDF berhasil diupload.');
        }
        abort_unless($admin,403);
        if($action==='delete_document'){
            DB::transaction(function()use($staff,$doc,$request):void{
                DB::table('activity_log')->insert(['staff_id'=>$staff->id,'system_actor_id'=>null,'action'=>'delete_document','dokumen_id'=>null,
                    'description'=>'Menghapus dokumen: '.$doc->no_surat,'ip_address'=>$request->ip()??'unknown']);
                DB::table('dokumen')->where('id',$doc->id)->delete();
            });
            $pdf->deletePrivate($doc->pdf_path);
            return back()->with('success','Dokumen berhasil dihapus.');
        }
        $newStatus=$action==='revoke_document'?'revoked':'active';
        DB::transaction(function()use($staff,$doc,$request,$newStatus,$action):void{
            DB::table('dokumen')->where('id',$doc->id)->update(['status'=>$newStatus]);
            DB::table('activity_log')->insert(['staff_id'=>$staff->id,'system_actor_id'=>null,'action'=>$action,'dokumen_id'=>$doc->id,
                'description'=>($newStatus==='revoked'?'Mencabut':'Mengaktifkan kembali').' dokumen ID: '.$doc->id,'ip_address'=>$request->ip()??'unknown']);
        });
        return back()->with('success',$newStatus==='revoked'?'Dokumen berhasil dicabut.':'Dokumen berhasil diaktifkan kembali.');
    }

    private function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staff.login');
    }
}
