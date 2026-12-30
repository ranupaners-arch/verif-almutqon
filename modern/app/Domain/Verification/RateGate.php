<?php
declare(strict_types=1);
namespace App\Domain\Verification;
use Illuminate\Support\Facades\DB;

final class RateGate
{
    public function allow(string $action,string $ip,int $max,int $window):bool
    {
        return $this->reserve($action, $ip, $max, $window) !== null;
    }

    public function reserve(string $action, string $ip, int $max, int $window): ?int
    {
        return DB::transaction(function()use($action,$ip,$max,$window): ?int {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))',[$action.':'.$ip]);
            $count=DB::table('rate_limits')->where('action',$action)->where('identifier',$ip)
                ->whereRaw('created_at > NOW() - make_interval(secs => ?)',[$window])->count();
            if($count >= $max)return null;
            return DB::table('rate_limits')->insertGetId(['action'=>$action,'identifier'=>$ip]);
        });
    }
}
