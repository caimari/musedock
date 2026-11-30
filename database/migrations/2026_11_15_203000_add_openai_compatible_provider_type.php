<?php
use Screenart\Musedock\Database;

/** Allow the text provider without changing existing providers or image providers. */
class AddOpenaiCompatibleProviderType_2026_11_15_203000
{
    public function up(): void
    {
        $db = Database::connect();
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') return;
        $q = $db->query("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conrelid='ai_providers'::regclass AND conname='ai_providers_provider_type_check'");
        $definition = $q->fetchColumn();
        if ($definition && str_contains($definition, "'openai_compatible'")) return;
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) $db->beginTransaction();
        try {
            $db->exec("SET LOCAL lock_timeout='5s'");
            $db->exec("ALTER TABLE ai_providers DROP CONSTRAINT IF EXISTS ai_providers_provider_type_check,
                ADD CONSTRAINT ai_providers_provider_type_check CHECK (provider_type IN ('openai','claude','gemini','ollama','minimax','other','openai_compatible'))");
            if ($ownTransaction) $db->commit();
        } catch (Throwable $e) {
            if ($ownTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function down(): void { /* Keep compatibility with already configured providers. */ }
}
