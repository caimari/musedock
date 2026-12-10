<?php
// Enlaces de vista previa por MCP y aprobación automática de subidas: casillas opt-in e independientes.
// Prueba pura: no abre la base de datos ni usa el .env de producción (ver bootstrap.php).
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Mcp\Direct\Policy;
use Screenart\Musedock\Services\Mcp\Direct\ReviewLinks;
use Screenart\Musedock\Services\Mcp\Direct\Tools;

$fail=static function(string $m){ throw new RuntimeException($m); };

// Nada se aprueba solo por defecto.
foreach (['create_review_link','revoke_review_link','upload_image'] as $tool) {
    if (Tools::autoApprove($tool, [])) $fail("$tool no debe aprobarse solo por defecto.");
}
// Cada casilla abre solo lo suyo.
foreach (['create_review_link','revoke_review_link'] as $tool) {
    if (!Tools::autoApprove($tool, ['auto_approve_review'=>true])) $fail("auto_approve_review debe cubrir $tool.");
    foreach (['auto_approve_posts','auto_approve_images','auto_approve_uploads','auto_approve_editorial','auto_approve_taxonomy','auto_approve_translations'] as $other) {
        if (Tools::autoApprove($tool, [$other=>true])) $fail("$other no debe aprobar $tool.");
    }
}
if (!Tools::autoApprove('upload_image', ['auto_approve_uploads'=>true])) $fail('auto_approve_uploads debe cubrir upload_image.');
foreach (['auto_approve_posts','auto_approve_images','auto_approve_review'] as $other) {
    if (Tools::autoApprove('upload_image', [$other=>true])) $fail("$other no debe aprobar upload_image.");
}
// Las casillas nuevas no aprueban publicar ni otras operaciones.
foreach (['publish_post','schedule_post','create_post','update_post','set_featured_image','generate_image','approve_request','invite_panel_user'] as $tool) {
    if (Tools::autoApprove($tool, ['auto_approve_review'=>true,'auto_approve_uploads'=>true])) $fail("Las casillas de vista previa y subidas no deben aprobar $tool.");
}
// Lectura frente a escritura y permiso propio.
if (!Tools::readOnly('get_review_link')) $fail('get_review_link es de solo lectura.');
foreach (['create_review_link','revoke_review_link'] as $tool) if (Tools::readOnly($tool)) $fail("$tool modifica y necesita solicitud.");
foreach (ReviewLinks::MAP as $tool=>$scope) if ($scope!==Policy::REVIEW) $fail("$tool debe usar el permiso propio.");
if (Policy::REVIEW===Policy::EDITOR || Policy::REVIEW===Policy::POSTS) $fail('El permiso de vista previa no puede ser el de editar o publicar.');
// Esquemas.
if (ReviewLinks::required('create_review_link')!==['post_id']) $fail('post_id es obligatorio.');
$schema=ReviewLinks::schema('create_review_link');
if (($schema['days']['enum']??null)!==[7,15,30]) $fail('Los días deben ser 7, 15 o 30.');
if (isset(ReviewLinks::schema('get_review_link')['days']) || isset(ReviewLinks::schema('revoke_review_link')['days'])) $fail('Solo crear lleva días.');
// La descripción de crear advierte que no publica y de dónde sale la URL.
$d=ReviewLinks::description('create_review_link');
if (!str_contains($d,'NO se publica') || !str_contains($d,'get_review_link')) $fail('La descripción debe aclarar que no publica y dónde leer la URL.');
echo "PASS: vista previa y subidas: opt-in, independientes, sin publicar, permiso propio y esquemas.\n";
