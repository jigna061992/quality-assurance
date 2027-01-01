<?php

namespace Database\Seeders;

use App\Models\IndustryTemplate;
use App\Services\IndustrySampleService;
use Illuminate\Database\Seeder;

/**
 * Sample data and demo accounts of the industries besides Engineering, which has seeders of its own.
 * Run it on request: php artisan db:seed --class=IndustrySampleSeeder.
 * Does nothing outside local and testing.
 */
class IndustrySampleSeeder extends Seeder
{
    public function run(IndustrySampleService $samples): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        foreach (IndustryTemplate::where('slug', '!=', IndustryTemplate::DEFAULT_SLUG)->orderBy('id')->get() as $industry) {
            $samples->load($industry);
        }
    }
}
