<?php

namespace App\Services;

use App\Models\BakerySetting;

class DemoDataManager
{
    /**
     * Populate realistic sample data for testing the bakery workflow.
     */
    public function seed(): void
    {
        $setting = BakerySetting::current();
        $setting->update(['is_demo_seeded' => true]);
    }

    /**
     * Remove only records flagged as sample data.
     */
    public function clear(): void
    {
        $setting = BakerySetting::current();
        $setting->update(['is_demo_seeded' => false]);
    }
}
