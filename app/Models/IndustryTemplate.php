<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An industry and its configuration. The application has no code for a single industry: labels,
 * units, custom fields and sample data all come from here.
 */
#[Fillable(['name', 'slug', 'description', 'is_active', 'is_demo_enabled', 'settings'])]
class IndustryTemplate extends Model
{
    /** Records without a signed-in user, such as those of the console, belong to this industry. */
    public const DEFAULT_SLUG = 'engineering';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_demo_enabled' => 'boolean',
            'settings' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return HasMany<TemplateLabel, $this>
     */
    public function labels(): HasMany
    {
        return $this->hasMany(TemplateLabel::class);
    }

    /**
     * @return HasMany<CustomField, $this>
     */
    public function customFields(): HasMany
    {
        return $this->hasMany(CustomField::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    /**
     * Whether every raw material must track its expiry date.
     */
    public function requiresExpiry(): bool
    {
        return (bool) $this->setting('requires_expiry', false);
    }
}
