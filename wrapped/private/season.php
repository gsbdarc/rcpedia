<?php
declare(strict_types=1);
// This round of Yen Wrapped, as the landing and no-report pages describe it.
// Update every year to match yen-wrapped's [eligibility] and period
// (gsbdarc/yen-wrapped, docs/runbook.md). Cluster totals are public: they
// sum everyone, so keep them to counts that identify no one.
return [
    'period_short' => 'Dec 2025 – Nov 2026',
    'period_long' => 'December 1, 2025 and November 30, 2026',
    'available_until' => 'January 15, 2027',
    'min_active_days' => 15,
    'min_core_hours' => 50,
    // yen-wrapped's [portal] faculty_pages: every faculty member with a Yen
    // account has a report here, whether or not they got the email.
    'faculty_pages' => true,
    // This year's cluster totals for the landing page, from yen-wrapped's
    // scripts/cluster_years.py. Researchers: anyone with a Slurm job or a
    // login day in the period (the reports' "one of N researchers").
    'this_year' => [
        'researchers' => 337,
        'jobs' => 1230570,
        'core_hours' => 10303624,
        'gpu_hours' => 38339,
    ],
];
