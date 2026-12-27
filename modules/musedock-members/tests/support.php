<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
/** Hermetic harness. Only explicitly named /tmp socket instances are accepted. Never loads .env. */
$testDsn=getenv('MMP_TEST_DSN')?:'';
if (!preg_match('#^(pgsql:host=/tmp/members-pro-test-[a-z0-9-]+/socket;port=[0-9]+;dbname=mpro_test|mysql:unix_socket=/tmp/members-pro-test-[a-z0-9-]+/socket/mysql.sock;dbname=mpro_test;charset=utf8mb4)$#D',$testDsn)) {
    throw new RuntimeException('Set MMP_TEST_DSN to an isolated /tmp/members-pro-test-*/socket instance with database mpro_test. Production DSNs are rejected.');
}
define('APP_ROOT',dirname(__DIR__,3));
date_default_timezone_set('UTC');
if (!function_exists('detectLanguage')) { function detectLanguage(bool $reset=false): string {return $GLOBALS['fixture_language']??'es';} }
if (!function_exists('userCan')) { function userCan(string $permission): bool { return (bool)($GLOBALS['fixture_permission']??false); } }
// Mail transport double: exercises recovery/contact without SMTP, DNS or external providers.
require __DIR__.'/transport.php';
require_once APP_ROOT.'/core/Env.php';
\Screenart\Musedock\Env::load('/dev/null');
require APP_ROOT.'/vendor/autoload.php';
putenv('APP_KEY=isolated-members-fixture-only');
require_once APP_ROOT.'/core/Helpers/hooks.php';
/** Keep all test DML rolled back, including base services that begin/commit their own transaction. */
final class MembersFixtureStatement extends PDOStatement {
    protected function __construct() {}
    public function execute(?array $params=null): bool {
        if ($GLOBALS['fixture_sql_capture']??false) $GLOBALS['fixture_sql_log'][]=$this->queryString;
        return parent::execute($params);
    }
}
final class MembersFixturePDO extends PDO {
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        if ($GLOBALS['fixture_sql_capture']??false) $GLOBALS['fixture_sql_log'][]=$query;
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
    }
    public function exec(string $statement): int|false {
        if ($GLOBALS['fixture_sql_capture']??false) $GLOBALS['fixture_sql_log'][]=$statement;
        return parent::exec($statement);
    }

    private int $depth=0;
    public function beginTransaction(): bool { if ($this->depth++===0) return parent::beginTransaction(); $this->exec('SAVEPOINT fixture_'.$this->depth);return true; }
    public function commit(): bool { if ($this->depth>1) {$this->exec('RELEASE SAVEPOINT fixture_'.$this->depth--);return true;} $this->depth=0;return parent::commit(); }
    public function rollBack(): bool { if ($this->depth>1) {$this->exec('ROLLBACK TO SAVEPOINT fixture_'.$this->depth--);return true;} $this->depth=0;return parent::rollBack(); }
}
$db=new MembersFixturePDO($testDsn,getenv('MMP_TEST_USER')?:'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->setAttribute(PDO::ATTR_STATEMENT_CLASS,[MembersFixtureStatement::class]);
$GLOBALS['__musedock_pdo']=$db;
$driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);
$property=new ReflectionProperty(\Screenart\Musedock\Database::class,'driver');$property->setAccessible(true);
$property->setValue(null,$driver==='pgsql'?new \Screenart\Musedock\Database\Drivers\PostgreSQLDriver():new \Screenart\Musedock\Database\Drivers\MySQLDriver());
require_once APP_ROOT.'/modules/musedock-forms/src/Forms.php';
require_once dirname(__DIR__).'/src/Passwords.php';
require_once dirname(__DIR__).'/src/Members.php';
require_once dirname(__DIR__).'/src/UserMenu.php';
require_once dirname(__DIR__).'/src/Controller.php';
(require APP_ROOT.'/modules/musedock-forms/migrate.php')($db);
(require dirname(__DIR__).'/migrate.php')($db);
$key=$driver==='mysql'?'`key`':'"key"';
$db->exec("CREATE TABLE IF NOT EXISTS tenant_settings (tenant_id BIGINT NOT NULL,$key VARCHAR(190) NOT NULL,value TEXT,PRIMARY KEY(tenant_id,$key))");
$db->exec('CREATE TABLE IF NOT EXISTS themes (slug VARCHAR(100),active SMALLINT)');
$db->exec('CREATE TABLE IF NOT EXISTS tenants (id BIGINT PRIMARY KEY,domain VARCHAR(255) NOT NULL)');
$db->exec('CREATE TABLE IF NOT EXISTS languages (tenant_id BIGINT,code VARCHAR(8),active SMALLINT)');
$db->exec('CREATE TABLE IF NOT EXISTS modules (id BIGINT PRIMARY KEY,slug VARCHAR(100),active SMALLINT)');
$db->exec('CREATE TABLE IF NOT EXISTS tenant_modules (tenant_id BIGINT,module_id BIGINT,enabled SMALLINT)');
$db->exec('CREATE TABLE IF NOT EXISTS admins (id BIGINT PRIMARY KEY,tenant_id BIGINT,name VARCHAR(255),email VARCHAR(255),password VARCHAR(255),panel_status VARCHAR(20),auth_version INT DEFAULT 0)');
$db->exec('CREATE TABLE IF NOT EXISTS rate_limits (identifier VARCHAR(255) PRIMARY KEY,attempts INT NOT NULL,expires_at TIMESTAMP NOT NULL,created_at TIMESTAMP NOT NULL)');
foreach (['pages','blog_posts','page_translations','blog_post_translations','slugs'] as $table) $db->exec("CREATE TABLE IF NOT EXISTS $table (id BIGINT,tenant_id BIGINT,slug VARCHAR(255))");
$_SERVER['REQUEST_URI']='/__synthetic'; $_SERVER['REMOTE_ADDR']='192.0.2.1';
session_save_path(sys_get_temp_dir());session_start(); $_SESSION=[];
$count=0;
function ok($value,string $message): void { global $count;if (!$value) throw new RuntimeException($message);$count++; }
function rejects(callable $fn,string $message): void {try {$fn();} catch (DomainException|InvalidArgumentException|OverflowException $e) {ok(true,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
function fixtureId(string $sql,array $args): int {
    global $db,$driver;$q=$db->prepare($sql.($driver==='pgsql'?' RETURNING id':''));$q->execute($args);return $driver==='pgsql'?(int)$q->fetchColumn():(int)$db->lastInsertId();
}
function fixtureMember(int $tenant,string $name='Fixture',string $status='approved'): int {
    $email=strtolower(str_replace(' ','-',$name)).'@example.test';
    return fixtureId('INSERT INTO md_members (tenant_id,email,username,password_hash,display_name,status,profile) VALUES (?,?,?,?,?,?,?)',[$tenant,$email,$email,password_hash('Fixture-Only-Password-2026',PASSWORD_DEFAULT),$name,$status,json_encode(['first_name'=>$name,'DNI'=>'PRIVATE-FIXTURE','city'=>'PRIVATE-EXACT-CITY'])]);
}
function fixtureSession(int $tenant,int $member): void {
    $GLOBALS['tenant']=['id'=>$tenant];$_SESSION['md_members'][$tenant]=['id'=>$member,'version'=>1,'expires'=>time()+3600];
}
function fixtureAdmin(int $tenant=900071001): void {
    $GLOBALS['fixture_permission']=true;$_SESSION['admin']=['id'=>1,'tenant_id'=>$tenant,'auth_version'=>0];
}
function fixtureBasics(): void {
    global $db;$q=$db->prepare('INSERT INTO tenants (id,domain) VALUES (?,?)');$q->execute([900071001,'fixture.example.test']);$q->execute([900071002,'other.example.test']);
    $db->exec("INSERT INTO admins (id,tenant_id,name,email,password,panel_status) VALUES (1,900071001,'Fixture admin','admin@example.test','unused','active')");
    $db->exec("INSERT INTO languages (tenant_id,code,active) VALUES (900071001,'es',1),(900071001,'en',1),(900071002,'es',1),(900071002,'en',1)");
}
