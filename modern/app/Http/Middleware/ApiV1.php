<?php
declare(strict_types=1);
namespace App\Http\Middleware;

use App\Domain\Verification\RateGate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ApiV1
{
    public function handle(Request $request,Closure $next)
    {
        $fail=fn(int $status,string $message)=>response()->json(['success'=>false,'message'=>$message],$status);
        if(!$request->isMethod('POST'))return $fail(405,'Metode tidak diizinkan.');
        $token=(string)config('verification.api_token');
        if(strlen($token)<32||!hash_equals($token,(string)$request->bearerToken()))return $fail(401,'Tidak terautentikasi.');
        $ip=$request->ip()??'unknown';
        if(!app(RateGate::class)->allow('api_v1_request',$ip,config('verification.max_api_attempts'),config('verification.api_window_seconds')))
            return $fail(429,'Terlalu banyak permintaan.');
        $key=(string)config('verification.actor_key');
        $actor=DB::table('system_actors')->where('actor_key',$key)->where('is_active',1)->first();
        if(!$actor)return $fail(500,'Layanan verifikasi belum siap.');
        if($request->isJson()){
            $decoded=json_decode($request->getContent(),true);
            if(!is_array($decoded))return $fail(400,'Body JSON tidak valid.');
        }
        $request->attributes->set('system_actor',$actor);
        return $next($request);
    }
}
