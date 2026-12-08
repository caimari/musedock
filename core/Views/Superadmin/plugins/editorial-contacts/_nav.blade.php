<style>
.ec-header{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;margin:0 0 1.25rem}
.ec-heading{display:flex;align-items:center;gap:.9rem}
.ec-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#7c3aed,#c084fc);color:#fff;font-size:1.35rem;flex:none}
.ec-heading h2{margin:0;font-size:1.35rem}
.ec-heading p{margin:0;font-size:.85rem;color:var(--bs-secondary-color,#6c757d)}
.ec-actions{display:flex;gap:.5rem;flex-wrap:wrap}
.ec-actions .btn.is-current{background:var(--bs-secondary-bg,#e9ecef)}
.ec-stat{display:inline-flex;align-items:center;gap:.35rem;padding:.3rem .65rem;border-radius:999px;font-size:.8rem;text-decoration:none;border:1px solid var(--bs-border-color,#dee2e6);color:inherit}
.ec-stat strong{font-size:.95rem}
.ec-stat.is-active{border-color:#7c3aed;box-shadow:0 0 0 1px #7c3aed inset}
.ec-table td,.ec-table th{vertical-align:middle}
/* Etiquetas suaves: fondo muy claro del color de la etiqueta y texto oscuro del mismo tono (siempre legible,
   también cuando el tema del admin pinta los enlaces de azul). El color llega en --tc desde Contacts::tagColor. */
.ec-tag,.ec-tag:visited{display:inline-block;padding:.08rem .5rem;border-radius:999px;font-size:.72rem;font-weight:500;text-decoration:none !important;margin:.1rem .15rem 0 0;line-height:1.5;
  background:color-mix(in srgb,var(--tc,#6c757d) 12%,#fff) !important;color:color-mix(in srgb,var(--tc,#6c757d) 78%,#000) !important;border:1px solid color-mix(in srgb,var(--tc,#6c757d) 30%,#fff)}
.ec-tag:hover,.ec-tag:focus{background:color-mix(in srgb,var(--tc,#6c757d) 22%,#fff) !important;color:color-mix(in srgb,var(--tc,#6c757d) 85%,#000) !important}
.ec-muted{color:var(--bs-secondary-color,#6c757d);font-size:.85rem}
</style>
<header class="ec-header">
    <div class="ec-heading">
        <span class="ec-icon" aria-hidden="true"><i class="bi bi-person-lines-fill"></i></span>
        <div>
            <h2>Contactos editoriales</h2>
            <p>Agenda de cada empresa editora: candidatos a entrevista o perfil, contactos y entidades. Sin los medios de clientes</p>
        </div>
    </div>
    <div class="ec-actions">
        <a class="btn btn-outline-secondary {{ ($activeTab ?? '') === 'people' ? 'is-current' : '' }}" href="/musedock/editorial-contacts"><i class="bi bi-people"></i> Personas</a>
        <a class="btn btn-outline-secondary {{ ($activeTab ?? '') === 'tags' ? 'is-current' : '' }}" href="/musedock/editorial-contacts/tags"><i class="bi bi-tags"></i> Etiquetas</a>
        <a class="btn btn-outline-secondary {{ ($activeTab ?? '') === 'entities' ? 'is-current' : '' }}" href="/musedock/editorial-contacts/entities"><i class="bi bi-building"></i> Entidades</a>
        <a class="btn btn-outline-secondary {{ ($activeTab ?? '') === 'guide' ? 'is-current' : '' }}" href="/musedock/editorial-contacts/guide"><i class="bi bi-book"></i> Guía</a>
        <a class="btn btn-outline-primary" href="/musedock/news-aggregator/pending"><i class="bi bi-newspaper"></i> Chivatos</a>
    </div>
</header>
