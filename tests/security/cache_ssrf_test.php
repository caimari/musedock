<?php
/** Isolated regressions: no production bootstrap, network, credentials or database. */
namespace Screenart\Musedock\Security {
    function dns_get_record($host, $type): array {
        return in_array($host, ['public.example', 'other.example'], true) ? [['ip'=>'93.184.216.34']] : [];
    }
    function gethostbynamel($host): array { return []; }
    function curl_init($url): object { return (object)['url'=>$url,'options'=>[],'result'=>null]; }
    function curl_setopt_array($ch, $options): bool { $ch->options=$options; return true; }
    function curl_exec($ch): bool {
        $GLOBALS['security_requests'][]=$ch;
        $ch->result=array_shift($GLOBALS['security_responses']);
        $body=$ch->result['body']??'safe';
        if (($ch->options[CURLOPT_WRITEFUNCTION])($ch,$body)!==strlen($body)) return false;
        return !($ch->result['error']??false);
    }
    function curl_getinfo($ch, $key) { return $key===CURLINFO_RESPONSE_CODE ? $ch->result['status'] : ($ch->result['location']??''); }
    function curl_close($ch): void {}
}
namespace {
    $sourceRoot=dirname(__DIR__,2);
    define('APP_ROOT',sys_get_temp_dir().'/musedock-security-cache-'.bin2hex(random_bytes(8)));
    spl_autoload_register(static function(string $class) use($sourceRoot): void {
        $prefix='Screenart\\Musedock\\';
        if(str_starts_with($class,$prefix)) {
            $file=$sourceRoot.'/core/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
            if(is_file($file)) require $file;
        }
    });
    \Screenart\Musedock\Env::load('/nonexistent-security-cache-env');
    use Screenart\Musedock\Security\UrlGuard;
    use Screenart\Musedock\Cache\{HtmlCache,HtmlCacheMiddleware};
    $checks=0;
    function check(bool $ok,string $message): void { global $checks; if(!$ok)throw new RuntimeException($message); $checks++; }
    function callCache(string $method,...$args) {
        return (new ReflectionMethod(HtmlCacheMiddleware::class,$method))->invoke(null,...$args);
    }
    function resetCache(): void {
        foreach(['tenantResolved'=>false,'tenantAllowed'=>false,'tenantId'=>null,'capturing'=>false,'uri'=>null] as $name=>$value) {
            (new ReflectionProperty(HtmlCacheMiddleware::class,$name))->setValue(null,$value);
        }
    }
    function allowedHost(string $host): array {
        resetCache(); $_SERVER['HTTP_HOST']=$host;
        $id=callCache('resolveTenantFast');
        return [$id,(new ReflectionProperty(HtmlCacheMiddleware::class,'tenantAllowed'))->getValue()];
    }
    function remote(array $responses,string $url='https://public.example/image',int $max=100): ?string {
        $GLOBALS['security_requests']=[];$GLOBALS['security_responses']=$responses;
        return UrlGuard::fetch($url,$max);
    }
    try {
        foreach(['127.0.0.1','10.0.0.1','172.16.0.1','192.168.1.1','169.254.169.254','0.0.0.0','100.100.100.200','192.0.0.1','192.0.2.1','192.88.99.1','198.18.0.1','198.19.1.1','198.51.100.1','203.0.113.1','224.0.0.1','239.1.2.3','255.255.255.255','::1','fe80::1','fc00::1','::ffff:127.0.0.1','0:0:0:0:0:ffff:7f00:1','64:ff9b::7f00:1','2002:7f00:1::','2001::1','2001:2::1','2001:20::1','2001:db8::1','3fff::1','ff02::1','invalid'] as $ip) {
            check(!UrlGuard::isPublicIp($ip),'nonpublic IP rejected: '.$ip);
        }
        foreach(['1.1.1.1','8.8.8.8','93.184.216.34','2606:4700:4700::1111','2001:4860:4860::8888'] as $ip) {
            check(UrlGuard::isPublicIp($ip),'public IP accepted: '.$ip);
        }
        check(!UrlGuard::isPublicIp('3fff:fff::1'),'entire IPv6 documentation /20 rejected');
        foreach(['file:///etc/passwd','https://user:pass@public.example/a','http://127.0.0.1/a',"https://public.example/\r\nx",'https://public.example\\@other.example/','https://public.example/a b'] as $url) {
            check(UrlGuard::resolvePublicIp($url)===null,'ambiguous/private URL rejected');
        }
        check(remote([['status'=>200,'body'=>'image']])==='image','public download works');
        $opts=$GLOBALS['security_requests'][0]->options;
        check($opts[CURLOPT_RESOLVE]===['public.example:443:93.184.216.34'],'connection pinned to validated DNS answer');
        check($opts[CURLOPT_PROXY]==='' && !$opts[CURLOPT_FOLLOWLOCATION],'no proxy or automatic redirect');
        check($opts[CURLOPT_SSL_VERIFYPEER] && $opts[CURLOPT_SSL_VERIFYHOST]===2,'TLS peer and hostname verification');
        check(remote([['status'=>302,'location'=>'http://169.254.169.254/latest/meta-data/']])===null && count($GLOBALS['security_requests'])===1,'redirect to metadata rejected before connection');
        check(remote([['status'=>302,'location'=>'https://other.example/a'],['status'=>200,'body'=>'ok']])==='ok','public redirect revalidated');
        check($GLOBALS['security_requests'][1]->options[CURLOPT_RESOLVE]===['other.example:443:93.184.216.34'],'redirect connection separately pinned');
        check(remote([['status'=>200,'body'=>'oversized']],max:2)===null,'response size bounded');
        check(remote([['status'=>200,'body'=>'partial','error'=>true]])===null,'partial failed transfer rejected');
        $post=new ReflectionMethod(\Screenart\Musedock\Services\AI\AIImageService::class,'httpPost');
        foreach(['https://127.0.0.1/api','http://public.example/api','file:///etc/passwd'] as $url) {
            try { $post->invoke(null,$url,[],['Authorization: Bearer fixture']); throw new RuntimeException('unsafe AI endpoint accepted'); }
            catch(InvalidArgumentException $expected) { check(true,'AI credentials require public HTTPS destination before network'); }
        }

        $pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE tenants(id INTEGER PRIMARY KEY,domain TEXT,status TEXT); CREATE TABLE domain_aliases(domain TEXT,tenant_id INTEGER,status TEXT);
            INSERT INTO tenants VALUES(1,'active.example','active'),(2,'inactive.example','inactive'),(3,'www.legacy.example','active');
            INSERT INTO domain_aliases VALUES('alias.example',1,'active'),('disabled-alias.example',1,'inactive'),('inactive-site-alias.example',2,'active');");
        $GLOBALS['__musedock_pdo']=$pdo;
        putenv('MULTI_TENANT_ENABLED=true');putenv('MAIN_DOMAIN=main.example');putenv('HTML_CACHE_ENABLED=true');
        foreach(['active.example','ACTIVE.EXAMPLE:443','www.active.example','alias.example','www.alias.example'] as $host) {
            check(allowedHost($host)===[1,true],'active host resolves: '.$host);
        }
        check(allowedHost('legacy.example')===[3,true],'www counterpart resolves consistently');
        check(allowedHost('inactive.example')===[2,false],'inactive tenant never served from cache');
        check(allowedHost('inactive-site-alias.example')===[2,false],'active alias cannot bypass inactive tenant');
        check(allowedHost('disabled-alias.example')===[null,false],'inactive alias never served');
        check(allowedHost('unknown.example')===[null,false],'unknown host does not become master');
        check(allowedHost('main.example')===[null,true],'known master host permitted');
        check(allowedHost('<script>host</script>')===[null,false],'malformed Host rejected');
        $pdo->exec("INSERT INTO tenants VALUES(4,'main.example','inactive')");
        check(allowedHost('main.example')===[4,false],'configured main host does not bypass disabled tenant');
        $pdo->exec('DELETE FROM tenants WHERE id=4');
        $pdo->exec('DROP TABLE tenants');
        check(allowedHost('active.example')===[null,false],'failed database resolution does not serve master cache');
        $pdo->exec("CREATE TABLE tenants(id INTEGER PRIMARY KEY,domain TEXT,status TEXT); INSERT INTO tenants VALUES(1,'active.example','active')");
        $_SESSION=[];$_COOKIE=[];unset($_SERVER['HTTP_AUTHORIZATION'],$_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        check(!callCache('hasPersonalSession'),'no session can use anonymous cache');
        $_COOKIE[session_name() ?: 'PHPSESSID']='attackerchosen';
        $strict=ini_get('session.use_strict_mode');
        check(callCache('hasPersonalSession') && session_status()===PHP_SESSION_NONE && ini_get('session.use_strict_mode')===$strict,'session cookie bypass never opens insecure early session');
        $_COOKIE=[];$_SERVER['HTTP_AUTHORIZATION']='Bearer test';
        check(callCache('hasPersonalSession'),'Authorization bypasses shared cache');
        unset($_SERVER['HTTP_AUTHORIZATION']);$_SESSION=['admin'=>['id'=>1]];
        check(callCache('hasPersonalSession'),'existing authenticated session bypasses cache');
        foreach(['//foo','//other.example/path','https://other.example/path',"/a\r\nx",'/a\\b','/%2e%2e/secret','/a%00b'] as $target) {
            $_SERVER['REQUEST_URI']=$target;
            check(callCache('parseUri')===null,'ambiguous request target never gets a shared cache key');
        }
        $_SERVER['REQUEST_URI']='/news/story/?utm_source=test';
        check(callCache('parseUri')==='/news/story','ordinary request target keeps canonical path');
        $_SESSION=['_csrf_token'=>str_repeat('a',64)];
        $clean=callCache('withoutSessionSecrets','<body><input value="'.$_SESSION['_csrf_token'].'"></body>');
        check(!str_contains($clean,$_SESSION['_csrf_token']) && str_contains($clean,'<input value="">'),'cached HTML excludes originating session CSRF token');
        check(str_contains($clean,'csrf-cache.js?v=20261130" defer></script></body>'),'cached forms receive shared refresher on every theme');
        check(callCache('withoutSessionSecrets','<p>Public content</p>')==='<p>Public content</p>','public HTML without secrets needs no extra script');
        check(!callCache('isPrivateResponse',['Set-Cookie: '.(session_name() ?: 'PHPSESSID').'=new; HttpOnly']),'new anonymous session can generate cache without sharing cookie');
        foreach([['Set-Cookie: account=private'],['Cache-Control: private'],['Cache-Control: no-store'],['Cache-Control: no-cache'],['Location: /elsewhere']] as $headers) {
            check(callCache('isPrivateResponse',$headers),'personalized response never cached');
        }

        // Two distinct URLs sanitize to the same old filesystem key. Metadata
        // must be checked before serving, even when host and TTL are valid.
        resetCache();$_SESSION=[];$_COOKIE=[];$_GET=[];
        $_SERVER=['HTTP_HOST'=>'active.example','REQUEST_METHOD'=>'GET','REQUEST_URI'=>'/collision%2F'];
        $file=HtmlCache::uriToPath('/collision%2F',1,'active.example');
        mkdir(dirname($file),0700,true);file_put_contents($file,'UNRELATED CACHED CONTENT');
        file_put_contents($file.'.meta.json',json_encode(['format_version'=>HtmlCache::FORMAT_VERSION,'uri'=>'/collision2F','tenant_id'=>1,'created_at'=>time(),'ttl'=>1000,'host'=>'active.example']));
        $level=ob_get_level();HtmlCacheMiddleware::tryServeFromCache();
        check(ob_get_level()===$level+1,'URI-key collision regenerates instead of serving another response');ob_end_clean();
        resetCache();$_SERVER['REQUEST_URI']='/legacy';
        $file=HtmlCache::uriToPath('/legacy',1,'active.example');file_put_contents($file,'OLD CACHE');
        file_put_contents($file.'.meta.json',json_encode(['uri'=>'/legacy','tenant_id'=>1,'created_at'=>time(),'ttl'=>1000,'host'=>'active.example']));
        HtmlCacheMiddleware::tryServeFromCache();check(ob_get_level()===$level+1,'old cache format regenerates under new security policy');ob_end_clean();

        $r=new ReflectionClass(\Screenart\Musedock\Services\TenantService::class);
        ob_start();$r->getMethod('renderErrorPage')->invoke($r->newInstanceWithoutConstructor(),'domain_not_found','<img src=x onerror=alert(1)>');$html=ob_get_clean();
        check(!str_contains($html,'<img src=x') && str_contains($html,'&lt;img'),'tenant error page escapes untrusted Host');
        echo "PASS: $checks cache, host and SSRF security checks\n";
    } finally {
        if(is_dir(APP_ROOT)) {
            $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
            foreach($it as $entry) $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());
            rmdir(APP_ROOT);
        }
    }
}
