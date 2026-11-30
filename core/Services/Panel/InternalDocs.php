<?php
namespace Screenart\Musedock\Services\Panel;

/** Small escaped Markdown subset; raw HTML, images and executable URLs are never rendered. */
final class InternalDocs
{
    public function __construct(private ?string $directory=null) { $this->directory ??= dirname(__DIR__,3).'/docs/internal'; }
    public function guides(string $audience,string $locale,string $search=''): array
    {
        $locale=$locale==='en'?'en':'es';$guides=[];
        foreach(glob($this->directory.'/'.$locale.'/*.md')?:[] as $file) {
            $text=file_get_contents($file);
            if(!preg_match('/\A---\R(.*?)\R---\R(.*)\z/s',$text,$m)) continue;
            $meta=[];foreach(preg_split('/\R/',$m[1]) as $line) if(preg_match('/^([a-z_]+):\s*(.*?)\s*$/D',$line,$v)) $meta[$v[1]]=trim($v[2],"\"'");
            if(empty($meta['title'])||!preg_match('/^[a-z0-9][a-z0-9-]{0,99}$/D',$meta['slug']??'')||!isset($meta['order'],$meta['permission'],$meta['audience'])) continue;
            if(!in_array($audience,array_map('trim',explode(',',$meta['audience'])),true)||!userCan($meta['permission'])) continue;
            // «requires: multi_tenant»: guías de sitios con panel propio; no salen en un CMS de un solo sitio.
            if(($meta['requires']??'')==='multi_tenant'&&!(function_exists('multi_tenant_enabled')&&multi_tenant_enabled())) continue;
            if($search!==''&&mb_stripos($meta['title']."\n".$m[2],$search)===false) continue;
            $body=preg_replace('/\A\s*#\s+'.preg_quote($meta['title'],'/').'\s*\R/u','',$m[2],1);
            $guides[]=$meta+['body'=>$m[2],'html'=>self::markdown($body)];
        }
        usort($guides,fn($a,$b)=>(int)$a['order']<=>(int)$b['order']?:strcmp($a['title'],$b['title']));return $guides;
    }
    private static function inline(string $text): string
    {
        $text=htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $text=preg_replace('/\*\*([^*\n]+)\*\*/','<strong>$1</strong>',$text);
        $text=preg_replace('/`([^`\n]+)`/','<code>$1</code>',$text);
        return preg_replace_callback('/\[([^\]\n]+)\]\(([^)\s]+)\)/',function($m){
            $url=html_entity_decode($m[2],ENT_QUOTES,'UTF-8');
            if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower(parse_url($url,PHP_URL_SCHEME)??''),['http','https'],true)) return $m[1];
            return '<a rel="noopener noreferrer" href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.$m[1].'</a>';
        },$text);
    }
    public static function markdown(string $source): string
    {
        $lines=preg_split('/\R/',$source);$html='';$list=false;$table=false;$paragraph=[];
        $flush=function()use(&$html,&$paragraph){if($paragraph){$html.='<p>'.self::inline(implode(' ',$paragraph)).'</p>';$paragraph=[];}};
        foreach($lines as $line) {
            if(trim($line)==='') { $flush();if($list){$html.='</ul>';$list=false;}if($table){$html.='</tbody></table></div>';$table=false;}continue; }
            if(preg_match('/^\s*\|.*\|\s*$/',$line)) {
                $flush();if($list){$html.='</ul>';$list=false;}
                if(preg_match('/^[\s|:\-]+$/',$line)) continue;
                $cells=explode('|',trim(trim($line),'|'));$header=!$table;
                if(!$table){$html.='<div class="table-responsive"><table class="table table-bordered"><thead>';$table=true;}
                $tag=$header?'th':'td';$html.='<tr>'.implode('',array_map(fn($c)=>'<'.$tag.'>'.self::inline(trim($c)).'</'.$tag.'>',$cells)).'</tr>';
                if($header)$html.='</thead><tbody>';continue;
            }
            if($table){$html.='</tbody></table></div>';$table=false;}
            if(preg_match('/^(#{1,4})\s+(.+)$/',$line,$m)) {
                $flush();if($list){$html.='</ul>';$list=false;}$level=min(5,strlen($m[1])+1);$html.='<h'.$level.'>'.self::inline($m[2]).'</h'.$level.'>';continue;
            }
            if(preg_match('/^(?:- |\d+\. )(.+)$/',$line,$m)) {
                $flush();if(!$list){$html.='<ul>';$list=true;}$html.='<li>'.self::inline($m[1]).'</li>';continue;
            }
            if($list){$html.='</ul>';$list=false;}$paragraph[]=trim($line);
        }
        $flush();if($list)$html.='</ul>';if($table)$html.='</tbody></table></div>';return $html;
    }
}
