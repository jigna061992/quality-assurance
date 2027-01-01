<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);
        // The field takes an email address or an employee ID.
        $field = str_contains($credentials['email'], '@') ? 'email' : 'employee_id';
        $login = RegisterRequest::normalize([$field => $credentials['email']]);

        if (! Auth::attemptWhen([...$login, 'password' => $credentials['password']], $this->ensureNotDeactivated(...), $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Runs after the password was checked, so the message tells nothing to a stranger.
     */
    private function ensureNotDeactivated(User $user): bool
    {
        if ($user->isDeactivated()) {
            throw ValidationException::withMessages(['email' => EnsureAccountIsActive::DEACTIVATED]);
        }

        return true;
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
