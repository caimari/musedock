<?php
use Screenart\Musedock\Database;
use Screenart\Musedock\Services\Panel\EditorialRoles;

class EditorialDefaultRoles_2026_11_12_100100
{
    public function up(): void
    {
        $db=Database::connect();$service=new EditorialRoles($db);
        foreach($db->query('SELECT id FROM tenants ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $own=!$db->inTransaction();if($own)$db->beginTransaction();
            try {
                $result=$service->seed((int)$id);
                if($own)$db->commit();
                foreach($result as $slug=>$value) if(is_string($value)) echo 'tenant='.(int)$id.' role='.$slug.' '.$value.PHP_EOL;
            } catch(\Throwable $e) { if($own&&$db->inTransaction())$db->rollBack();throw $e; }
        }
    }
    public function down(): void { /* Preserve assigned roles and all existing rights. */ }
}
