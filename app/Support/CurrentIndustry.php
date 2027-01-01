<?php

namespace App\Support;

use App\Models\CustomField;
use App\Models\IndustryTemplate;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * The industry that queries, labels and forms work with: always the one of the signed-in user.
 * Nothing in a request can change it.
 */
class CurrentIndustry
{
    private ?int $overriddenId = null;

    private ?int $defaultId = null;

    /** @var array<int, IndustryTemplate> */
    private array $templates = [];

    /**
     * 0, which matches no record, for a user without an industry.
     */
    public function id(): int
    {
        if ($this->overriddenId !== null) {
            return $this->overriddenId;
        }

        $user = auth()->user();

        return $user === null
            ? $this->defaultId ??= (int) IndustryTemplate::where('slug', IndustryTemplate::DEFAULT_SLUG)->valueOrFail('id')
            : (int) $user->industry_template_id;
    }

    public function template(): ?IndustryTemplate
    {
        $id = $this->id();

        return $id === 0 ? null : $this->templates[$id] ??= IndustryTemplate::with(['labels', 'customFields'])->findOrFail($id);
    }

    /**
     * Active custom fields of a module.
     *
     * @return Collection<int, CustomField>
     */
    public function customFields(string $module): Collection
    {
        return $this->template()?->customFields->where('module', $module)->where('is_active', true)->values() ?? new Collection;
    }

    /**
     * Work with the data of an industry without a user of it, for example to load its sample data.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(IndustryTemplate $industry, Closure $callback): mixed
    {
        $previousId = $this->overriddenId;
        $this->overriddenId = $industry->id;

        try {
            return $callback();
        } finally {
            $this->overriddenId = $previousId;
        }
    }

    /**
     * Read the templates again after a change.
     */
    public function forget(): void
    {
        $this->templates = [];
    }
}
