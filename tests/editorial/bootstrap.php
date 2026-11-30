<?php
require_once dirname(__DIR__).'/mcp/bootstrap.php';
define('EDITORIAL_TESTING',true);
require_once APP_ROOT.'/database/migrations/2026_11_09_210000_create_editorial_collections.php';
function editorialFixture(): PDO
{
    $db=fixture();if($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite')$db->exec('PRAGMA foreign_keys=ON');
    $schema="CREATE TABLE pages (id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,user_id INTEGER,user_type TEXT,title TEXT,slug TEXT,content TEXT,status TEXT DEFAULT 'draft',visibility TEXT DEFAULT 'public',published_at TEXT,base_locale TEXT DEFAULT 'es',is_homepage INTEGER DEFAULT 0,show_slider INTEGER DEFAULT 0,slider_image TEXT,slider_title TEXT,slider_content TEXT,hide_title INTEGER DEFAULT 0,seo_title TEXT,seo_description TEXT,seo_keywords TEXT,seo_image TEXT,canonical_url TEXT,robots_directive TEXT,twitter_title TEXT,twitter_description TEXT,twitter_image TEXT,revision_count INTEGER DEFAULT 0,created_at TEXT,updated_at TEXT);
CREATE TABLE page_revisions(id INTEGER PRIMARY KEY AUTOINCREMENT,page_id INTEGER,tenant_id INTEGER,user_id INTEGER,user_name TEXT,user_type TEXT,revision_type TEXT,title TEXT,slug TEXT,content TEXT,slider_image TEXT,status TEXT,meta_data TEXT,created_at TEXT,changes_summary TEXT);
INSERT INTO tenant_settings VALUES(1,'blog_url_prefix',''),(1,'page_url_prefix',''),(1,'site_url','https://a.example'),(3,'site_url','https://client.example');
INSERT INTO settings VALUES('site_url','https://cms.example');
UPDATE blog_posts SET visibility='public',published_at='2026-01-01';";
    if($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql')$schema=str_replace('INTEGER PRIMARY KEY AUTOINCREMENT','SERIAL PRIMARY KEY',$schema);
    if($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql')$schema=str_replace('INTEGER PRIMARY KEY AUTOINCREMENT','INT PRIMARY KEY AUTO_INCREMENT',$schema);
    $db->exec($schema);
    CreateEditorialCollections_2026_11_09_210000::install($db);CreateEditorialCollections_2026_11_09_210000::install($db);
    return $db;
}
