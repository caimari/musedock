<?php
// Integration checks use temporary rows in an always-rolled-back transaction.
require dirname(__DIR__,2).'/vendor/autoload.php';
\Screenart\Musedock\Env::load();
use Screenart\Musedock\Services\BlogHeroService as Hero;
use Screenart\Musedock\Database;
$db=Database::connect();$count=0;
$check=function($condition,$name)use(&$count){if(!$condition)throw new RuntimeException($name);$count++;};
$db->beginTransaction();
try {
 $q=$db->prepare("INSERT INTO blog_posts(user_id,tenant_id,title,slug,content,status,visibility,post_type,base_locale,published_at) VALUES((SELECT user_id FROM blog_posts WHERE tenant_id=19 LIMIT 1),19,?,?,'Test content','published','public','post','es',CURRENT_TIMESTAMP) RETURNING id");
 $q->execute(['Hero test A','hero-test-'.bin2hex(random_bytes(8))]);$a=(int)$q->fetchColumn();
 $q->execute(['Hero test B','hero-test-'.bin2hex(random_bytes(8))]);$b=(int)$q->fetchColumn();
 Hero::save($a,19,true);$check(Hero::selectedId(19)===$a,'save primary');
 $check((int)Hero::primary(19)->id===$a,'published primary');
 $check(Hero::primary(25)===null || (int)Hero::primary(25)->id!==$a,'tenant isolation');
 $blocked=false;try{Hero::save($a,25,true);}catch(InvalidArgumentException $e){$blocked=true;}$check($blocked,'reject cross-tenant save');
 Hero::save($b,19,true);$check(Hero::selectedId(19)===$b,'replace primary');
 Hero::save($a,19,false);$check(Hero::selectedId(19)===$b,'unchecking old primary preserves new');
 Hero::saveFromEditor($a,19,[]);$check(Hero::selectedId(19)===$b,'API/import without marker preserves primary');
 Hero::saveFromEditor($a,19,['hero_primary_control'=>1,'hero_primary'=>1]);$check(Hero::selectedId(19)===$a,'editor selection');
 $check(Hero::primary(19,'en')===null,'no untranslated primary in language list');
 foreach(['private','password'] as $visibility){$db->prepare('UPDATE blog_posts SET visibility=? WHERE id=?')->execute([$visibility,$a]);$check(Hero::primary(19)===null,'private primary excluded');}
 $db->prepare("UPDATE blog_posts SET visibility='public',status='draft' WHERE id=?")->execute([$a]);$check(Hero::primary(19)===null,'draft primary excluded');
 $db->prepare("UPDATE blog_posts SET status='published',post_type='docs' WHERE id=?")->execute([$a]);$check(Hero::primary(19)===null,'docs primary excluded');
 $db->prepare("UPDATE blog_posts SET post_type='post',deleted_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$a]);$check(Hero::primary(19)===null,'deleted primary excluded');
 $db->prepare("UPDATE blog_posts SET deleted_at=NULL,published_at=CURRENT_TIMESTAMP + INTERVAL '1 day' WHERE id=?")->execute([$a]);$check(Hero::primary(19)===null,'future primary excluded');
 Hero::save($a,19,false);$check(Hero::selectedId(19)===0,'unpin primary');
 $primary=(object)['id'=>8];$list=[(object)['id'=>1],['id'=>8],(object)['id'=>2],(object)['id'=>3],(object)['id'=>4]];
 $ids=fn($list)=>array_map(fn($p)=>(int)(is_object($p)?$p->id:$p['id']),$list);
 $check($ids(Hero::pin($list,$primary,5))===[8,1,2,3,4],'primary first, no duplicates, others preserved');
 $check($ids(Hero::pin($list,null,5))===[1,8,2,3,4],'no primary leaves old order intact');
 $check($ids(Hero::pin([(object)['id'=>1]],$primary,5))===[8,1],'older primary outside current page included');
 echo "$count checks passed; temporary rows rolled back.\n";
} finally { $db->rollBack(); }
