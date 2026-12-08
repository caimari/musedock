<?php
use Screenart\Musedock\Database;

/**
 * Lista única de newsletter para una red de sitios del mismo responsable (p. ej. Screen Editorial,
 * de Screen Art S.L.). El sitio dueño de la lista guarda en su ajuste newsletter_network_sites los
 * ids de los sitios que escriben en ella; los suscriptores se guardan con el tenant del dueño y
 * esta tabla dice qué medios ha elegido cada uno (consentimiento por medio, con su fecha).
 *
 * newsletter_subscribers.wants_more: marcó «quiero conocer también los otros medios» al apuntarse;
 * tras confirmar se le ofrece la página de preferencias (nunca se le apunta a otros medios sin elegirlos).
 */
class NewsletterNetworkLists_2026_11_29_220000
{
    public function up(): void
    {
        $db = Database::connect();
        $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';

        if ($mysql) {
            // La clave foránea exige el mismo tipo exacto que newsletter_subscribers.id (en algunas
            // instalaciones es INT UNSIGNED: con INT fallaba «Foreign key constraint is incorrectly formed»)
            $subType = $db->query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='newsletter_subscribers' AND column_name='id'")->fetchColumn() ?: 'INT';
            if (!preg_match('/^(?:tiny|small|medium|big)?int(?:\(\d+\))?(?: unsigned)?$/i', (string) $subType)) {
                $subType = 'INT';
            }
            $db->exec("CREATE TABLE IF NOT EXISTS newsletter_subscriber_sites (
                id INT AUTO_INCREMENT PRIMARY KEY,
                subscriber_id {$subType} NOT NULL,
                tenant_id INT NOT NULL,
                source_url VARCHAR(500) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY newsletter_subscriber_sites_uniq (subscriber_id, tenant_id),
                KEY newsletter_subscriber_sites_tenant (tenant_id),
                CONSTRAINT newsletter_subscriber_sites_sub_fk FOREIGN KEY (subscriber_id) REFERENCES newsletter_subscribers(id) ON DELETE CASCADE
            )");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS newsletter_subscriber_sites (
                id SERIAL PRIMARY KEY,
                subscriber_id INTEGER NOT NULL REFERENCES newsletter_subscribers(id) ON DELETE CASCADE,
                tenant_id INTEGER NOT NULL,
                source_url VARCHAR(500) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (subscriber_id, tenant_id)
            )");
            $db->exec("CREATE INDEX IF NOT EXISTS newsletter_subscriber_sites_tenant ON newsletter_subscriber_sites (tenant_id)");
        }

        $st = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=' . ($mysql ? 'DATABASE()' : 'current_schema()') . ' AND table_name=? AND column_name=?');
        $st->execute(['newsletter_subscribers', 'wants_more']);
        if (!$st->fetchColumn()) {
            $db->exec('ALTER TABLE newsletter_subscribers ADD COLUMN wants_more SMALLINT NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        $db = Database::connect();
        $db->exec('DROP TABLE IF EXISTS newsletter_subscriber_sites');
    }
}
