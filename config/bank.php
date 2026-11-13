<?php

return [
    /*
    | Secret HMAC-SHA256 des JWT (API mobile et API de paiement).
    | Distinct de APP_KEY : l'ancienne application signait les jetons avec
    | sa propre APP_KEY ; la reprendre ici conserve les jetons existants.
    */
    'jwt_secret' => env('JWT_SECRET'),

    /* Durée de validité par défaut des JWT, en secondes (30 jours). */
    'jwt_ttl' => (int) env('JWT_TTL', 2592000),
];
