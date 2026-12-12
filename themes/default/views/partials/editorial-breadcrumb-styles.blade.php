<style>
.md-breadcrumb-bottom {margin-top:28px;padding-top:18px;border-top:1px solid #e5e7eb;text-align:left;}
.md-breadcrumb-bottom nav.md-collection-breadcrumb {justify-content:flex-start;margin-bottom:0;}
.md-editorial-section {padding-top:48px!important;}
@media(max-width:575px){.md-editorial-section{padding-top:32px!important;}}
nav.md-collection-breadcrumb {display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;margin:0 0 20px;padding:0;font-size:.8rem;line-height:1.5;color:#111!important;}
nav.md-collection-breadcrumb a,nav.md-collection-breadcrumb a:visited {display:inline-flex;align-items:center;gap:6px;color:#111!important;font-weight:400;text-decoration:none!important;padding:4px 0;}
nav.md-collection-breadcrumb a:hover {text-decoration:underline!important;text-underline-offset:3px;}
nav.md-collection-breadcrumb a:focus-visible {outline:2px solid #64748b;outline-offset:4px;border-radius:3px;}
nav.md-collection-breadcrumb [aria-current="page"] {color:#111!important;background:#f1f3f5;border-radius:6px;padding:4px 9px;font-weight:500;min-width:0;max-width:100%;overflow-wrap:anywhere;}
nav.md-collection-breadcrumb .md-crumb-separator {color:#94a3b8;flex:0 0 12px;}
nav.md-collection-breadcrumb .md-crumb-home svg {flex:0 0 15px;}
@media(max-width:575px){nav.md-collection-breadcrumb{gap:5px 7px;font-size:.75rem;}}
.md-editorial-section.md-category-section,.md-editorial-section.md-taxonomy-section {padding-top:24px!important;}
.md-category-section .category-header,.md-taxonomy-section .tag-header {padding-bottom:24px!important;}
@media(max-width:575px){.md-editorial-section.md-category-section,.md-editorial-section.md-taxonomy-section{padding-top:20px!important;}.md-category-section .category-header,.md-taxonomy-section .tag-header{padding-bottom:20px!important;}}
.md-breadcrumb-top {margin-bottom:20px;text-align:left;}
.md-breadcrumb-top nav.md-collection-breadcrumb {margin-bottom:0;justify-content:flex-start;}
/* Cabecera sin descripción: solo la línea, pegada a la miga de pan */
.md-category-section .category-header.md-header-empty,.md-taxonomy-section .tag-header.md-header-empty {padding-bottom:0!important;}
.md-breadcrumb-top:has(+ .md-header-empty) {margin-bottom:14px;}
@if(in_array(themeOption('blog.blog_layout', 'grid'), ['atelier','journal'], true))
/* Atelier y journal: la miga de pan arriba va siempre entre dos líneas */
.md-breadcrumb-top {border-top:1px solid #e5e7eb;border-bottom:1px solid #e5e7eb;padding:14px 0 14px;margin-bottom:28px;}
.md-breadcrumb-top:has(+ .md-header-empty) {margin-bottom:0;}
.md-breadcrumb-top + .md-header-empty {display:none!important;}
.md-breadcrumb-top ~ .atelier-magazine > .atelier-section-head:first-child,.md-breadcrumb-top ~ .journal-magazine > .journal-section-head:first-child {border-top:0;padding-top:24px;}
@endif
</style>
