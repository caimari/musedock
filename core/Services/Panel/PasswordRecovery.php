<?php
namespace Screenart\Musedock\Services\Panel;

use PDO;
use InvalidArgumentException;

/** One-use recovery tokens, bound to the account type and tenant that issued them. */
final class PasswordRecovery
{
    public function __construct(private PDO $db) {}

    public static function minutes(): int
    {
        return max(1, min(1440, (int)(getenv('PASSWORD_RESET_EXPIRY') ?: 60)));
    }

    public function issue(?int $tenant, array $account, string $type): string
    {
        $this->db->beginTransaction();
        try {
            $current = $this->account($tenant, $account['email'], $type, (int)$account['id']);
            if (!$current) throw new InvalidArgumentException('Invalid recovery account');
            $admin = $type === 'admin' ? (int)$current['id'] : null;
            $scope = $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ?';
            $args = $tenant === null ? [$current['email']] : [$current['email'], $tenant];
            $this->db->prepare("DELETE FROM password_resets WHERE email=? AND purpose='password_reset' AND $scope AND ".($admin === null ? 'admin_id IS NULL' : 'admin_id=?'))->execute($admin === null ? $args : [...$args, $admin]);
            $token = bin2hex(random_bytes(32));
            $this->db->prepare("INSERT INTO password_resets(email,token,purpose,tenant_id,admin_id,created_at,expires_at) VALUES(?,?,'password_reset',?,?,?,?)")
                ->execute([$current['email'], hash('sha256', $token), $tenant, $admin, date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + self::minutes()*60)]);
            $this->db->commit();
            return $token;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function find(?int $tenant, string $token, bool $lock = false): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
        $scope = $tenant === null ? 'tenant_id IS NULL AND admin_id IS NULL' : 'tenant_id=?';
        $args = [hash('sha256', $token), date('Y-m-d H:i:s', time()-self::minutes()*60), date('Y-m-d H:i:s')];
        if ($tenant !== null) $args[] = $tenant;
        $q = $this->db->prepare("SELECT * FROM password_resets WHERE token=? AND purpose='password_reset' AND created_at>? AND (expires_at IS NULL OR expires_at>?) AND $scope LIMIT 1".($lock ? ' FOR UPDATE' : ''));
        $q->execute($args);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Password, token consumption and revocation commit together; no email or token in errors. */
    public function consume(?int $tenant, string $token, string $password, ?string $email = null): array
    {
        $this->db->beginTransaction();
        try {
            $reset = $this->find($tenant, $token, true);
            if (!$reset || ($email !== null && $email !== $reset['email'])) throw new InvalidArgumentException('Invalid or expired recovery link');
            $type = $tenant === null ? 'super_admin' : ($reset['admin_id'] !== null ? 'admin' : 'user');
            $account = $this->account($tenant, $reset['email'], $type, $reset['admin_id'] !== null ? (int)$reset['admin_id'] : null);
            if (!$account) throw new InvalidArgumentException('Invalid or expired recovery link');
            $table = match ($type) { 'super_admin'=>'super_admins', 'admin'=>'admins', 'user'=>'users' };
            $this->db->prepare('UPDATE '.$table.' SET password=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $account['id']]);
            PanelAccountSecurity::revoke($this->db, $tenant, $account, $type);
            $this->db->prepare('DELETE FROM password_resets WHERE id=?')->execute([$reset['id']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        PanelAccountSecurity::emailChanged($tenant, $account['email'], true);
        return $account;
    }

    private function account(?int $tenant, string $email, string $type, ?int $id): ?array
    {
        $table = match ($type) { 'super_admin'=>'super_admins', 'admin'=>'admins', 'user'=>'users', default=>throw new InvalidArgumentException('Invalid recovery type') };
        if (($type === 'super_admin') !== ($tenant === null)) throw new InvalidArgumentException('Invalid recovery scope');
        $sql = 'SELECT * FROM '.$table.' WHERE email=?';
        $args = [$email];
        if ($tenant !== null) { $sql .= ' AND tenant_id=?'; $args[] = $tenant; }
        if ($id !== null) { $sql .= ' AND id=?'; $args[] = $id; }
        $q = $this->db->prepare($sql.' LIMIT 1 FOR UPDATE');$q->execute($args);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
