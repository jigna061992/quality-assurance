<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\IndustryTemplate;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register', ['industries' => IndustryTemplate::where('is_active', true)->orderBy('id')->get()]);
    }

    /**
     * The database defaults make the account wait for approval. It gets no role.
     */
    public function store(RegisterRequest $request): RedirectResponse
    {
        (new User($request->validated()))->forceFill(['industry_template_id' => $request->validated('industry_template_id')])->save();

        return redirect()->route('login')->with('success', 'Registration successful! Your account is awaiting administrator approval.');
    }
}
