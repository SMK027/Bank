@extends('layouts.main')

@section('content')
<div class="error-page">
    <h1>{{ $code }}</h1>
    <p>{{ $message }}</p>
    <a href="/" class="btn btn-primary">Retour à l'accueil</a>
</div>
@endsection
