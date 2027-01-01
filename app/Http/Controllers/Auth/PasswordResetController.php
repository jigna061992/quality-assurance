<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * The answer is the same whether the account exists or not.
     */
    public function email(Request $request): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'string', 'email']]);
        Password::sendResetLink(['email' => Str::lower($input['email'])]);

        return back()->with('success', 'If an account exists for this email address, a link to reset the password was sent to it.');
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->string('email')->toString()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'max:72', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);
        $status = Password::reset([...$input, 'email' => Str::lower($input['email'])], function (User $user, string $password): void {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This link is invalid or has expired. Request a new one.']);
        }

        return redirect()->route('login')->with('success', 'Your password was changed. Sign in with the new password.');
    }
}
