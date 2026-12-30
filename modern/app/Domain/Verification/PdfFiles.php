<?php
declare(strict_types=1);
namespace App\Domain\Verification;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use RuntimeException;

final class PdfFiles
{
    public function validate(?UploadedFile $file): void
    {
        if (!$file || !$file->isValid() || $file->getSize()>config('verification.max_upload_bytes')
            || strtolower($file->getClientOriginalExtension())!=='pdf' || $file->getMimeType()!=='application/pdf') {
            throw new InvalidArgumentException('PDF wajib valid dan tidak melebihi batas unggah.');
        }
    }
    public function store(UploadedFile $file): string
    {
        $this->validate($file);
        $dir=config('verification.upload_dir');
        if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))throw new RuntimeException('Storage tidak tersedia.');
        $name='cert_'.bin2hex(random_bytes(16)).'.pdf';
        $file->move($dir,$name);
        return $name;
    }
    public function resolve(?string $stored): ?string
    {
        $name=basename(str_replace('\\','/',(string)$stored));
        if(strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='pdf')return null;
        foreach([config('verification.upload_dir'),config('verification.legacy_public_dir').'/uploads',config('verification.legacy_public_dir')] as $root){
            $base=realpath($root);if($base===false)continue;
            $file=realpath($base.'/'.$name);
            if($file!==false&&is_file($file)&&str_starts_with($file,$base.DIRECTORY_SEPARATOR))return $file;
        }
        return null;
    }
    public function deletePrivate(?string $stored):void
    {
        if(!$stored)return;
        $base=realpath(config('verification.upload_dir'));
        if($base===false)return;
        $file=realpath($base.'/'.basename($stored));
        if($file!==false&&is_file($file)&&str_starts_with($file,$base.DIRECTORY_SEPARATOR)
            &&strtolower(pathinfo($file,PATHINFO_EXTENSION))==='pdf')@unlink($file);
    }
}
