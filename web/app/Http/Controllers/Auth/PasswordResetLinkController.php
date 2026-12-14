<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $request->validate([
            'email' => ['required', 'email'],
        ]);

        DB::transaction(function () use ($request): void {
            User::where('email_normalized', $request->input('email'))->lockForUpdate()->first();
            Password::sendResetLink($request->only('email'));
        });

        return back()->with(
            'status',
            'Si existe una cuenta con ese correo, recibirás un enlace para cambiar la contraseña.'
        )->with('status_persistent', true);
    }
}
