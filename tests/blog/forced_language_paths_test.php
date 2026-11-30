<?php
// Isolated in-memory regression test; no production config, helpers or network.
require dirname(__DIR__).'/mcp/bootstrap.php';
function site_setting($key,$default=''){return $key==='force_lang'?($GLOBALS['test_force']??''):$default;}
function site_default_language(){return $GLOBALS['test_default']??'en';}
function tenant_id(){return $GLOBALS['test_tenant']??36;}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE slugs(module TEXT, reference_id INTEGER, tenant_id INTEGER, slug TEXT, prefix TEXT, locale TEXT);
CREATE TABLE blog_post_translations(post_id INTEGER,locale TEXT);
CREATE TABLE languages(tenant_id INTEGER,code TEXT,active INTEGER);
INSERT INTO languages VALUES(NULL,'es',1),(NULL,'en',1);
INSERT INTO slugs VALUES('blog',1,36,'imported-story',NULL,NULL),('blog',1,36,'historia',NULL,'es'),('blog',1,99,'foreign-tenant','wrong',NULL),('blog',2,36,'guide','docs',NULL),('blog',3,NULL,'main-site',NULL,NULL);
INSERT INTO blog_post_translations VALUES(1,'en'),(1,'es');");
$p=new ReflectionProperty(\Screenart\Musedock\Database::class,'connection');$p->setAccessible(true);$p->setValue(null,$db);
use Screenart\Musedock\Services\LanguageUrl;
$check=function($got,$want,$name){if($got!==$want)throw new RuntimeException($name.': '.json_encode($got));};
$post=(object)['id'=>1,'tenant_id'=>36,'slug'=>'imported-story','base_locale'=>'es'];
$GLOBALS['test_force']='en';$check(LanguageUrl::postPaths($post),['en'=>'/imported-story'],'Forced English ignores legacy base-locale and translation slugs');
$GLOBALS['test_force']='es';$check(LanguageUrl::postPaths($post),['es'=>'/imported-story'],'Forced Spanish keeps one clean URL');
$GLOBALS['test_force']='en';$check(LanguageUrl::postPaths((object)['id'=>2,'tenant_id'=>36,'slug'=>'guide','base_locale'=>'es']),['en'=>'/docs/guide'],'Keep module prefix');
$check(LanguageUrl::postPaths((object)['id'=>3,'tenant_id'=>null,'slug'=>'main-site','base_locale'=>'es']),['en'=>'/main-site'],'Main site null tenant');
$GLOBALS['test_force']='';$check(LanguageUrl::postPaths($post),['es'=>'/es/imported-story','en'=>'/imported-story'],'Unforced multilingual behavior preserved');
$GLOBALS['test_force']='invalid';$check(LanguageUrl::postPaths($post),['es'=>'/es/imported-story','en'=>'/imported-story'],'Invalid forced value cannot become path or language');
echo "PASS: forced language clean URLs, legacy imports, translation preservation, module prefixes, tenant isolation and multilingual fallback.\n";
