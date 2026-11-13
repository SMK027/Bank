@extends('layouts.main')

@section('content')
@php
/** @var array|null $supervisor */
/** @var array $assignableHabilitations */
/** @var array $currentHabilitations */
/** @var bool $isEditMode */

$isEdit = (bool) ($isEditMode ?? false);
$currentHabilitations = $currentHabilitations ?? [];
@endphp
<div class="page-header">
    <div>
        <h1>
            <i class="bi bi-person-badge"></i>
            {!! $isEdit ? 'Habilitations du superviseur' : 'Nouveau superviseur' !!}
        </h1>
    </div>
    <a href="/moderation/supervisors" class="btn btn-outline btn-sm">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

<div class="card" style="max-width:520px;">
    <div class="card-body">
        <form method="POST"
              action="{!! $isEdit ? '/moderation/supervisors/' . (int) $supervisor['id'] . '/habilitations' : '/moderation/supervisors' !!}"
              autocomplete="off">
            @csrf

            @if ($isEdit)
                <div style="margin-bottom:1rem;padding:0.85rem 1rem;border:1px solid var(--border-color);border-radius:12px;background:var(--surface-2);">
                    <strong>{{ $supervisor['first_name'] }} {{ $supervisor['last_name'] }}</strong><br>
                    <small class="text-muted"><code>{{ $supervisor['supervisor_id'] }}</code></small>
                </div>
            @endif

            @if (!$isEdit)
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.75rem;margin-bottom:0.75rem;">
                    <div>
                        <label class="form-label" for="first_name">Prénom <span class="text-danger">*</span></label>
                        <input type="text" id="first_name" name="first_name"
                               class="form-control" required maxlength="100"
                               value="{{ $supervisor['first_name'] ?? '' }}">
                    </div>
                    <div>
                        <label class="form-label" for="last_name">Nom <span class="text-danger">*</span></label>
                        <input type="text" id="last_name" name="last_name"
                               class="form-control" required maxlength="100"
                               value="{{ $supervisor['last_name'] ?? '' }}">
                    </div>
                </div>

                <div style="margin-bottom:0.75rem;">
                    <label class="form-label" for="supervisor_id">
                        Identifiant de supervision <span class="text-danger">*</span>
                    </label>
                    <input type="text" id="supervisor_id" name="supervisor_id"
                           class="form-control" required maxlength="64"
                           pattern="[a-zA-Z0-9_\-]{3,64}"
                           title="3–64 caractères : lettres, chiffres, tiret, underscore"
                           value="{{ $supervisor['supervisor_id'] ?? '' }}">
                    <small class="text-muted">
                        Lettres, chiffres, tiret, underscore (3–64 car.).
                    </small>
                </div>

                <div style="margin-bottom:1.25rem;">
                    <label class="form-label" for="pin">Code PIN</label>
                    <input type="password" id="pin" name="pin"
                           class="form-control"
                           autocomplete="new-password"
                           placeholder="Vide = généré automatiquement">
                    <small class="text-muted">Minimum 4 caractères. Si vide : un PIN est généré et affiché une seule fois.</small>
                </div>

            <div style="margin-bottom:1.25rem;">
                <label class="form-label">Habilitations initiales</label>
                <div style="display:grid;gap:0.5rem;">
                    @foreach ($assignableHabilitations as $featureKey => $label)
                        <label style="display:flex;align-items:flex-start;gap:0.65rem;padding:0.75rem 0.85rem;border:1px solid var(--border-color);border-radius:12px;background:var(--surface-2);">
                            <input type="checkbox" name="habilitations[]" value="{{ $featureKey }}" style="margin-top:0.2rem;">
                            <span>
                                <strong>{{ $label }}</strong><br>
                                <small class="text-muted">{{ $featureKey }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
                <small class="text-muted" style="display:block;margin-top:0.5rem;">Ces habilitations déterminent quelles fonctionnalités ce superviseur pourra débloquer via bypass.</small>
            </div>
            @else
            <div style="margin-bottom:1.25rem;">
                <label class="form-label">Habilitations actives</label>
                <div style="display:grid;gap:0.5rem;">
                    @foreach ($assignableHabilitations as $featureKey => $label)
                        <label style="display:flex;align-items:flex-start;gap:0.65rem;padding:0.75rem 0.85rem;border:1px solid var(--border-color);border-radius:12px;background:var(--surface-2);">
                            <input type="checkbox" name="habilitations[]" value="{{ $featureKey }}" style="margin-top:0.2rem;" {!! in_array($featureKey, $currentHabilitations, true) ? 'checked' : '' !!}>
                            <span>
                                <strong>{{ $label }}</strong><br>
                                <small class="text-muted">{{ $featureKey }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
                <small class="text-muted" style="display:block;margin-top:0.5rem;">Décoche une fonctionnalité pour révoquer son bypass, coche-la pour l'autoriser à nouveau.</small>
            </div>
            @endif

            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i>
                {!! $isEdit ? 'Enregistrer les habilitations' : 'Créer le superviseur' !!}
            </button>
        </form>
    </div>
</div>
@endsection
