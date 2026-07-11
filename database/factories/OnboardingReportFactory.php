<?php

namespace Database\Factories;

use App\Models\AnalysisRun;
use App\Models\OnboardingReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OnboardingReport>
 */
class OnboardingReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'analysis_run_id' => AnalysisRun::factory(),
            'markdown' => "# Onboarding Report\n\n## Overview\n\nA briefing for new engineers.\n",
            'generated_at' => now(),
        ];
    }
}
