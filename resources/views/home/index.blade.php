@extends('layouts.main')

@section('content')
<div class="hero">
    <h1>🏦 Bienvenue sur BankApp</h1>
    <p>Gérez vos comptes bancaires, suivez vos dépenses et revenus, et partagez l'accès avec vos proches.</p>
    <div class="btn-group">
        <a href="/register" class="btn btn-primary btn-lg">Créer un compte</a>
        <a href="/login" class="btn btn-outline btn-lg">Se connecter</a>
    </div>
</div>

<div class="container">
    <div class="features-grid">
        <div class="feature-card">
            <div class="feature-icon">💳</div>
            <h3>Multi-comptes</h3>
            <p>Créez autant de comptes que nécessaire avec la devise de votre choix.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">📊</div>
            <h3>Suivi financier</h3>
            <p>Enregistrez vos dépenses et revenus avec catégories et commentaires.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">🤝</div>
            <h3>Partage d'accès</h3>
            <p>Donnez un accès permanent ou temporaire à d'autres utilisateurs.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">📱</div>
            <h3>Responsive</h3>
            <p>Utilisez l'application sur tous vos appareils : PC, tablette et mobile.</p>
        </div>
    </div>
</div>
@endsection
