<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken as Middleware;
use Illuminate\Http\Request;

/**
 * Vérification CSRF de Laravel, acceptant aussi le champ historique
 * « csrf_token » (formulaires construits en JavaScript notamment).
 */
class ValidateCsrfToken extends Middleware
{
    protected function getTokenFromRequest($request): ?string
    {
        /** @var Request $request */
        return parent::getTokenFromRequest($request) ?: $request->input('csrf_token');
    }
}
