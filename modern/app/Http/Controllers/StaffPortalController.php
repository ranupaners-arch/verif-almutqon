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




    public function audit(Request $request): Response|RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))
            ->where('is_active',1)->first(['id','nama_lengkap','role']);
        if(!$staff)return $this->logout($request);
        abort_unless(in_array($staff->role,['admin','direktur'],true),403);
        $q=trim((string)$request->query('q',''));$action=trim((string)$request->query('action',''));
        $logs=DB::table('activity_log as l')->leftJoin('staff as s','s.id','=','l.staff_id')
            ->leftJoin('system_actors as sa','sa.id','=','l.system_actor_id')
            ->when($q!=='',fn($query)=>$query->where(fn($query)=>$query->where('l.description','ilike','%'.$q.'%')
                ->orWhere('s.nama_lengkap','ilike','%'.$q.'%')->orWhere('sa.display_name','ilike','%'.$q.'%')))
            ->when($action!=='',fn($query)=>$query->where('l.action',$action))
            ->orderByDesc('l.created_at')->select('l.action','l.description','l.ip_address','l.created_at',
                DB::raw("COALESCE(s.nama_lengkap, sa.display_name, 'Sistem') AS actor_name"))->paginate(30)->withQueryString();
        $actions=DB::table('activity_log')->distinct()->orderBy('action')->pluck('action');
        return response()->view('staff.audit',compact('staff','logs','actions','q','action'))
            ->header('Cache-Control','private, no-store');
    }

    public function invoices(Request $request): Response|RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))
            ->where('is_active',1)->first(['id','nama_lengkap','role']);
        if(!$staff)return $this->logout($request);
        $invoices=DB::table('dokumen as d')->leftJoin('staff as s','s.id','=','d.staff_id')
            ->leftJoin('system_actors as sa','sa.id','=','d.system_actor_id')->where('d.jenis','invoice')
            ->orderByDesc('d.created_at')->orderByDesc('d.id')
            ->select('d.*',DB::raw("COALESCE(s.nama_lengkap, sa.display_name) AS staff_name"))->paginate(15);
        $total=DB::table('dokumen')->where('jenis','invoice')->count();
        return response()->view('staff.invoices',compact('staff','invoices','total'))
            ->header('Cache-Control','private, no-store');
    }

    public function deleteInvoice(Request $request, PdfFiles $pdf): RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))
            ->where('is_active',1)->first(['id','role']);
        if(!$staff)return $this->logout($request);
        abort_unless(in_array($staff->role,['admin','direktur'],true),403);
        $data=$request->validate(['doc_id'=>['required','integer','min:1']]);
        $invoice=DB::table('dokumen')->where('id',$data['doc_id'])->where('jenis','invoice')->first();
        abort_unless($invoice,404);
        DB::transaction(function()use($staff,$invoice,$request):void{
            DB::table('activity_log')->insert(['staff_id'=>$staff->id,'system_actor_id'=>null,'action'=>'delete_document',
                'dokumen_id'=>null,'description'=>'Menghapus invoice: '.$invoice->no_surat,'ip_address'=>$request->ip()??'unknown']);
            DB::table('dokumen')->where('id',$invoice->id)->delete();
        });
        $pdf->deletePrivate($invoice->pdf_path);
        return back()->with('success','Invoice berhasil dihapus.');
    }

    public function manageDocuments(Request $request, PdfFiles $pdf, RateGate $gate): RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))->where('is_active',1)->first(['id','role','nama_lengkap']);
        if(!$staff)return redirect()->route('staff.login');
        $admin=in_array($staff->role,['admin','direktur'],true);
        $action=$request->input('action');
        if(!is_string($action)||!in_array($action,['create_document','upload_pdf','revoke_document','restore_document','delete_document'],true))abort(400);
        if($action==='create_document'){
            $input=$request->validate(['no_surat'=>['required','string','max:255'],'perihal'=>['required','string','max:255'],
                'penerima'=>['required','string','max:255'],'tanggal_dokumen'=>['required','date_format:Y-m-d'],
                'jabatan_ttd'=>['required','string','max:255']]);
            $secret=(string)config('verification.secret');
            abort_if(strlen($secret)<32,503);
            try{
                DB::transaction(function()use($input,$staff,$secret,$request):void{
                    DB::select('SELECT pg_advisory_xact_lock(7310001)');
                    if(DB::table('dokumen')->where('no_surat',trim($input['no_surat']))->exists())
                        throw \Illuminate\Validation\ValidationException::withMessages(['no_surat'=>'Nomor surat sudah terdaftar.']);
                    $type=DB::table('document_types')->where('code','dokumen')->where('is_active',1)->first();
                    abort_unless($type,503);
                    $sequence=null;
                    if((int)$type->uses_sequence===1)$sequence=preg_match('/^(\\d+)/',trim($input['no_surat']),$m)
                        ?(int)$m[1]:(int)DB::table('dokumen')->where('jenis','dokumen')->max('nomor_urut')+1;
                    $token=hash_hmac('sha256',trim($input['no_surat']).trim($input['penerima']).$input['tanggal_dokumen'].bin2hex(random_bytes(16)),$secret);
                    $code=strtoupper(bin2hex(random_bytes(3)));
                    $id=DB::table('dokumen')->insertGetId(['token'=>$token,'verification_code'=>$code,'nomor_urut'=>$sequence,
                        'jenis'=>'dokumen','no_surat'=>trim($input['no_surat']),'perihal'=>trim($input['perihal']),
                        'penerima'=>trim($input['penerima']),'tanggal_dokumen'=>$input['tanggal_dokumen'],
                        'penandatangan'=>$staff->nama_lengkap,'jabatan'=>trim($input['jabatan_ttd']),'staff_id'=>$staff->id,'status'=>'active']);
                    DB::table('activity_log')->insert(['staff_id'=>$staff->id,'system_actor_id'=>null,'action'=>'create_doc',
                        'dokumen_id'=>$id,'description'=>'Membuat dokumen: '.trim($input['no_surat']),'ip_address'=>$request->ip()??'unknown']);
                });
            }catch(\Illuminate\Database\QueryException $e){
                if(str_contains($e->getMessage(),'dokumen_no_surat'))return back()->withErrors(['no_surat'=>'Nomor surat sudah terdaftar.']);
                throw $e;
            }
            return back()->with('success','Dokumen dan kode verifikasi berhasil dibuat.');
        }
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
