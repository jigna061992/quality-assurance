<?php

namespace App\Http\Controllers;

use App\Models\IndustryTemplate;
use App\Services\IndustrySampleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The two demo buttons. Choosing an industry prepares its sample data and accounts, but never signs
 * anyone in: each user keeps to one industry.
 */
class DemoController extends Controller
{
    public function __construct(private IndustrySampleService $samples) {}

    /**
     * A visitor sees every industry, a signed-in user only their own.
     */
    public function index(Request $request): View
    {
        return view('demo.choose-industry', [
            'industries' => IndustryTemplate::where('is_active', true)
                ->when($request->user(), fn ($query, $user) => $query->whereKey($user->industry_template_id))
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function choose(Request $request, IndustryTemplate $industry): RedirectResponse
    {
        $user = $request->user();

        abort_unless($industry->is_active, 404);
        abort_if($user !== null && $user->industry_template_id !== $industry->id, 403, 'You can only use the industry of your account.');

        $isLoaded = $this->samples->load($industry);
        $message = match (true) {
            $isLoaded => "The {$industry->name} sample data and a complete sample order are ready.",
            $industry->is_demo_enabled => "The {$industry->name} sample data is already loaded.",
            default => "{$industry->name} holds real data, so no sample data was loaded.",
        };

        if ($user !== null) {
            return redirect()->route('dashboard')->with('success', $message);
        }

        $request->session()->put('demo_industry', $industry->slug);

        return redirect()->route('login')->with('success', $message);
    }

    /**
     * Always the industry of the user, never one from the request.
     */
    public function reset(Request $request): RedirectResponse
    {
        $industry = $request->user()->industryTemplate;

        if (! $industry->is_demo_enabled) {
            return back()->with('error', "{$industry->name} holds real data, so it cannot be reset.");
        }

        $this->samples->reset($industry);

        return redirect()->route('dashboard')->with('success', "The {$industry->name} demo is back in its original state. Users and roles were kept.");
    }
}
