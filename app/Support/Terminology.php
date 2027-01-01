<?php

namespace App\Support;

use App\Models\IndustryTemplate;
use App\Models\TemplateLabel;
use Illuminate\Support\Str;
use WeakMap;

/**
 * Puts the words of the current industry into a text of the application. "No work orders found."
 * becomes "No work orders (batch orders) found." when the template says so.
 */
class Terminology
{
    /** @var WeakMap<IndustryTemplate, array{labels: array<string, string>, pattern: string}> */
    private WeakMap $vocabularies;

    public function __construct(private CurrentIndustry $industry)
    {
        $this->vocabularies = new WeakMap;
    }

    public function translate(string $text): string
    {
        $vocabulary = $this->vocabulary();

        return $vocabulary === null || $vocabulary['labels'] === [] ? $text : preg_replace_callback(
            $vocabulary['pattern'],
            fn (array $match): string => $this->inTheCaseOf($match[0], $vocabulary['labels'][mb_strtolower($match[0])] ?? $match[0]),
            $text,
        );
    }

    /**
     * @return array{labels: array<string, string>, pattern: string}|null
     */
    private function vocabulary(): ?array
    {
        $template = $this->industry->template();

        if ($template === null) {
            return null;
        }

        return $this->vocabularies[$template] ??= $this->build($template->labels->filter(fn (TemplateLabel $label): bool => $label->field_key !== $label->display_label)->pluck('display_label', 'field_key')->all());
    }

    /**
     * Longer terms first. Numbers such as BOM-SB-10-V1 are names and stay as they are, and so does a
     * label: "BOM (Recipe / Formula)" contains its own term and must not be extended twice.
     *
     * @param  array<string, string>  $labels
     * @return array{labels: array<string, string>, pattern: string}
     */
    private function build(array $labels): array
    {
        $terms = [...array_keys($labels), ...array_values($labels)];
        usort($terms, fn (string $first, string $second): int => strlen($second) <=> strlen($first));

        return [
            'labels' => array_change_key_case($labels),
            'pattern' => '/(?<![\w-])(?:'.implode('|', array_map(fn (string $term): string => preg_quote($term, '/'), $terms)).')(?![\w-])/iu',
        ];
    }

    /**
     * "work order", "Work order" and "Work Order" keep their capitals. Abbreviations have none to keep.
     */
    private function inTheCaseOf(string $term, string $label): string
    {
        if ($term === mb_strtoupper($term)) {
            return $label;
        }

        return match (true) {
            $term === mb_strtolower($term) => $this->lower($label),
            preg_match('/\s\p{Ll}/u', $term) === 1 => Str::ucfirst($this->lower($label)),
            default => $label,
        };
    }

    /**
     * Abbreviations such as BOM stay in capitals.
     */
    private function lower(string $label): string
    {
        return preg_replace_callback('/\b\p{Lu}\p{Ll}+/u', fn (array $word): string => mb_strtolower($word[0]), $label);
    }
}
