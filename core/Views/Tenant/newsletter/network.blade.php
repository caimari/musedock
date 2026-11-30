@extends('layouts.app')

@section('title', $title)

@section('content')
@php
    $totalSubs = 0;
    $warnings = 0;
    foreach ($members as $m) {
        if ($m['owner']) { $totalSubs = $m['subscribers']; }
        if (!$m['can_send'] || !$m['has_form']) { $warnings++; }
    }
@endphp
<div class="app-content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width:52px;height:52px;background:#e8f1ff;color:#2f6df6;font-size:1.5rem">
                    <i class="bi bi-diagram-3"></i>
                </div>
                <div>
                    <h2 class="mb-1">{{ $title }}</h2>
                    <p class="text-muted mb-0">Una sola lista de suscriptores para todos tus medios. Cada persona elige qué medios quiere recibir.</p>
                </div>
            </div>
            <div class="d-flex gap-2">
                <a href="/{{ admin_path() }}/newsletter" class="btn btn-outline-secondary"><i class="bi bi-people me-1"></i>Suscriptores</a>
                <a href="/{{ admin_path() }}/newsletter/campaigns" class="btn btn-primary"><i class="bi bi-megaphone me-1"></i>Campañas</a>
            </div>
        </div>

        @include('partials.alerts-sweetalert2')

        @if($memberOf !== '')
            <div class="alert alert-info d-flex gap-2">
                <i class="bi bi-info-circle fs-5"></i>
                <div>Este sitio comparte la newsletter de <strong>{{ $memberOf }}</strong>. Las altas de este sitio van a esa lista, y los suscriptores, las campañas y los medios de la red se gestionan desde allí.</div>
            </div>
        @else

        @if($isOwner)
            <div class="row g-3 mb-4">
                <div class="col-sm-4"><div class="card h-100"><div class="card-body"><div class="text-muted small">Sitios en la red</div><div class="h3 mb-0">{{ count($members) }}</div></div></div></div>
                <div class="col-sm-4"><div class="card h-100"><div class="card-body"><div class="text-muted small">Quieren «toda la red»</div><div class="h3 mb-0">{{ $totalSubs }}</div></div></div></div>
                <div class="col-sm-4"><div class="card h-100"><div class="card-body"><div class="text-muted small">Sitios con algo pendiente</div><div class="h3 mb-0 {{ $warnings ? 'text-warning' : 'text-success' }}">{{ $warnings }}</div></div></div></div>
            </div>
        @endif

        <div class="card mb-4">
            <div class="card-body">
                <h5 class="mb-3"><i class="bi bi-lightbulb me-1 text-warning"></i>Cómo funciona</h5>
                <div class="row g-3 small">
                    <div class="col-md-4"><strong>1. Se apuntan en cualquier medio.</strong><br>El email se guarda una sola vez, en esta lista, con el medio donde se apuntó.</div>
                    <div class="col-md-4"><strong>2. Eligen sus medios.</strong><br>Al confirmar el email marcan qué medios quieren (o «Marcar todos»). Lo pueden cambiar desde cualquier correo.</div>
                    <div class="col-md-4"><strong>3. Envías por medio.</strong><br>En Campañas eliges «¿A quién va?»: solo lo recibe quien eligió ese medio.</div>
                </div>
            </div>
        </div>

        @if($isOwner)
        <div class="card mb-4">
            <div class="card-header bg-transparent"><h5 class="mb-0">Sitios de la red</h5></div>
            <div class="card-body table-responsive p-0">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Sitio</th>
                            <th class="text-center">Suscriptores</th>
                            <th>Envía correos</th>
                            <th>Formulario</th>
                            <th class="text-end"></th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($members as $m)
                        <tr>
                            <td>
                                <strong>{{ $m['name'] }}</strong>
                                @if($m['owner'])<span class="badge bg-primary-subtle text-primary ms-1">Principal · toda la red</span>@endif
                                <br><a href="https://{{ $m['domain'] }}" target="_blank" rel="noopener" class="small text-muted">{{ $m['domain'] }} <i class="bi bi-box-arrow-up-right"></i></a>
                            </td>
                            <td class="text-center">{{ $m['subscribers'] }}</td>
                            <td>
                                @if($m['can_send'])
                                    <span class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Sí</span>
                                @else
                                    <span class="text-warning"><i class="bi bi-exclamation-triangle-fill me-1"></i>No</span>
                                    <div class="small text-muted">Sin permiso de envío no llega el correo de confirmación. Pide que le activen el SMTP general.</div>
                                @endif
                            </td>
                            <td>
                                @if($m['has_form'])
                                    <span class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Sí</span>
                                @else
                                    <span class="text-warning"><i class="bi bi-exclamation-triangle-fill me-1"></i>No</span>
                                    <div class="small text-muted">Nadie puede apuntarse aún: escribe <code>[newsletter]</code> al final de una página del sitio (por ejemplo, Contacto).</div>
                                @endif
                            </td>
                            <td class="text-end">
                                @if(!$m['owner'])
                                <form method="POST" action="/{{ admin_path() }}/newsletter/network" class="d-inline"
                                      onsubmit="return confirm('¿Quitar {{ addslashes($m['name']) }} de la red?\n\nNo se borra a nadie: sus suscriptores siguen en la lista con los demás medios que eligieron, pero dejará de aparecer para elegir y en «¿A quién va?».');">
                                    {!! csrf_field() !!}
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="site_id" value="{{ $m['id'] }}">
                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1"></i>Quitar</button>
                                </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        <div class="card mb-4">
            <div class="card-body">
                <h5 class="mb-1"><i class="bi bi-plus-circle me-1 text-success"></i>{{ $isOwner ? 'Añadir un sitio a la red' : 'Crear una red con otro sitio' }}</h5>
                <p class="text-muted small mb-3">
                    @if($isOwner)
                        Sus formularios de newsletter empezarán a guardar las altas en esta lista, aparecerá para elegir y en «¿A quién va?», y su política de privacidad explicará la lista compartida.
                    @else
                        {{ $siteName }} será el sitio principal: aquí se guardará la lista única y desde aquí se enviarán las campañas.
                    @endif
                </p>
                @if(count($candidates))
                    <form method="POST" action="/{{ admin_path() }}/newsletter/network" class="row g-2 align-items-center">
                        {!! csrf_field() !!}
                        <input type="hidden" name="action" value="add">
                        <div class="col-md-6">
                            <select name="site_id" class="form-select" required>
                                <option value="">Elige un sitio…</option>
                                @foreach($candidates as $c)
                                    <option value="{{ $c['id'] }}">{{ $c['name'] }} — {{ $c['domain'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-auto">
                            <button class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Añadir a la red</button>
                        </div>
                    </form>
                @else
                    <div class="alert alert-light border mb-0 small">No hay más sitios para añadir.</div>
                @endif
                <p class="small text-muted mt-3 mb-0">
                    <i class="bi bi-shield-check me-1"></i>Solo aparecen los sitios de la misma empresa{{ $legalName !== '' ? ' (' . $legalName . ')' : '' }}, es decir, con el mismo NIF en sus datos legales, y que no están ya en otra red.
                    Es lo que permite compartir una lista según el RGPD. ¿Falta alguno? Revisa que tenga el NIF puesto en sus datos legales.
                </p>
            </div>
        </div>

        @endif
    </div>
</div>
@endsection
