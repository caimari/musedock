<?php
use Screenart\Musedock\Database;
use Screenart\Musedock\Services\Panel\EditorialRoles;

/** Schema first; deploy compatible core/plugins before running the 100100 role backfill. */
class PanelAccountsEditorialWorkflow_2026_11_12_100000
{
    public function up(): void
    {
        $db=Database::connect();$pg=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql';
        if($pg)$db->exec("SET lock_timeout = '5s'");
        foreach([
            'super_admins'=>['auth_version'=>'INTEGER NOT NULL DEFAULT 0'],
            'admins'=>['auth_version'=>'INTEGER NOT NULL DEFAULT 0','panel_status'=>"VARCHAR(16) NOT NULL DEFAULT 'active'"],
            'password_resets'=>['purpose'=>"VARCHAR(24) NOT NULL DEFAULT 'password_reset'",'tenant_id'=>'INTEGER NULL','admin_id'=>'INTEGER NULL','expires_at'=>'TIMESTAMP NULL'],
            'blog_posts'=>['review_note'=>'TEXT NULL'],
        ] as $table=>$columns) foreach($columns as $column=>$type) {
            $q=$db->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema='.($pg?'current_schema()':'DATABASE()').' AND table_name=? AND column_name=?');$q->execute([$table,$column]);
            if(!$q->fetchColumn()) {
                if($table==='super_admins') { $exists=$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=".($pg?'current_schema()':'DATABASE()')." AND table_name='super_admins'");if(!$exists->fetchColumn())continue; }
                $db->exec("ALTER TABLE $table ADD COLUMN $column $type");
            }
        }
        foreach(['blog_posts','blog_post_revisions'] as $table) {
            $q=$db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema='.($pg?'current_schema()':'DATABASE()').' AND table_name=?');$q->execute([$table]);
            if(!$q->fetchColumn()) continue;
            if($pg) {
                $q=$db->prepare("SELECT conname,pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid=CAST(? AS regclass) AND contype='c'");$q->execute([$table]);
                foreach($q->fetchAll(PDO::FETCH_ASSOC) as $constraint) {
                    $definition=$constraint['definition'];
                    if(!preg_match('/\bstatus\b/',$definition)||str_contains($definition,"'pending'")) continue;
                    if(str_contains($definition,'ARRAY[')) $new=str_replace('ARRAY[',"ARRAY['pending'::character varying, ",$definition);
                    elseif(str_contains($definition,' IN (')) $new=str_replace(' IN ('," IN ('pending', ",$definition);
                    else throw new RuntimeException('Review the custom status constraint before extending it: '.$table);
                    $name='"'.str_replace('"','""',$constraint['conname']).'"';
                    $db->exec('ALTER TABLE '.$table.' DROP CONSTRAINT '.$name.', ADD CONSTRAINT '.$name.' '.$new);
                }
            } else {
                $q=$db->query("SHOW COLUMNS FROM $table LIKE 'status'");$column=$q->fetch(PDO::FETCH_ASSOC);
                if(str_starts_with(strtolower($column['Type']??''),'enum(')&&!str_contains($column['Type'],"'pending'")) {
                    $type=substr($column['Type'],0,-1).",'pending')";
                    $default=$column['Default']===null?'NULL':$db->quote($column['Default']);
                    $db->exec("ALTER TABLE $table MODIFY status $type ".($column['Null']==='YES'?'NULL':'NOT NULL')." DEFAULT $default");
                }
            }
        }
    }
    public function down(): void
    {
        // Additive schema is intentionally retained: dropping it loses invitations and review notes.
        // Restore the previous code after disabling new invitations; no existing grants are removed.
    }
}
