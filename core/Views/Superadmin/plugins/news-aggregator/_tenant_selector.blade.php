{{-- News Aggregator - Tenant Selector --}}
@if(!empty($tenants))
<div class="card na-site-selector">
    <div class="card-body">
        <form method="GET" class="na-site-selector-form">
            <label for="na-tenant-select"><i class="bi bi-globe me-1"></i> {{ detectLanguage() === 'en' ? 'Publication' : 'Medio' }}</label>
            <select name="tenant" id="na-tenant-select" class="form-select" onchange="this.form.submit()">
                <option value="">{{ detectLanguage() === 'en' ? 'Select a publication' : 'Seleccionar un medio' }}</option>
                @foreach($tenants as $t)
                    <option value="{{ $t->id }}" {{ ($tenantId ?? 0) == $t->id ? 'selected' : '' }}>
                        {{ $t->domain }} {{ !empty($t->name) && $t->name !== $t->domain ? '(' . $t->name . ')' : '' }}
                    </option>
                @endforeach
            </select>
            @if(!empty($tenantId))
                @php
                    $currentTenantObj = null;
                    foreach($tenants as $t) {
                        if ($t->id == $tenantId) { $currentTenantObj = $t; break; }
                    }
                @endphp
                @if($currentTenantObj)
                    <span class="badge text-dark" style="background-color: #d0e8ff;">
                        <i class="bi bi-globe"></i> {{ $currentTenantObj->domain }}
                    </span>
                @endif
                <a href="/musedock/news-aggregator" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle"></i> {{ detectLanguage() === 'en' ? 'View all' : 'Ver todos' }}
                </a>
            @endif
        </form>
    </div>
</div>
@endif
