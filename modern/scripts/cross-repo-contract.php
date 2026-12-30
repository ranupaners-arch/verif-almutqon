<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'||getenv('APP_ENV')!=='testing'||getenv('DB_DATABASE')!=='verif_test')exit(1);
$base=(string)getenv('APP_URL');
if(parse_url($base,PHP_URL_HOST)!=='127.0.0.1')throw new RuntimeException('Tests require local HTTP.');
require (string)getenv('ALMUTQON_CLIENT_PATH');
$client=new \Almutqon\Integration\VerifClient($base,(string)getenv('VERIF_API_TOKEN'));
$invoice='CROSS-'.bin2hex(random_bytes(8));
$fields=['no_surat'=>$invoice,'jenis'=>'invoice','perihal'=>'Cross-repo receipt','penerima'=>'Test recipient',
    'tanggal_dokumen'=>'2026-12-30','jabatan_ttd'=>'Finance','penandatangan'=>'Test'];
$check=static function(bool $ok,string $name):void{
    if(!$ok)throw new RuntimeException('FAIL '.$name);echo "PASS ".$name.PHP_EOL;
};
$first=$client->call('create',$fields);
$check($first['ok'],'Almutqon client creates Verif document');
$data=$first['data'];$token=$data['token'];
$retry=$client->call('create',$fields);
$check($retry['ok']&&$retry['data']['token']===$token,'Idempotent create');
$path=tempnam(sys_get_temp_dir(),'cross-');$pdf=$path.'.pdf';rename($path,$pdf);
try{
    file_put_contents($pdf,"%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
    $replace=$client->call('replace_pdf',['token'=>$token],$pdf);
    $check($replace['ok']&&$replace['data']['has_pdf'],'Almutqon client uploads PDF');
    $revoke=$client->call('revoke',['no_surat'=>$invoice]);
    $check($revoke['ok']&&$revoke['data']['status']==='revoked','Almutqon client revokes invoice');
    $staff=$client->call('upsert',['nip'=>'CROSS-'.bin2hex(random_bytes(5)),'nama_lengkap'=>'Test staff','jabatan'=>'Pengajar','email'=>'cross@example.test','role'=>'staff','almutqon_user_id'=>random_int(1000000000,2000000000)],null,'staf');
    $check($staff['ok']&&$staff['data']['role']==='staff','Almutqon client syncs staff');
}finally{@unlink($pdf);}
