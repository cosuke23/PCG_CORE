<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/** HRMIS user training program and attendance records (TOR deliverable, docs/SUPPORT_AND_TRAINING.md). */
class SystemTraining
{
    public const AUDIENCES = [
        'member' => 'Members (officers and non-officers)',
        'unit_checker' => 'Unit and M1 checkers',
        'hr_admin' => 'HR administrators and records officers',
        'adjutant' => 'Adjutants',
        'functional_units' => 'Functional unit staff (HRPC, CMC, PMC, GAD, RBAS)',
        'super_admin' => 'Super administrators and system operators',
        'trainers' => 'Trainers (train-the-trainer)',
        'all' => 'Everyone',
    ];

    /** The manual each audience trains on (docs/manuals). */
    public const MANUAL = [
        'member' => 'member', 'unit_checker' => 'unit-checker', 'hr_admin' => 'hr-admin', 'adjutant' => 'adjutant',
        'functional_units' => 'functional-units', 'super_admin' => 'super-admin',
    ];

    public const STATUSES = ['planned' => 'Planned', 'held' => 'Held', 'cancelled' => 'Cancelled'];

    public static function ready(): bool
    {
        return Schema::hasTable('system_trainings') && Schema::hasTable('system_training_attendance');
    }
}
