@extends('layouts.main')

@section('content')
@php
/** @var array $clients */
/** @var array|null $newCredentials */
@endphp
<div class="page-header">
    <h1><i class="bi bi-plug"></i> Clients API</h1>
    <p class="text-muted" style="margin:0;">
        Plateformes tierces autorisées à utiliser l'API de paiement par carte bancaire.
    </p>
</div>

@if ($newCredentials)
<div class="alert alert-warning" role="alert" style="margin-bottom:1.5rem;">
    <h4 style="margin-top:0;"><i class="bi bi-key"></i> Nouvelles informations d'authentification</h4>
    <p>
        Ces identifiants ne seront affichés qu'<strong>une seule fois</strong>. Conservez-les en lieu sûr.
        Le secret n'est <em>jamais</em> stocké en clair côté plateforme.
    </p>
    <table class="table" style="background:var(--surface);">
        <tr>
            <th style="width:160px;">Nom</th>
            <td>{{ $newCredentials['name'] }}</td>
        </tr>
        <tr>
            <th>API Key</th>
            <td><code>{{ $newCredentials['api_key'] }}</code></td>
        </tr>
        <tr>
            <th>API Secret</th>
            <td><code>{{ $newCredentials['api_secret'] }}</code></td>
        </tr>
    </table>
    <details>
        <summary style="cursor:pointer;"><strong>Exemple d'appel</strong> (HTTP Basic)</summary>
        <pre style="background:#1e1e1e;color:#dcdcdc;padding:0.75rem;border-radius:6px;overflow:auto;"><code>curl -X POST {{ ($_ENV['APP_URL'] ?? 'http://localhost:8080') }}/api/v1/payments/debit \
  -u "{{ $newCredentials['api_key'] }}:{{ $newCredentials['api_secret'] }}" \
  -H "Content-Type: application/json" \
  -d '{"card_number":"4242XXXXXXXXXXXX","amount":12.50,"currency":"EUR","comment":"Achat boutique"}'</code></pre>
    </details>
</div>
@endif

<div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header"><h3><i class="bi bi-plus-circle"></i> Nouveau client API</h3></div>
    <div class="card-body">
        <form method="POST" action="/moderation/api-clients" style="display:flex;gap:0.6rem;flex-wrap:wrap;">
            @csrf
            <input type="text" name="name" class="form-control" placeholder="Nom de la plateforme tierce"
                   maxlength="150" required style="flex:1;min-width:240px;">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-key"></i> Provisionner
            </button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        @if (empty($clients))
            <p class="text-muted text-center" style="padding:1.5rem 0;margin:0;">
                Aucun client API enregistré.
            </p>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Nom</th>
                            <th>API Key</th>
                            <th>Statut</th>
                            <th>Créé le</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($clients as $c)
                        <tr>
                            <td>{!! (int) $c['id'] !!}</td>
                            <td>{{ $c['name'] }}</td>
                            <td><code>{{ $c['api_key'] }}</code></td>
                            <td>
                                @if ($c['status'] === 'active')
                                    <span class="badge badge-success">Actif</span>
                                @else
                                    <span class="badge badge-secondary">Révoqué</span>
                                @endif
                            </td>
                            <td>{!! date('d/m/Y H:i', strtotime($c['created_at'])) !!}</td>
                            <td style="text-align:right;">
                                @if ($c['status'] === 'active')
                                <form method="POST" action="/moderation/api-clients/{!! (int) $c['id'] !!}/revoke"
                                      style="display:inline;"
                                      onsubmit="return confirm('Révoquer ce client API ? Toutes les requêtes seront refusées.');">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-danger">
                                        <i class="bi bi-x-circle"></i> Révoquer
                                    </button>
                                </form>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
