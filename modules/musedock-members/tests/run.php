<?php
/** Isolated regression tests: all DML is rolled back; transport is an in-memory double. */
require __DIR__.'/support.php';
use MuseDockForms\Forms;
use MuseDockMembers\Members;
use MuseDockMembers\Passwords;
use MuseDockMembers\Controller;
$db->beginTransaction();
try {
    fixtureBasics();$tid=900071001;$GLOBALS['tenant']=['id'=>$tid];
    $fixture='$P$BiZiYbQXgRhU2Lz9INZOShKFwxEVo51';
    ok(Passwords::verify('Fixture-Only-Password-2026',$fixture),'Portable WP hash');
    ok(!Passwords::verify('wrong',$fixture),'Wrong password rejected');
    ok(!Passwords::verify('x','$P$z12345678'.str_repeat('x',22)),'Excessive work factor rejected');
    $bcrypt=password_hash('Fixture-Only-Password-2026',PASSWORD_BCRYPT);
    ok(Passwords::verify('Fixture-Only-Password-2026',$bcrypt),'Native hash');
    $wp='$wp'.password_hash(base64_encode(hash_hmac('sha384','Fixture-Only-Password-2026','wp-sha384',true)),PASSWORD_BCRYPT);
    ok(Passwords::verify('Fixture-Only-Password-2026',$wp),'Modern WP hash');
    $fields=[['key'=>'email','type'=>'email','label'=>'Email','required'=>true],['key'=>'choices','type'=>'checkboxes','label'=>'Choices','options'=>['A','B']]];
    [$v,$e]=Forms::validate($fields,['email'=>'a@example.test','choices'=>['A']]);ok(!$e&&$v['choices']===['A'],'Valid form');
    [, $e]=Forms::validate($fields,['email'=>'bad','choices'=>['injected']]);ok(count($e)===2,'Invalid email and option');
    [, $e]=Forms::validate($fields,['email'=>['a@example.test']]);ok(isset($e['email']),'Array injection rejected');
    ok(!str_contains(Forms::fields([['key'=>'a','type'=>'text','label'=>'<script>x</script>']],['a'=>'"><script>x</script>']),'<script>'),'HTML escaped');
    $fields=[['key'=>'user_email','type'=>'email','label'=>'Email','required'=>true],['key'=>'first_name','type'=>'text','label'=>'Name'],['key'=>'last_name','type'=>'text','label'=>'Surname']];
    $fid=fixtureId('INSERT INTO md_forms (tenant_id,slug,title,fields) VALUES (?,?,?,?)',[$tid,'fixture-only','Fixture',json_encode($fields)]);
    $form=Forms::form('fixture-only');ok($form['title']==='Fixture','Own tenant form');
    $GLOBALS['tenant']['id']=$tid+1;ok(Forms::form('fixture-only')===null,'Other tenant form blocked');$GLOBALS['tenant']['id']=$tid;
    $id=Members::register($form,['user_email'=>'registered@example.test','first_name'=>'Registered','last_name'=>'Fixture'],'Fixture-Only-Password-2026');
    ok(Members::login('registered@example.test','Fixture-Only-Password-2026')===null,'Pending registration cannot log in');
    ok((int)Forms::query('SELECT COUNT(*) FROM md_form_submissions WHERE tenant_id=? AND form_id=?',[$tid,$fid])->fetchColumn()===1,'Registration stores one submission');
    fixtureAdmin();$_POST=['_csrf'=>csrf_token(),'status'=>'approved'];(new Controller())->review($id);
    $m=Members::login('registered@example.test','Fixture-Only-Password-2026');ok($m!==null,'Approved member login');
    unset($_SESSION['admin']);ok(Members::current()!==null,'Member session works without panel account');
    ok(!isset($_SESSION['user'])&&!isset($_SESSION['super_admin']),'No CMS privilege elevation');
    $GLOBALS['tenant']['id']=$tid+1;ok(Members::current()===null,'Cross-tenant session blocked');$GLOBALS['tenant']['id']=$tid;
    Forms::query('UPDATE md_members SET password_hash=? WHERE tenant_id=? AND id=?',[$fixture,$tid,$id]);
    ok(Members::login('registered@example.test','Fixture-Only-Password-2026')!==null,'Legacy password login');
    ok(password_verify('Fixture-Only-Password-2026',Forms::query('SELECT password_hash FROM md_members WHERE tenant_id=? AND id=?',[$tid,$id])->fetchColumn()),'Legacy password upgraded');
    ok(array_keys(Members::safePublic($m))===['name','member_type'],'Public allowlist unchanged');
    $_POST=['_csrf'=>csrf_token(),'email'=>'registered@example.test'];(new Controller())->requestReset();
    $mail=\Screenart\Musedock\Mail\Mailer::$sent[0];ok($mail['tenant']===$tid&&$mail['to']==='registered@example.test','Recovery uses correct tenant transport');
    preg_match('/token=([a-f0-9]{64})/',$mail['text'],$matches);$raw=$matches[1];
    $_POST=['_csrf'=>csrf_token(),'token'=>$raw,'password'=>'Changed-Fixture-Password-2026'];(new Controller())->resetPassword();
    ok(Members::current()===null,'Recovery invalidates old session');
    ok(Members::login('registered@example.test','Changed-Fixture-Password-2026')!==null,'Recovery password works');
    (new Controller())->resetPassword();ok(http_response_code()===422,'Recovery token cannot be reused');
    Forms::query('UPDATE md_members SET public_profile=1 WHERE tenant_id=? AND id=?',[$tid,$id]);
    $html=(new Controller())->directory();ok(str_contains($html,'Registered Fixture'),'Legacy directory still lists opted-in member');
    ok(!str_contains($html,'registered@example.test')&&!str_contains($html,'PRIVATE'),'Legacy directory hides private data');
    fixtureAdmin();$_POST=['_csrf'=>csrf_token(),'status'=>'rejected'];(new Controller())->review($id);
    ok(Members::current()===null,'Rejection revokes session');
    $html=(new Controller())->directory();ok(!str_contains($html,'Registered Fixture'),'Rejected member disappears');
    $other=fixtureMember($tid+1,'Other','awaiting_admin_review');$_POST=['_csrf'=>csrf_token(),'status'=>'approved'];(new Controller())->review($other);
    ok(Forms::query('SELECT status FROM md_members WHERE tenant_id=? AND id=?',[$tid+1,$other])->fetchColumn()==='awaiting_admin_review','Cross-tenant review is a no-op');
    $_POST=['_csrf'=>'wrong'];try {Forms::csrf();throw new RuntimeException('Invalid CSRF accepted');} catch (RuntimeException $e) {ok(http_response_code()===419,'Invalid CSRF rejected');}
    $db->rollBack();echo "OK Members ($driver): $count checks, synthetic fixtures rolled back, no external mail.\n";
} catch (Throwable $e) {if ($db->inTransaction())$db->rollBack();throw $e;}
