<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The only page of a signed-in user whose account is not approved.
 */
class AccountStatusController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // The dashboard also signs a deactivated user out.
        return $user->isActive() || $user->isDeactivated()
            ? redirect()->route('dashboard')
            : view('auth.account-status', ['user' => $user]);
    }
}
