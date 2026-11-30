<?php
/** Isolated authentication regressions: SQLite memory, temporary sessions, no production bootstrap. */
namespace Screenart\Musedock {
    class Logger {
        public static function log(...$args): void {}
        public static function exception(...$args): void {}
    }
}
namespace Screenart\Musedock\Security {
    class RateLimiter {
        public static int $failures = 0;
        public static bool $allowed = true;
        public static function checkDual(...$args): array { return ['allowed'=>self::$allowed,'reason'=>'ok','message'=>'blocked']; }
        public static function incrementDual(...$args): array { self::$failures++; return ['global_attempts'=>self::$failures]; }
        public static function clearDual(...$args): bool { return true; }
        public static function remaining(...$args): int { return 5; }
    }
    class SecurityEventLog { public static function log(...$args): void {} }
}
namespace {
    $sourceRoot = dirname(__DIR__, 2);
    define('APP_ROOT', sys_get_temp_dir());
    spl_autoload_register(function ($class) use ($sourceRoot): void {
        $prefix = 'Screenart\\Musedock\\';
        if (str_starts_with($class, $prefix)) {
            $file = $sourceRoot . '/core/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) require $file;
        }
    });
    \Screenart\Musedock\Env::load('/nonexistent-auth-security-test-env');
    ini_set('error_log', '/dev/null');
    ini_set('session.save_path', sys_get_temp_dir());
    function admin_path(): string { return 'admin'; }
    function tenant_id(): ?int { return $GLOBALS['tenant']['id'] ?? null; }
    function flash($type, $message): void { $_SESSION['_flash'][$type] = $message; }
    function __($key, ...$args): string { return $key; }
    function userCan($permission): bool { return \Screenart\Musedock\Helpers\PermissionHelper::currentUserCan($permission); }
    function verify_csrf_token($token): bool { return is_string($token) && hash_equals($_SESSION['_csrf_token'] ?? '', $token); }
    function check(bool $ok, string $what): void { if (!$ok) throw new \RuntimeException($what); }

    use Screenart\Musedock\Security\SessionSecurity;
    use Screenart\Musedock\Security\PermissionManager;
    use Screenart\Musedock\Security\TwoFactorAuth;

    function fixture(): PDO {
        $p = new PDO('sqlite::memory:');
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->sqliteCreateFunction('NOW', fn()=>gmdate('Y-m-d H:i:s'));
        $columns = 'id INTEGER PRIMARY KEY,tenant_id INTEGER,email TEXT,password TEXT,auth_version INTEGER DEFAULT 0,name TEXT,role TEXT,panel_status TEXT DEFAULT \'active\',is_root_admin INTEGER DEFAULT 0,is_root INTEGER DEFAULT 0,two_factor_enabled INTEGER DEFAULT 0,two_factor_secret TEXT,two_factor_recovery_codes TEXT,two_factor_enabled_at TEXT,two_factor_last_used_at TEXT';
        foreach (['admins','users','super_admins'] as $table) $p->exec('CREATE TABLE ' . $table . '(' . $columns . ')');
        $p->exec('CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT,description TEXT,tenant_id INTEGER,slug TEXT,is_system INTEGER); CREATE TABLE user_roles(user_id INTEGER,user_type TEXT,role_id INTEGER,tenant_id INTEGER); CREATE TABLE permissions(id INTEGER PRIMARY KEY,slug TEXT,tenant_id INTEGER,scope TEXT); CREATE TABLE role_permissions(role_id INTEGER,permission_id INTEGER,tenant_id INTEGER); CREATE TABLE user_permissions(id INTEGER PRIMARY KEY,user_id INTEGER,permission_slug TEXT,tenant_id INTEGER)');
        foreach (['admin'=>'admin','user'=>'user','super_admin'=>'super_admin'] as $kind=>$fk) {
            $p->exec('CREATE TABLE '.$kind.'_session_tokens('.$fk.'_id INTEGER,token TEXT,expires_at TEXT,last_used_at TEXT)');
        }
        $hash = password_hash(' pass ', PASSWORD_DEFAULT);
        foreach (['admins'=>1,'users'=>1,'super_admins'=>null] as $table=>$tenant) {
            $p->prepare('INSERT INTO '.$table.'(id,tenant_id,email,password,name,role,is_root_admin,two_factor_secret) VALUES(1,?,?,?,?,?,1,?)')
              ->execute([$tenant,'admin@example.test',$hash,'Operator',$table==='super_admins'?'superadmin':'admin','JBSWY3DPEHPK3PXP']);
        }
        $prop = new ReflectionProperty(\Screenart\Musedock\Database::class,'connection');
        $prop->setAccessible(true); $prop->setValue(null,$p);
        return $p;
    }
    function identity(PDO $p,string $table='admins'): array {
        $row=$p->query('SELECT * FROM '.$table.' WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        return ['id'=>1,'tenant_id'=>$row['tenant_id'],'email'=>$row['email'],'auth_version'=>(int)$row['auth_version'],'role'=>$row['role'],'credential_stamp'=>hash('sha256',$row['password'])];
    }
    function pending(PDO $p): void {
        $p->exec('UPDATE super_admins SET two_factor_enabled=1');
        $_SESSION['2fa_pending_user_id']=1;
        $_SESSION['2fa_pending_user_type']='super_admin';
        $_SESSION['2fa_pending_user_data']=identity($p,'super_admins');
        $_SESSION['2fa_pending_expires']=time()+300;
        $_SESSION['2fa_pending_attempts']=0;
        $_SESSION['2fa_pending_remember']=true;
    }
    function totp(): string {
        $r=new ReflectionMethod(TwoFactorAuth::class,'generateTOTP');$r->setAccessible(true);
        return $r->invoke(null,'JBSWY3DPEHPK3PXP',(int)floor(time()/30));
    }
    $scenario=$argv[1]??null;
    if ($scenario === null) {
        $cases=['session-config','legacy-super-2fa','identity','roles','legacy-permissions','super-login-2fa','super-verify','expired','exhausted','revoked','invalid-code','rate-blocked','permissions','auth-failure','remember-2fa','remember-admin','recovery','token-shape'];
        foreach ($cases as $case) {
            $pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,$case],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
            $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
            fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($proc);
            check($status===0 && str_contains($stdout,'PASS '.$case),$case.': '.$stdout.' '.$stderr);
            echo 'PASS '.$case."\n";
        }
        echo "PASS: 18 authentication security scenarios\n";
        exit;
    }
    $db=fixture();
    session_start();
    $_SESSION=['last_active'=>time(),'_csrf_token'=>str_repeat('a',64)];
    $_SERVER['REMOTE_ADDR']='127.0.0.1';
    $_SERVER['REQUEST_URI']='/musedock/login';
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=['_csrf'=>$_SESSION['_csrf_token']];
    $assertion=function(){};
    register_shutdown_function(function() use (&$assertion,$scenario): void {
        $assertion();
        if (session_status()===PHP_SESSION_ACTIVE) session_destroy();
        echo 'PASS '.$scenario."\n";
    });
    switch ($scenario) {
        case 'session-config':
            session_destroy();
            $fixed = 'fixed' . bin2hex(random_bytes(20));
            session_id($fixed);
            $_COOKIE[session_name()] = $fixed;
            putenv('SESSION_SECURE=true');
            SessionSecurity::openSession();
            check(session_id() !== $fixed,'strict mode rejects an uninitialized attacker-chosen session id');
            check((bool)ini_get('session.use_strict_mode'),'strict mode configured at first opening');
            check((bool)ini_get('session.use_only_cookies'),'session ids accepted only from cookies');
            check(!(bool)ini_get('session.use_trans_sid'),'session ids never propagate in URLs');
            check(session_get_cookie_params()['secure'] && session_get_cookie_params()['httponly'],'secure HttpOnly cookie applies before first session');
            break;
        case 'legacy-super-2fa':
            $db->exec('UPDATE super_admins SET two_factor_enabled=1');
            $_SESSION['super_admin']=identity($db,'super_admins');
            check(SessionSecurity::getAuthenticatedUser()===null,'legacy superadmin sessions without second-factor proof must authenticate again');
            break;
        case 'identity':
            $GLOBALS['tenant']=['id'=>1];$_SESSION['admin']=identity($db);
            check(SessionSecurity::getAuthenticatedUser()['type']==='admin','own tenant allowed');
            $GLOBALS['tenant']=['id'=>2];
            check(SessionSecurity::getAuthenticatedUser()===null,'cached identity does not cross tenants');
            $GLOBALS['tenant']=['id'=>1];$_SESSION['admin']=identity($db);$db->exec("UPDATE admins SET panel_status='disabled'");SessionSecurity::clearAuthenticationCache();
            check(SessionSecurity::getAuthenticatedUser()===null,'disabled administrator rejected');
            $_SESSION['user']=identity($db,'users');
            check(SessionSecurity::getAuthenticatedUser()['type']==='user','web user revalidated');
            $db->exec("UPDATE users SET password='changed'");SessionSecurity::clearAuthenticationCache();
            check(SessionSecurity::getAuthenticatedUser()===null,'password change revokes stamped user session');
            $_SESSION['user']=identity($db,'users');$db->exec('DELETE FROM users');SessionSecurity::clearAuthenticationCache();
            check(SessionSecurity::getAuthenticatedUser()===null,'deleted user session rejected');
            $_SESSION['super_admin']=identity($db,'super_admins');$db->exec("UPDATE super_admins SET role='restricted'");
            check(SessionSecurity::getAuthenticatedUser()['role']==='restricted','database role supersedes stale session role');
            break;
        case 'roles':
            $db->exec("INSERT INTO roles VALUES(10,'Manager','',1,'manager',0),(11,'Global','',NULL,'global',0); INSERT INTO user_roles VALUES(1,'admin',10,1)");
            check(PermissionManager::userHasRole(1,'Manager',1,'admin'),'typed admin role granted');
            check(!PermissionManager::userHasRole(1,'Manager',1,'user'),'same numeric web user id does not inherit admin role');
            check(!PermissionManager::userHasRole(1,'Manager',1,'super_admin'),'global identity not tenant admin');
            $db->exec("UPDATE user_roles SET tenant_id=2");
            check(!PermissionManager::userHasRole(1,'Manager',1,'admin'),'assignment from different tenant rejected');
            $db->exec("UPDATE user_roles SET tenant_id=1,user_type=NULL");
            check(PermissionManager::userHasRole(1,'Manager',1,'admin'),'legacy untyped role remains admin only');
            check(!PermissionManager::userHasRole(1,'Manager',1,'user'),'legacy role does not cross identity types');
            break;
        case 'legacy-permissions':
            $db->exec("UPDATE admins SET is_root_admin=0,role='operator'; INSERT INTO roles VALUES(10,'Manager','',1,'manager',0); INSERT INTO user_roles VALUES(1,NULL,10,1); INSERT INTO permissions VALUES(20,'pages.view',NULL,'tenant'); INSERT INTO role_permissions VALUES(10,20,1)");
            check(\Screenart\Musedock\Helpers\PermissionHelper::userCan(1,'pages.view',1,'admin'),'legacy untyped assignment grants admin permission');
            check(!\Screenart\Musedock\Helpers\PermissionHelper::userCan(1,'pages.view',1,'user'),'legacy assignment cannot leak permission to same-id web user');
            $db->exec("INSERT INTO admins(id,tenant_id,is_root_admin) VALUES(2,NULL,0); INSERT INTO user_permissions VALUES(1,2,'pages.view',NULL)");
            check(!\Screenart\Musedock\Helpers\PermissionHelper::userCan(2,'pages.view',1,'admin'),'global admin cannot become a tenant identity through unscoped permission');
            break;
        case 'super-login-2fa':
            $db->exec('UPDATE super_admins SET two_factor_enabled=1');$_POST += ['email'=>'ADMIN@example.test','password'=>' pass ','remember'=>'1'];
            $assertion=function(): void {
                check(!isset($_SESSION['super_admin']),'password alone must not open superadmin session');
                check(($_SESSION['2fa_pending_user_type']??'')==='super_admin','password starts second factor challenge');
                check(($_SESSION['2fa_pending_expires']??0)>time(),'challenge expires');
                check(!isset($_SESSION['persistent']),'challenge is not a persistent session');
            };
            (new \Screenart\Musedock\Controllers\Superadmin\AuthController())->authenticate();
            break;
        case 'super-verify':
            pending($db);$_POST['code']=totp();$oldSession=session_id();
            $assertion=function() use ($oldSession): void {
                check(isset($_SESSION['super_admin']),'valid factor opens session');
                check(SessionSecurity::getAuthenticatedUser()['type']==='super_admin','verified factor creates a valid revalidated principal');
                check(!isset($_SESSION['2fa_pending_user_id']),'challenge consumed');
                check(session_id()!==$oldSession,'session rotates on completion');
                check(!isset($_SESSION['persistent']),'superadmin remember does not bypass future second factors');
            };
            (new \Screenart\Musedock\Controllers\Superadmin\TwoFactorController())->verifyCode();
            break;
        case 'expired': case 'exhausted': case 'revoked':
            pending($db);$_POST['code']=totp();
            if($scenario==='expired')$_SESSION['2fa_pending_expires']=time()-1;
            if($scenario==='exhausted')$_SESSION['2fa_pending_attempts']=5;
            if($scenario==='revoked')$db->exec('UPDATE super_admins SET auth_version=1');
            $assertion=function(): void { check(!isset($_SESSION['super_admin']),'invalid challenge cannot authenticate');check(!isset($_SESSION['2fa_pending_user_id']),'invalid challenge cleared'); };
            (new \Screenart\Musedock\Controllers\Superadmin\TwoFactorController())->verifyCode();
            break;
        case 'invalid-code':
            pending($db);$_POST['code']='wrong';
            $assertion=function(): void { check(!isset($_SESSION['super_admin']),'incorrect factor rejected');check(\Screenart\Musedock\Security\RateLimiter::$failures===1,'incorrect factor tracked outside session');check($_SESSION['2fa_pending_attempts']===1,'challenge counts attempts'); };
            (new \Screenart\Musedock\Controllers\Superadmin\TwoFactorController())->verifyCode();
            break;
        case 'rate-blocked':
            pending($db);$_POST['code']=totp();\Screenart\Musedock\Security\RateLimiter::$allowed=false;
            $assertion=function(): void {check(!isset($_SESSION['super_admin']),'blocked second factor rejected');check(!isset($_SESSION['2fa_pending_user_id']),'blocked challenge cleared');};
            (new \Screenart\Musedock\Controllers\Superadmin\TwoFactorController())->verifyCode();
            break;
        case 'permissions':
            $_SESSION['super_admin']=identity($db,'super_admins');
            $assertion=function(): void {check(http_response_code()===403,'non-root superadmin must satisfy requested permission');};
            (new \Screenart\Musedock\Middlewares\PermissionMiddleware('settings.edit'))->handle();
            throw new RuntimeException('non-root superadmin bypassed permission gate');
        case 'auth-failure':
            $GLOBALS['tenant']=['id'=>1];$_SESSION['admin']=identity($db);$db->exec('ALTER TABLE admins RENAME TO unavailable_admins');
            $assertion=function(): void {check(http_response_code()===503,'failed full identity validation closes access');};
            (new \Screenart\Musedock\Middlewares\AuthMiddleware())->handle();
            throw new RuntimeException('identity failure allowed access');
        case 'remember-2fa':
            $db->exec('UPDATE super_admins SET two_factor_enabled=1');$_COOKIE['remember_token']=str_repeat('b',64);
            $db->prepare('INSERT INTO super_admin_session_tokens VALUES(1,?,?,NULL)')->execute([hash('sha256',$_COOKIE['remember_token']),'2099-01-01']);
            check(!SessionSecurity::checkRemembered(true),'legacy superadmin remember token cannot bypass 2FA');
            check(!isset($_SESSION['super_admin']),'remember creates no authenticated principal');
            break;
        case 'remember-admin':
            $GLOBALS['tenant']=['id'=>1];$_COOKIE['remember_token']=str_repeat('c',64);
            $db->prepare('INSERT INTO admin_session_tokens VALUES(1,?,?,NULL)')->execute([hash('sha256',$_COOKIE['remember_token']),'2099-01-01']);
            $oldSession=session_id();
            check(SessionSecurity::checkRemembered(true),'valid tenant remember token restores identity');
            check(session_id()!==$oldSession,'remember authentication always rotates the session including internal restores');
            check(SessionSecurity::getAuthenticatedUser()['type']==='admin','remembered identity is revalidated');
            unset($_SESSION['admin']);$GLOBALS['tenant']=['id'=>2];
            check(!SessionSecurity::checkRemembered(true),'same token rejected from another tenant');
            break;
        case 'recovery':
            $db->prepare('UPDATE admins SET two_factor_recovery_codes=? WHERE id=1')->execute([json_encode([password_hash('12345678',PASSWORD_DEFAULT)])]);
            check(TwoFactorAuth::verifyRecoveryCode(1,'1234-5678','admin'),'valid recovery accepted');
            check(!TwoFactorAuth::verifyRecoveryCode(1,'1234-5678','admin'),'recovery cannot be reused');
            $db->prepare('INSERT INTO admin_session_tokens VALUES(1,?,?,NULL)')->execute(['old','2099-01-01']);
            check(TwoFactorAuth::enable(1,'JBSWY3DPEHPK3PXP',['1111-2222'],'admin'),'factor enabled');
            check((int)$db->query('SELECT COUNT(*) FROM admin_session_tokens')->fetchColumn()===0,'enabling factor revokes previously issued remember tokens');
            try {TwoFactorAuth::isEnabled(1,'invalid');throw new RuntimeException('unknown type accepted');}catch(InvalidArgumentException $expected){}
            break;
        case 'token-shape':
            $_COOKIE['remember_token']=['malformed'];
            check(!SessionSecurity::checkRemembered(true),'array cookie fails safely');
            $_COOKIE['remember_token']='short';
            check(!SessionSecurity::checkRemembered(true),'wrong token format rejected');
            break;
        default: throw new RuntimeException('Unknown scenario');
    }
}
