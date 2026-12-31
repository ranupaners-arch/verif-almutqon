<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Verification\RateGate;
use App\Domain\Verification\PdfFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Mail;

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
            COALESCE(MAX(nomor_urut) FILTER (WHERE jenis = 'dokumen'), 0) AS last_num,
            COUNT(*) FILTER (WHERE jenis = 'dokumen') AS total,
            COUNT(*) FILTER (WHERE jenis = 'invoice') AS invoices,
            COUNT(*) FILTER (WHERE jenis = 'dokumen' AND staff_id = ?) AS personal,
            COUNT(*) FILTER (WHERE jenis = 'dokumen' AND status = 'active' AND (pdf_path IS NULL OR pdf_path = '')) AS missing_pdf,
            COUNT(*) FILTER (WHERE status = 'revoked') AS revoked,
            COUNT(*) FILTER (WHERE created_at::date = CURRENT_DATE) AS today
        ", [$staff->id])->first();

        $operational = in_array($staff->role, ['admin', 'direktur'], true)
            ? $stats
            : (object) ['missing_pdf' => 0, 'revoked' => 0, 'today' => 0];

        $staffSummary = [];
        if ($staff->role === 'direktur') {
            $staffSummary = DB::table('staff as s')
                ->leftJoin('dokumen as d', 'd.staff_id', '=', 's.id')
                ->where('s.is_active', 1)
                ->groupBy('s.id', 's.nama_lengkap', 's.jabatan')
                ->select('s.nama_lengkap', 's.jabatan')
                ->selectRaw("SUM(CASE WHEN d.jenis = 'dokumen' THEN 1 ELSE 0 END) AS document_count")
                ->selectRaw("SUM(CASE WHEN d.jenis = 'invoice' THEN 1 ELSE 0 END) AS invoice_count")
                ->selectRaw('MAX(d.created_at) AS last_document_at')
                ->orderByDesc('document_count')
                ->orderByRaw('MAX(d.created_at) DESC NULLS LAST')
                ->orderBy('s.nama_lengkap')
                ->limit(6)
                ->get();
        }

        $createdDocumentId = (int) $request->session()->get('created_document_id', 0);
        $createdDocument = $createdDocumentId > 0
            ? DB::table('dokumen')
                ->where('id', $createdDocumentId)
                ->where('staff_id', $staff->id)
                ->where('jenis', 'dokumen')
                ->first(['id', 'token', 'verification_code', 'no_surat'])
            : null;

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
        return response()->view('staff.dashboard', compact('staff', 'stats', 'operational', 'staffSummary', 'createdDocument', 'documents', 'q', 'status'))
            ->header('Cache-Control', 'private, no-store');
    }





    public function staffManagement(Request $request): Response|RedirectResponse
    {
        $actor=DB::table('staff')->where('id',$request->session()->get('staff_id'))
            ->where('is_active',1)->first(['id','role','nama_lengkap']);
        if(!$actor)return $this->logout($request);
        abort_unless(in_array($actor->role,['admin','direktur'],true),403);
        if($request->isMethod('post'))return $this->staffManagementAction($request,$actor);
        $staffList=DB::table('staff')->orderByDesc('is_active')
            ->orderByRaw("CASE role WHEN 'staff' THEN 3 WHEN 'admin' THEN 2 ELSE 1 END DESC")
            ->orderBy('nama_lengkap')->get(['id','nip','nama_lengkap','jabatan','email','role','is_active']);
        return response()->view('staff.manage',compact('actor','staffList'))
            ->header('Cache-Control','private, no-store');
    }

    private function staffManagementAction(Request $request,object $actor): RedirectResponse
    {
        $action=$request->input('action');
        if(!is_string($action)||!in_array($action,['add','edit','toggle_status','reset_password'],true))abort(400);
        $director=$actor->role==='direktur';$id=(int)$request->input('staff_id',0);
        if($action==='add'){
            $data=$request->validate(['nip'=>['required','string','max:100'],'nama_lengkap'=>['required','string','max:255'],
                'jabatan'=>['required','string','max:255'],'email'=>['required','email','max:255'],
                'role'=>['required',Rule::in(['staff','admin','direktur'])],'password'=>['required','string','min:8','max:255']]);
            $this->validateStaffPassword($data['password']);
            abort_unless($director||$data['role']!=='direktur',403);
            abort_if(str_starts_with(strtoupper(trim($data['nip'])),'SYSTEM-'),403);
            DB::transaction(function()use($data,$actor,$request):void{
                DB::table('staff')->insert(['nip'=>trim($data['nip']),'nama_lengkap'=>trim($data['nama_lengkap']),
                    'jabatan'=>trim($data['jabatan']),'email'=>trim($data['email']),'role'=>$data['role'],
                    'password'=>password_hash($data['password'],PASSWORD_DEFAULT),'is_active'=>1]);
                DB::table('activity_log')->insert(['staff_id'=>$actor->id,'action'=>'staff_add',
                    'description'=>'Menambahkan staff baru: '.trim($data['nama_lengkap']).' ('.trim($data['nip']).')',
                    'ip_address'=>$request->ip()??'unknown']);
            });
            return back()->with('success','Staff baru berhasil ditambahkan.');
        }
        $staff=DB::table('staff')->where('id',$id)->lockForUpdate()->first();
        abort_unless($staff,404);
        abort_if(str_starts_with(strtoupper($staff->nip),'SYSTEM-'),403);
        if($action==='edit'){
            $data=$request->validate(['nama_lengkap'=>['required','string','max:255'],'jabatan'=>['required','string','max:255'],
                'email'=>['required','email','max:255'],'role'=>['nullable',Rule::in(['staff','admin','direktur'])]]);
            abort_unless($director||$staff->role!=='direktur',403);
            $role=$director?($data['role']??$staff->role):$staff->role;
            if($staff->role==='direktur'&&$role!=='direktur'&&DB::table('staff')->where('role','direktur')->where('is_active',1)->where('id','<>',$id)->count()===0)
                throw \Illuminate\Validation\ValidationException::withMessages(['role'=>'Tidak dapat menurunkan direktur aktif terakhir.']);
            DB::transaction(function()use($data,$role,$id,$actor,$request):void{
                DB::table('staff')->where('id',$id)->update(['nama_lengkap'=>trim($data['nama_lengkap']),
                    'jabatan'=>trim($data['jabatan']),'email'=>trim($data['email']),'role'=>$role]);
                DB::table('activity_log')->insert(['staff_id'=>$actor->id,'action'=>'staff_edit',
                    'description'=>'Mengubah data staff ID: '.$id,'ip_address'=>$request->ip()??'unknown']);
            });
            return back()->with('success','Data staff berhasil diperbarui.');
        }
        abort_unless($director,403);
        if($action==='toggle_status'){
            abort_if($id===(int)$actor->id,403);
            if((int)$staff->is_active===1&&$staff->role==='direktur'&&DB::table('staff')->where('role','direktur')->where('is_active',1)->where('id','<>',$id)->count()===0)
                throw \Illuminate\Validation\ValidationException::withMessages(['staff_id'=>'Tidak dapat menonaktifkan direktur aktif terakhir.']);
            DB::transaction(function()use($staff,$id,$actor,$request):void{
                DB::table('staff')->where('id',$id)->update(['is_active'=>(int)!((int)$staff->is_active)]);
                DB::table('activity_log')->insert(['staff_id'=>$actor->id,'action'=>'staff_toggle',
                    'description'=>'Mengubah status aktif staff: '.$staff->nama_lengkap.' (ID: '.$id.')','ip_address'=>$request->ip()??'unknown']);
            });
            return back()->with('success','Status akses staff berhasil diubah.');
        }
        $data=$request->validate(['new_password'=>['required','string','min:8','max:255']]);
        $this->validateStaffPassword($data['new_password']);
        DB::transaction(function()use($data,$staff,$id,$actor,$request):void{
            DB::table('staff')->where('id',$id)->update(['password'=>password_hash($data['new_password'],PASSWORD_DEFAULT)]);
            DB::table('activity_log')->insert(['staff_id'=>$actor->id,'action'=>'staff_reset_password',
                'description'=>'Mereset password staff: '.$staff->nama_lengkap.' (ID: '.$id.')','ip_address'=>$request->ip()??'unknown']);
        });
        return back()->with('success','Password berhasil direset.');
    }

    private function validateStaffPassword(string $password):void
    {
        if(!preg_match('/[A-Za-z]/',$password)||!preg_match('/[0-9]/',$password))
            throw \Illuminate\Validation\ValidationException::withMessages(['password'=>'Password minimal 8 karakter dan harus mengandung huruf serta angka.']);
    }


    public function profile(Request $request): Response|RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))->where('is_active',1)->first();
        if(!$staff)return $this->logout($request);
        $lastPassword=DB::table('activity_log')->where('staff_id',$staff->id)->where('action','change_password')->orderByDesc('id')->value('created_at');
        if($request->isMethod('post')){
            $action=$request->input('action');
            if($action==='save_name'){
                $data=$request->validate(['nama_lengkap'=>['required','string','max:255']]);
                DB::transaction(function()use($data,$staff,$request):void{
                    DB::table('staff')->where('id',$staff->id)->update(['nama_lengkap'=>trim($data['nama_lengkap'])]);
                    DB::table('activity_log')->insert(['staff_id'=>$staff->id,'action'=>'change_name','description'=>'Mengubah nama sendiri','ip_address'=>$request->ip()??'unknown']);
                });
                return back()->with('success','Nama profil berhasil diperbarui.');
            }
            if($action==='save_email'){
                $data=$request->validate(['email_baru'=>['required','email','max:255'],'password_lama'=>['required','string','max:1024']]);
                if(!password_verify($data['password_lama'],(string)$staff->password))throw ValidationException::withMessages(['password_lama'=>'Password saat ini salah. Silakan coba lagi.']);
                if(DB::table('staff')->whereRaw('lower(email)=lower(?)',[$data['email_baru']])->where('id','<>',$staff->id)->exists())throw ValidationException::withMessages(['email_baru'=>'Email sudah digunakan staff lain.']);
                DB::transaction(function()use($data,$staff,$request):void{
                    DB::table('staff')->where('id',$staff->id)->update(['email'=>trim($data['email_baru'])]);
                    DB::table('activity_log')->insert(['staff_id'=>$staff->id,'action'=>'change_email','description'=>'Mengubah email sendiri','ip_address'=>$request->ip()??'unknown']);
                });
                return back()->with('success','Email berhasil diperbarui.');
            }
            abort(400);
        }
        return response()->view('staff.profile',compact('staff','lastPassword'))->header('Cache-Control','private, no-store');
    }

    public function avatar(Request $request): RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))->where('is_active',1)->first(['id','avatar']);
        if(!$staff)return $this->logout($request);
        $request->validate(['avatar'=>['required','file','max:1024','mimes:jpg,jpeg,png,webp']]);
        $file=$request->file('avatar');$extension=strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($extension,['jpg','jpeg','png','webp'],true),422);
        $directory=(string)config('verification.avatar_dir');
        if(!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory))abort(503,'Penyimpanan avatar tidak tersedia.');
        $filename='av_'.$staff->id.'_'.bin2hex(random_bytes(6)).'.'.$extension;
        $file->move($directory,$filename);
        $stored='assets/avatars/'.$filename;
        try{
            DB::transaction(function()use($staff,$stored,$request):void{
                DB::table('staff')->where('id',$staff->id)->update(['avatar'=>$stored]);
                DB::table('activity_log')->insert(['staff_id'=>$staff->id,'action'=>'change_avatar','description'=>'Mengganti avatar sendiri','ip_address'=>$request->ip()??'unknown']);
            });
        }catch(\Throwable $e){@unlink($directory.'/'.$filename);throw $e;}
        $old=(string)($staff->avatar??'');
        if(preg_match('/^assets\/avatars\/(av_'.(int)$staff->id.'_([a-f0-9]{12})\.(?:jpg|jpeg|png|webp))$/',$old,$match))@unlink($directory.'/'.$match[1]);
        return back()->with('success','Avatar berhasil diganti.');
    }

    public function avatarFile(Request $request,string $filename): Response|RedirectResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))->where('is_active',1)->first(['id','avatar']);
        if(!$staff)return $this->logout($request);
        abort_unless(preg_match('/^av_'.(int)$staff->id.'_[a-f0-9]{12}\\.(?:jpg|jpeg|png|webp)$/',$filename)===1
            &&$staff->avatar==='assets/avatars/'.$filename,404);
        $root=realpath((string)config('verification.avatar_dir'));
        $file=$root===false?false:realpath($root.DIRECTORY_SEPARATOR.$filename);
        abort_unless($file!==false&&is_file($file)&&str_starts_with($file,$root.DIRECTORY_SEPARATOR),404);
        return response()->file($file,['Cache-Control'=>'private, max-age=300']);
    }

    public function changePassword(Request $request): Response|RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))->where('is_active',1)->first();
        if(!$staff)return $this->logout($request);
        if($request->isMethod('post')){
            $data=$request->validate(['password_lama'=>['required','string','max:1024'],'password_baru'=>['required','string','min:8','max:255','regex:/[A-Za-z]/','regex:/[0-9]/'],'password_konfirmasi'=>['required','same:password_baru']]);
            if(!password_verify($data['password_lama'],(string)$staff->password))throw ValidationException::withMessages(['password_lama'=>'Password lama salah! Silakan coba lagi.']);
            DB::transaction(function()use($data,$staff,$request):void{
                DB::table('staff')->where('id',$staff->id)->update(['password'=>password_hash($data['password_baru'],PASSWORD_DEFAULT)]);
                DB::table('activity_log')->insert(['staff_id'=>$staff->id,'action'=>'change_password','description'=>'Mengubah password sendiri','ip_address'=>$request->ip()??'unknown']);
            });
            return back()->with('success','Password berhasil diubah! Silakan gunakan password baru saat login berikutnya.');
        }
        $lastPassword=DB::table('activity_log')->where('staff_id',$staff->id)->where('action','change_password')->orderByDesc('id')->value('created_at');
        return response()->view('staff.change-password',compact('staff','lastPassword'))->header('Cache-Control','private, no-store');
    }

    public function forgotPassword(Request $request, RateGate $gate): Response|RedirectResponse
    {
        if(!config('staff.recovery_enabled'))return response()->view('staff.forgot-password',['disabled'=>true,'sent'=>false]);
        $disabled=false;$sent=false;$error=null;
        if($request->isMethod('post')){
            $data=$request->validate(['email'=>['required','email','max:255']]);
            $attempt=$gate->reserve('password_reset_request',$request->ip()??'unknown',config('staff.max_reset_attempts'),config('staff.reset_window_seconds'));
            if($attempt===null)$error='Terlalu banyak permintaan reset. Silakan coba lagi nanti.';
            else{
                $email=trim($data['email']);
                $row=DB::table('staff')->whereRaw('lower(email)=lower(?)',[$email])->where('is_active',1)->first(['id','email']);
                if($row){
                    $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
                    DB::transaction(function()use($row,$hash):void{
                        DB::table('password_resets')->where('email',$row->email)->delete();
                        DB::table('password_resets')->insert(['email'=>$row->email,'token'=>$hash,'expires_at'=>now()->addMinutes(30),'used'=>0]);
                    });
                    $url=url('/reset_password.php').'?token='.rawurlencode($token);
                    Mail::raw("Anda meminta reset password akun staff AL MUTQON.\\n\\nBuka link berikut untuk membuat password baru:\\n{$url}\\n\\nLink berlaku 30 menit. Abaikan email ini jika bukan Anda yang meminta.",function($message)use($row):void{$message->to($row->email)->subject('Reset Password Staff AL MUTQON');});
                }
                $sent=true;
            }
        }
        return response()->view('staff.forgot-password',compact('disabled','sent','error'));
    }

    public function resetPassword(Request $request): Response|RedirectResponse
    {
        if(!config('staff.recovery_enabled'))return response()->view('staff.reset-password',['disabled'=>true,'valid'=>false,'token'=>'']);
        $disabled=false;$token=(string)$request->input('token',$request->query('token',''));$row=false;$valid=false;
        if(ctype_xdigit($token)&&strlen($token)===64)$row=DB::table('password_resets')->where('token',hash('sha256',$token))->where('used',0)->where('expires_at','>',now())->first();
        $valid=(bool)$row;
        if($request->isMethod('post')){
            $data=$request->validate(['token'=>['required','regex:/^[a-fA-F0-9]{64}$/'],'password'=>['required','string','min:8','max:255','regex:/[A-Za-z]/','regex:/[0-9]/'],'konfirmasi_password'=>['required','same:password']]);
            DB::transaction(function()use($data,$request):void{
                $reset=DB::table('password_resets')->where('token',hash('sha256',$data['token']))->where('used',0)->where('expires_at','>',now())->lockForUpdate()->first();
                if(!$reset)throw ValidationException::withMessages(['token'=>'Token tidak valid, sudah dipakai, atau kedaluwarsa. Minta link baru.']);
                $staff=DB::table('staff')->where('email',$reset->email)->where('is_active',1)->lockForUpdate()->first(['id']);
                if(!$staff)throw ValidationException::withMessages(['token'=>'Token tidak valid, sudah dipakai, atau kedaluwarsa. Minta link baru.']);
                DB::table('staff')->where('id',$staff->id)->update(['password'=>password_hash($data['password'],PASSWORD_DEFAULT)]);
                DB::table('password_resets')->where('id',$reset->id)->update(['used'=>1]);
                DB::table('activity_log')->insert(['staff_id'=>$staff->id,'action'=>'reset_password','description'=>'Mereset password melalui tautan email','ip_address'=>$request->ip()??'unknown']);
            });
            return redirect()->route('staff.login')->with('success','Password berhasil direset. Silakan masuk dengan password baru.');
        }
        return response()->view('staff.reset-password',compact('disabled','valid','token'))->header('Referrer-Policy','no-referrer')->header('Cache-Control','no-store');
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

    public function numberRecap(Request $request): Response|RedirectResponse
    {
        $staff=DB::table('staff')->where('id',$request->session()->get('staff_id'))->where('is_active',1)->first(['id','nama_lengkap','jabatan','role']);
        if(!$staff)return $this->logout($request);
        $rows=DB::table('dokumen')->where('jenis','dokumen')->whereNotNull('nomor_urut')
            ->orderBy('nomor_urut')->orderBy('id')
            ->get(['nomor_urut','no_surat','perihal','tanggal_dokumen','status','verification_code']);
        $byNumber=[];$max=0;
        foreach($rows as $row){
            $number=(int)$row->nomor_urut;
            $byNumber[$number][]=$row;
            if($number>$max)$max=$number;
        }
        $numbers=$max<=5000?($max>0?range(1,$max):[]):array_keys($byNumber);
        $gaps=max(0,$max-count(array_filter(array_keys($byNumber),static fn(int $number):bool=>$number>=1)));
        return response()->view('staff.number-recap',compact('staff','byNumber','max','numbers','gaps'))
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
                $createdDocumentId=DB::transaction(function()use($input,$staff,$secret,$request):int{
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
                    return (int) $id;
                });
            }catch(\Illuminate\Database\QueryException $e){
                if(str_contains($e->getMessage(),'dokumen_no_surat'))return back()->withErrors(['no_surat'=>'Nomor surat sudah terdaftar.']);
                throw $e;
            }
            return back()->with('success','Dokumen dan kode verifikasi berhasil dibuat.')->with('created_document_id', $createdDocumentId);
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
