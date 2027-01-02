<?php
namespace Screenart\Musedock\Services\Editorial;
use Screenart\Musedock\View;
final class PagePresenter
{
    public static function metadata(object $page,object $display,string $siteName,string $canonical,bool $preview=false): array
    {
        $title=$display->seo_title?:$display->title;$description=$display->seo_description?:mb_substr(trim(preg_replace('/\s+/u',' ',strip_tags($display->content??''))),0,160);
        $private=$preview||(isset($page->visibility)&&$page->visibility!=='public');
        return ['title'=>($siteName!==''&&stripos((string)$title,(string)$siteName)===false?$title.' | '.$siteName:$title),'description'=>$description,'keywords'=>$display->seo_keywords??'','canonical_url'=>$display->canonical_url?:$canonical,'robots'=>$private?'noindex,nofollow':($display->robots_directive?:'index,follow'),'og_title'=>$title,'og_description'=>$description,'og_image'=>$display->seo_image??'','twitter_title'=>$display->twitter_title?:$title,'twitter_description'=>$display->twitter_description?:$description,'twitter_image'=>$display->twitter_image?:($display->seo_image??'')];
    }
    public static function apply(object $page,object $display,bool $preview=false): void
    {
        $metadata=self::metadata($page,$display,site_setting('site_name',''),url(\Screenart\Musedock\Services\LanguageUrl::originalPath()),$preview);
        if($preview||(isset($page->visibility)&&$page->visibility!=='public')){header('X-Robots-Tag: noindex, nofollow');header('Cache-Control: private, no-store');}
        View::addGlobalData(['__editorialSeo'=>$metadata]);
    }
}
