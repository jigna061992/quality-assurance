<?php

namespace App\Exceptions;

use App\Models\Bom;
use App\Support\Terminology;
use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The requested action conflicts with the BOM's current status or usage.
 */
class BomStateException extends Exception implements ShouldntReport
{
    public function __construct(private Bom $bom, string $message)
    {
        parent::__construct(app(Terminology::class)->translate($message));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 409);
        }

        return redirect()->route('boms.show', $this->bom)->with('error', $this->getMessage());
    }
}
