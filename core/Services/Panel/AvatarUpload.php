<?php
namespace Screenart\Musedock\Services\Panel;

use InvalidArgumentException;
use Screenart\Musedock\Helpers\FileUploadValidator;

/** Same validator, filename convention and private avatar storage used by the existing profile. */
final class AvatarUpload
{
    public static function store(array $file,int $id): string
    {
        foreach(['name','tmp_name','error','size'] as $key) if(!isset($file[$key])||!is_scalar($file[$key])) throw new InvalidArgumentException('panel.error.profile');
        if(!is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('panel.error.profile');
        $validation=FileUploadValidator::validateImage($file,2*1024*1024);
        $image=@getimagesize($file['tmp_name']);
        if(!$validation['valid']||!in_array($validation['extension'],['jpg','jpeg','png','gif','webp'],true)||!$image||$image[0]*$image[1]>8000000) throw new InvalidArgumentException('panel.error.profile');
        $dir=APP_ROOT.'/storage/avatars';if(!is_dir($dir)&&!mkdir($dir,0755,true)) throw new InvalidArgumentException('panel.error.profile');
        $name=FileUploadValidator::generateSecureFilename($validation['extension'],'avatar_admin_'.$id);
        if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$name)) throw new InvalidArgumentException('panel.error.profile');
        return $name;
    }
    public static function discard(string $name): void
    {
        if(preg_match('/^avatar_admin_[a-zA-Z0-9_-]+\.(jpg|jpeg|png|gif|webp)$/D',$name)) @unlink(APP_ROOT.'/storage/avatars/'.$name);
    }
}
