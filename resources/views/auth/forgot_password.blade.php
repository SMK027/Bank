@extends('layouts.main')

@section('content')
<div class="auth-container">
    <div class="card">
        <div class="card-body">
            <h2>Mot de passe oublié</h2>
            <p class="text-muted text-small mb-3">
                Saisissez votre adresse email et nous vous enverrons un lien pour réinitialiser votre mot de passe.
            </p>
            <form method="POST" action="/forgot-password">
                @csrf
                <div class="form-group">
                    <label for="email" class="form-label">Adresse email</label>
                    <input type="email" id="email" name="email" class="form-control"
                           placeholder="votre@email.com" required autofocus>
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary btn-block">Envoyer le lien</button>
                </div>
            </form>
            <p class="text-center text-muted text-small mt-2">
                <a href="/login"><i class="bi bi-arrow-left"></i> Retour à la connexion</a>
            </p>
        </div>
    </div>
</div>
@endsection
