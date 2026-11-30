@extends('layouts.app')
@section('title', 'Invitar al panel de un sitio')
@section('content')
<div class="container-fluid">
    <div class="d-flex align-items-center gap-3 mb-4">
        <div class="rounded-3 d-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary" style="width:48px;height:48px;">
            <i class="bi bi-envelope-plus fs-4"></i>
        </div>
        <div>
            <h2 class="mb-0">Invitar al panel de un sitio</h2>
            <div class="text-muted small">Crea una cuenta en el panel de cualquier sitio con sus roles, sin entrar en él</div>
        </div>
        <a href="/musedock/users" class="btn btn-outline-secondary ms-auto"><i class="bi bi-arrow-left me-1"></i> Usuarios</a>
    </div>
    @include('partials.alerts-sweetalert2')

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <form method="POST" action="/musedock/users/invite" id="invite-form">
                        {!! csrf_field() !!}
                        <div class="mb-3">
                            <label for="tenant_id" class="form-label">Sitio</label>
                            <select name="tenant_id" id="tenant_id" class="form-select" required>
                                <option value="">— Elige el sitio —</option>
                                @foreach ($tenants as $t)
                                    <option value="{{ $t['id'] }}" @if((int)$selectedTenant === (int)$t['id']) selected @endif>{{ $t['name'] }} — {{ $t['domain'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="name" class="form-label">Nombre completo</label>
                            <input type="text" name="name" id="name" class="form-control" maxlength="255" required autocomplete="off">
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Correo electrónico</label>
                            <input type="email" name="email" id="email" class="form-control" maxlength="254" required autocomplete="off">
                            <div class="form-text">Debe ser único en toda la plataforma (no puede tener ya cuenta en otro sitio). Con Gmail puedes usar <code>nombre+sitio@gmail.com</code>.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Rol en ese sitio</label>
                            <div id="roles-box" class="border rounded p-3 text-muted small">Elige primero el sitio.</div>
                        </div>
                        <button type="submit" class="btn btn-primary" id="invite-submit" disabled>
                            <i class="bi bi-send me-1"></i> Enviar invitación
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-body small">
                    <h6 class="mb-3"><i class="bi bi-info-circle me-1"></i> Cómo funciona</h6>
                    <ul class="mb-3 ps-3">
                        <li>La cuenta se crea en el panel de ese sitio con una contraseña aleatoria que <strong>nadie conoce</strong>.</li>
                        <li>La persona recibe un correo con un enlace de <strong>un solo uso que caduca en 72 h</strong> y elige allí su contraseña (mínimo 12 caracteres).</li>
                        <li>Entra en <code>https://&lt;dominio del sitio&gt;/admin</code>. Solo existe en ese sitio.</li>
                        <li>Si no le llega, en la lista de usuarios aparece <em>Invitación pendiente</em> con un botón para reenviarla.</li>
                    </ul>
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Rol</th><th>Qué puede hacer</th></tr></thead>
                        <tbody>
                            <tr><td>Colaborador</td><td>Escribe artículos y los manda a revisión; no publica.</td></tr>
                            <tr><td>Redactor</td><td>Escribe y publica sus propios artículos.</td></tr>
                            <tr><td>Editor</td><td>Edita, publica y borra los artículos de todos.</td></tr>
                            <tr><td>Administrador</td><td>Todo el panel del sitio, incluidos usuarios y ajustes.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const sel = document.getElementById('tenant_id');
    const box = document.getElementById('roles-box');
    const btn = document.getElementById('invite-submit');
    const help = {
        colaborador: 'escribe y manda a revisión',
        redactor: 'escribe y publica lo suyo',
        editor: 'edita y publica todo',
        admin: 'todo el panel del sitio',
        viewer: 'solo consulta'
    };
    function esc(s) { const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML; }
    function refreshButton() { btn.disabled = !sel.value || !box.querySelector('input[name="role_ids[]"]:checked'); }
    function load() {
        btn.disabled = true;
        if (!sel.value) { box.textContent = 'Elige primero el sitio.'; return; }
        box.textContent = 'Cargando roles…';
        fetch('/musedock/users/tenant-roles/' + encodeURIComponent(sel.value), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                if (!data.ok || !data.roles.length) { box.textContent = data.error || 'Este sitio no tiene roles.'; return; }
                box.innerHTML = data.roles.map(r => {
                    const hint = help[r.slug] ? ' <span class="text-muted">— ' + esc(help[r.slug]) + '</span>' : '';
                    const checked = r.slug === 'redactor' ? ' checked' : '';
                    return '<div class="form-check"><input class="form-check-input" type="radio" name="role_ids[]" id="role-' + r.id + '" value="' + r.id + '"' + checked + '>'
                        + '<label class="form-check-label" for="role-' + r.id + '">' + esc(r.name) + hint + '</label></div>';
                }).join('');
                box.querySelectorAll('input').forEach(i => i.addEventListener('change', refreshButton));
                refreshButton();
            })
            .catch(() => { box.textContent = 'No se pudieron cargar los roles.'; });
    }
    sel.addEventListener('change', load);
    if (sel.value) load();
})();
</script>
@endsection
