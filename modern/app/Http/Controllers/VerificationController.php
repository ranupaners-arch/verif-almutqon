<?php
declare(strict_types=1);
namespace App\Http\Controllers;
use App\Domain\Verification\DocumentLookup;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class VerificationController
{
    public function __invoke(Request $request,DocumentLookup $lookup): Response
    {
        $token=$request->query('token','');$code=$request->query('code','');
        abort_unless(is_string($token)&&is_string($code),400);
        $result=$lookup->lookup($token,$code,$request->ip() ?? 'unknown');
        return response()->view('verify',['result'=>$result],$result['status'])
            ->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer')
            ->header('X-Content-Type-Options','nosniff')->header('X-Frame-Options','DENY');
    }
}
