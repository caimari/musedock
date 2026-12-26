<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;

/**
 * Authorization Code + S256, exact resource binding, rotating one-use refresh tokens.
 * Acceso de máquina (23-12-2026, para MuseRelay): client_credentials en clientes marcados como «servicio» por quien
 * administra la conexión. Sin refresh_token y sin caducidad del cliente: el acceso dura 1 h y el cliente pide otro.
 */
final class Authorization
{
    /** Segundos durante los que repetir un refresco ya usado se trata como un reintento, no como un robo. */
    public const REFRESH_GRACE = 45;
    /** Repeticiones máximas de un mismo refresco dentro del margen. */
    public const REFRESH_REPLAYS = 3;
    public function __construct(public Store $store) {}
    public function createClient(string $resource, string $name, string $callback, array $scopes, array $sites = [], array $groups = [], string $networks = ''): array
    {
        if (!$this->store->resource($resource) || !Policy::callback($callback) || trim($name) === '' || strlen($name) > 100) throw new RuntimeException('Datos del cliente no válidos.');
        $scopes = Policy::requestedScopes(implode(' ', $scopes), Policy::scopes($resource));
        $secret = 'cms_secret_' . bin2hex(random_bytes(32));
        $c = ['id'=>'cms_client_'.bin2hex(random_bytes(16)), 'resource'=>$resource, 'name'=>strip_tags($name),
            'callback'=>$callback, 'secret_hash'=>hash('sha256',$secret), 'scopes'=>$scopes, 'sites'=>array_values(array_unique(array_map('intval',$sites))),
            'groups'=>array_values(array_unique(array_map('intval',$groups))), 'networks'=>Network::parse($networks), 'revision'=>1, 'enabled'=>true, 'created'=>time()];
        $this->store->putClient($c);
        return ['client'=>$c,'secret'=>$secret];
    }
    public function rotateSecret(string $resource, string $id): string
    {
        return $this->store->atomic(function () use ($resource, $id) {
            $c=$this->store->client($id);
            if (!$c || !$c['enabled'] || $c['resource']!==$resource) throw new RuntimeException('Cliente no autorizado.');
            if (($c['previous_secret_expires']??0)>time()) throw new RuntimeException('Finaliza la renovación pendiente antes de generar otro secreto.');
            $secret='cms_secret_'.bin2hex(random_bytes(32));
            $c['previous_secret_hash']=$c['secret_hash'];
            $c['previous_secret_expires']=time()+86400;
            $c['secret_hash']=hash('sha256',$secret);
            $this->store->putClient($c);
            return $secret;
        });
    }
    public function finishSecretRotation(string $resource, string $id): void
    {
        $this->store->atomic(function () use ($resource, $id) {
            $c=$this->store->client($id);
            if (!$c || !$c['enabled'] || $c['resource']!==$resource) throw new RuntimeException('Cliente no autorizado.');
            unset($c['previous_secret_hash'], $c['previous_secret_expires']);
            $this->store->putClient($c);
        });
    }
    /**
     * Cambia permisos/estado de un acceso. Si no se quita nada, no se anula nada: las autorizaciones vigentes que
     * concedió la misma persona que ahora edita ($actor) se ponen al día con los permisos del acceso (el asistente los
     * ve al actualizar sus herramientas). Las de otras personas siguen con los permisos que tenían hasta que vuelvan a
     * autorizar. Quitar un permiso o desactivar el acceso anula todo, como siempre.
     */
    public function reviseClient(string $resource, string $id, array $scopes, bool $enabled, int $actor=0): void
    {
        $c=$this->store->client($id);
        if (!$c || $c['resource']!==$resource) throw new RuntimeException('Cliente no encontrado.');
        $normalized=Policy::requestedScopes(implode(' ',$scopes),Policy::scopes($resource));
        $previous=$c['scopes']; $compare=$normalized; sort($previous); sort($compare);
        if ($actor>0 && $enabled && $c['enabled'] && !array_diff($previous,$normalized)) {
            // Nada se quita: al guardar, las autorizaciones vigentes de quien edita quedan al día con el acceso.
            $c['scopes']=$normalized; $this->store->putClient($c);
            foreach ($this->store->all('SELECT data FROM grants WHERE client=?',[$id]) as $row) {
                $g=$this->store->decode($row);
                if (empty($g['active']) || (int)($g['actor']??0)!==$actor || $g['revision']!==$c['revision'] || !array_diff($normalized,$g['scopes'])) continue;
                $g['scopes']=array_values(array_unique(array_merge($g['scopes'],$normalized))); $this->store->putGrant($g);
            }
            return;
        }
        if ($previous===$compare && $c['enabled']===$enabled) return;
        $c['scopes']=$normalized;
        $c['enabled']=$enabled; $c['revision']++; $this->store->putClient($c);
        $this->invalidateClient($id);
    }
    public function invalidateClient(string $id): void
    {
        foreach ($this->store->all('SELECT data FROM grants WHERE client=?',[$id]) as $row) {
            $g=$this->store->decode($row); $g['active']=false; $this->store->putGrant($g);
        }
        $this->store->run("UPDATE requests SET status='revoked' WHERE client=? AND status='pending'",[$id]);
    }
    public function validateRequest(string $resource, array $p): array
    {
        $r=$this->store->resource($resource); $c=$this->store->client((string)($p['client_id']??''));
        if (!$r || !$r['enabled'] || !$c || !$c['enabled'] || $c['resource']!==$resource) throw new RuntimeException('Cliente o servicio desactivado.');
        if (($p['redirect_uri']??'')!==$c['callback'] || !Policy::callback($c['callback'])) throw new RuntimeException('Callback no autorizado.');
        if (($p['response_type']??'')!=='code' || ($p['code_challenge_method']??'')!=='S256'
            || !preg_match('/^[A-Za-z0-9_-]{43}$/D',(string)($p['code_challenge']??''))) throw new RuntimeException('Se requiere PKCE S256.');
        if (($p['resource']??'')!==$r['url']) throw new RuntimeException('Recurso OAuth no autorizado.');
        // Asistentes como Claude solo piden el ámbito de lectura que anuncia el 401 (o ninguno): en ese caso se
        // ofrecen los permisos que el administrador eligió para este acceso; la pantalla de consentimiento los muestra.
        $askedScope=trim((string)($p['scope']??''));
        if (($askedScope==='' || $askedScope===Policy::READ) && in_array(Policy::READ,$c['scopes'],true)) $askedScope=implode(' ',$c['scopes']);
        // Se rechaza lo que no esté permitido, pero se ofrece TODO lo que el administrador dio a este acceso: ChatGPT
        // conserva la lista de ámbitos de cuando se instaló y, si no, un permiso añadido después no llegaría nunca.
        // La pantalla de consentimiento enseña la lista completa antes de aprobar.
        Policy::requestedScopes($askedScope,$c['scopes']);
        $scopes=array_values($c['scopes']);
        return ['resource'=>$resource,'client'=>$c['id'],'callback'=>$c['callback'],'challenge'=>$p['code_challenge'],
            'scopes'=>$scopes,'state'=>substr((string)($p['state']??''),0,2048),'revision'=>$c['revision'],'resource_revision'=>$r['revision'],'created'=>time()];
    }
    public function consent(array $pending, int $actor): string
    {
        $r=$this->store->resource($pending['resource']); $c=$this->store->client($pending['client']);
        if (!$r || !$c || !$r['enabled'] || !$c['enabled'] || $actor===0 || $pending['created']<time()-900
            || $c['revision']!==$pending['revision'] || $r['revision']!==$pending['resource_revision']) throw new RuntimeException('Consentimiento caducado.');
        $g=['id'=>bin2hex(random_bytes(24)),'client'=>$c['id'],'resource'=>$r['id'],'actor'=>$actor,'scopes'=>$pending['scopes'],
            'revision'=>$c['revision'],'resource_revision'=>$r['revision'],'active'=>true,'created'=>time()];
        $raw='cms_code_'.bin2hex(random_bytes(32));
        $code=$pending+['grant'=>$g['id'],'expires'=>time()+300];
        $this->store->atomic(function () use ($g,$raw,$code) {
            $this->store->putGrant($g);
            $this->store->run('INSERT INTO codes(hash,data) VALUES(?,?)',[hash('sha256',$raw),Store::json($code)]);
            $this->store->event($g['resource'],'consent.approved',$g['actor'],['client'=>$g['client']]);
        });
        return $raw;
    }
    public function authenticateClient(string $resource, string $authorization): array
    {
        if (!preg_match('/^Basic\s+(.+)$/i',$authorization,$m)) throw new RuntimeException('Se requiere client_secret_basic.');
        $decoded=base64_decode($m[1],true);
        if (!$decoded || !str_contains($decoded,':')) throw new RuntimeException('Cliente no autorizado.');
        [$id,$secret]=array_map('urldecode',explode(':',$decoded,2));
        $c=$this->store->client($id);
        $hash=hash('sha256',$secret);
        $valid=$c && (hash_equals($c['secret_hash'],$hash) || (($c['previous_secret_expires']??0)>time() && hash_equals($c['previous_secret_hash']??'',$hash)));
        if (!$c || !$c['enabled'] || $c['resource']!==$resource || !$valid) throw new RuntimeException('Cliente no autorizado.');
        return $c;
    }
    /**
     * Activa o desactiva el acceso de máquina (client_credentials) de un cliente. $actor es la persona del panel que
     * lo autoriza y queda como titular: las llamadas usan sus permisos vigentes (si deja de tenerlos, se corta).
     * Desactivarlo anula la autorización de máquina y sus accesos al momento.
     */
    public function setService(string $resource, string $id, bool $on, int $actor): array
    {
        return $this->store->atomic(function () use ($resource, $id, $on, $actor) {
            $c=$this->store->client($id);
            if (!$c || $c['resource']!==$resource) throw new RuntimeException('Cliente no encontrado.');
            if ($on && $actor===0) throw new RuntimeException('Hace falta una persona del panel como titular.');
            if (!empty($c['service']['grant']) && ($g=$this->store->grant($c['service']['grant']))) { $g['active']=false; $this->store->putGrant($g); }
            if ($on) $c['service']=['actor'=>$actor,'since'=>time(),'grant'=>null];
            else unset($c['service']);
            $this->store->putClient($c);
            $this->store->event($resource,$on?'client.service.enabled':'client.service.disabled',$actor,['client'=>$id]);
            return $c;
        });
    }
    /** Concesión de máquina: un acceso de 1 h con los permisos del cliente, sin refresh_token. */
    private function clientCredentials(array $c, array $r, array $p): array
    {
        if (empty($c['service']['actor'])) throw new OAuthError('unauthorized_client','Este cliente no tiene activado el acceso de máquina (client_credentials).');
        if (isset($p['resource']) && $p['resource']!==$r['url']) throw new OAuthError('invalid_target','Indicador de recurso no válido: usa '.$r['url'].'.');
        $asked=trim((string)($p['scope']??''));
        if ($asked!=='' && array_diff(preg_split('/\s+/',$asked,-1,PREG_SPLIT_NO_EMPTY),$c['scopes'])) throw new OAuthError('invalid_scope','Ámbitos fuera de los permisos de este cliente.');
        return $this->store->atomic(function () use ($c,$r) {
            $c=$this->store->client($c['id']);
            $g=!empty($c['service']['grant'])?$this->store->grant($c['service']['grant']):null;
            if (!$c['enabled']) throw new OAuthError('invalid_client','Cliente desactivado.',401);
            if ($g && empty($g['active']) && $g['revision']===$c['revision'] && $g['resource_revision']===$r['revision'])
                throw new OAuthError('invalid_client','El acceso de máquina se revocó en el panel. Vuelve a activarlo allí.',401);
            if (!$g || !Policy::active($r,$c,$g)) {
                // Primera vez o permisos/servicio cambiados en el panel (nueva revisión): autorización nueva con los
                // permisos actuales. Una revocación manual (misma revisión) no se rehace sola: ver arriba.
                if ($g) { $g['active']=false; $this->store->putGrant($g); }
                $g=['id'=>bin2hex(random_bytes(24)),'client'=>$c['id'],'resource'=>$r['id'],'actor'=>(int)$c['service']['actor'],'scopes'=>array_values($c['scopes']),
                    'revision'=>$c['revision'],'resource_revision'=>$r['revision'],'active'=>true,'created'=>time(),'service'=>true];
                $this->store->putGrant($g);
                $c['service']['grant']=$g['id']; $this->store->putClient($c);
                $this->store->event($r['id'],'client.service.grant',$g['actor'],['client'=>$c['id']]);
            }
            $raw='cms_access_'.bin2hex(random_bytes(32));
            $this->store->run('INSERT INTO tokens(hash,type,family,data) VALUES(?,?,?,?)',[hash('sha256',$raw),'access',bin2hex(random_bytes(24)),Store::json(['grant'=>$g['id'],'client'=>$c['id'],'resource'=>$r['url'],'expires'=>time()+3600,'used'=>false])]);
            return ['access_token'=>$raw,'token_type'=>'Bearer','expires_in'=>3600,'scope'=>implode(' ',$g['scopes'])];
        });
    }
    public function exchange(array $c, array $p): array
    {
        $r=$this->store->resource($c['resource']);
        if (($p['grant_type']??'')==='client_credentials') {
            if (!$r || !$r['enabled']) throw new OAuthError('invalid_client','Servicio desactivado.',401);
            return $this->clientCredentials($c,$r,$p);
        }
        if (!$r || !$r['enabled'] || ($p['resource']??'')!==$r['url']) throw new RuntimeException('Recurso OAuth no autorizado.');
        $failure=null; $diedGrant=null;
        $result=$this->store->atomic(function () use ($c,$p,$r,&$failure,&$diedGrant) {
            if (($p['grant_type']??'')==='authorization_code') {
                $hash=hash('sha256',(string)($p['code']??''));
                $code=$this->store->decode($this->store->one('SELECT data FROM codes WHERE hash=?',[$hash]));
                if (!$code || $code['expires']<=time() || $code['client']!==$c['id'] || $code['resource']!==$r['id']
                    || ($p['redirect_uri']??'')!==$c['callback'] || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D',(string)($p['code_verifier']??''))
                    || !hash_equals($code['challenge'],Policy::challenge($p['code_verifier']))) throw new RuntimeException('Código o PKCE no válido.');
                $g=$this->store->grant($code['grant']);
                if (!$g || !Policy::active($r,$c,$g)) throw new RuntimeException('Consentimiento revocado.');
                $this->store->run('DELETE FROM codes WHERE hash=?',[$hash]);
                return $this->issue($g,bin2hex(random_bytes(24)),$r['url']);
            }
            if (($p['grant_type']??'')!=='refresh_token') throw new RuntimeException('Tipo de concesión no admitido.');
            $hash=hash('sha256',(string)($p['refresh_token']??''));
            $row=$this->store->one("SELECT * FROM tokens WHERE hash=? AND type='refresh'",[$hash]);
            $t=$this->store->decode($row);
            if (!$t || $t['client']!==$c['id'] || $t['resource']!==$r['url']) throw new RuntimeException('Refresh token no válido.');
            if (!empty($t['used'])) {
                // Repetición inmediata del mismo refresco (se perdió la respuesta, reintento por red cortada): no es un robo.
                // Dentro del margen se entrega un par nuevo equivalente, sin revocar, y con un máximo de repeticiones.
                // Pasado el margen, reutilizarlo sí revoca toda la familia.
                $usedAt=(int)($t['used_at']??0);
                if ($usedAt>0 && time()-$usedAt<=self::REFRESH_GRACE && (int)($t['replays']??0)<self::REFRESH_REPLAYS) {
                    $g=$this->store->grant($t['grant']);
                    if ($t['expires']<=time() || !$g || !Policy::active($r,$c,$g)) throw new RuntimeException('Token caducado o revocado.');
                    $t['replays']=(int)($t['replays']??0)+1; $this->store->run('UPDATE tokens SET data=? WHERE hash=?',[Store::json($t),$hash]);
                    $this->store->event($r['id'],'token.refresh_replayed',(int)($g['actor']??0),['client'=>$c['id'],'seconds'=>time()-$usedAt,'replay'=>$t['replays']]);
                    return $this->issue($g,$row['family'],$r['url']);
                }
                $this->revokeFamily($row['family']); $failure='Refresh token reutilizado; familia revocada.'; $diedGrant=$t['grant']; return null;
            }
            $g=$this->store->grant($t['grant']);
            if ($t['expires']<=time() || !$g || !Policy::active($r,$c,$g)) throw new RuntimeException('Token caducado o revocado.');
            $t['used']=true; $t['used_at']=time(); $this->store->run('UPDATE tokens SET data=? WHERE hash=?',[Store::json($t),$hash]);
            return $this->issue($g,$row['family'],$r['url']);
        });
        if ($failure) {
            // La familia ya está revocada: se avisa a quien autorizó la conexión (el correo sale desde el cron).
            if ($diedGrant && ($dead=$this->store->grant($diedGrant))) ConnectionNotice::died($this->store,$dead,ConnectionNotice::REFRESH_REUSED);
            throw new RuntimeException($failure);
        }
        return $result;
    }
    private function issue(array $g, string $family, string $url): array
    {
        $out=[];
        foreach (['access'=>3600,'refresh'=>30*86400] as $type=>$ttl) {
            $raw='cms_'.$type.'_'.bin2hex(random_bytes(32));
            $data=['grant'=>$g['id'],'client'=>$g['client'],'resource'=>$url,'expires'=>time()+$ttl,'used'=>false];
            $this->store->run('INSERT INTO tokens(hash,type,family,data) VALUES(?,?,?,?)',[hash('sha256',$raw),$type,$family,Store::json($data)]);
            $out[$type.'_token']=$raw;
        }
        return $out+['token_type'=>'Bearer','expires_in'=>3600,'scope'=>implode(' ',$g['scopes'])];
    }
    public function access(string $resource, string $raw): array
    {
        $r=$this->store->resource($resource);
        $row=$this->store->one("SELECT * FROM tokens WHERE hash=? AND type='access'",[hash('sha256',$raw)]);
        $t=$this->store->decode($row); $g=$t?$this->store->grant($t['grant']):null; $c=$g?$this->store->client($g['client']):null;
        if (!$r || !$t || $t['resource']!==$r['url'] || $t['expires']<=time() || $t['used'] || !$g || !$c || !Policy::active($r,$c,$g)) throw new RuntimeException('Token no válido para este recurso.');
        return ['resource'=>$r,'client'=>$c,'grant'=>$g,'family'=>$row['family']];
    }
    public function revoke(array $c, string $raw): void
    {
        $row=$this->store->one('SELECT * FROM tokens WHERE hash=?',[hash('sha256',$raw)]); $t=$this->store->decode($row);
        if ($t && $t['client']===$c['id']) $this->store->atomic(function () use ($row) { $this->revokeFamily($row['family']); });
    }
    private function revokeFamily(string $family): void
    {
        foreach ($this->store->all('SELECT hash,data FROM tokens WHERE family=?',[$family]) as $row) {
            $t=$this->store->decode($row); $t['used']=true;
            $g=$this->store->grant($t['grant']);
            if ($g) { $g['active']=false; $this->store->putGrant($g); }
            $this->store->run("UPDATE requests SET status='revoked' WHERE status='pending' AND json_extract(data,'$.grant')=?",[$t['grant']]);
            $this->store->run('UPDATE tokens SET data=? WHERE hash=?',[Store::json($t),$row['hash']]);
        }
    }
}
