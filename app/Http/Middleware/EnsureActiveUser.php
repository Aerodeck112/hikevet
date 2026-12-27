<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un cont dezactivat iese imediat din orice sesiune (inclusiv „tine-ma minte”), nu doar la urmatoarea autentificare:
 * altfel un angajat plecat putea descarca in continuare contracte sau consimtaminte cu o sesiune veche.
 */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => __('Contul nu mai este activ.')], 401)
                : redirect()->away(site_url('/acces-cont/'));
        }

        return $next($request);
    }
}
