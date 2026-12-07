<?php

namespace App\Support;

/**
 * Role -> capability matrix for admin accounts (owner-approved role set,
 * 2026-10-31). Routes use the admin.can:<capability> middleware; views and
 * controllers call AdminPermissions::can(). Data scope (which personnel) is
 * separate: App\Services\OrgScope.
 *
 * The exact split between roles is a proposal to be confirmed against PCG
 * procedures; it lives only here so it can be changed in one place.
 */
class AdminPermissions
{
    public const MATRIX = [
        'personnel.view'       => ['super_admin', 'hr_admin', 'records_reviewer', 'records_approver', 'auditor'],
        'personnel.edit'       => ['super_admin', 'hr_admin'],
        'registration.create'  => ['super_admin', 'hr_admin'],
        'registration.review'  => ['super_admin', 'hr_admin', 'records_reviewer', 'records_approver'],
        'registration.approve' => ['super_admin', 'hr_admin', 'records_approver'],
        'documents.view'       => ['super_admin', 'hr_admin', 'records_reviewer', 'records_approver', 'auditor'],
        'documents.upload'     => ['super_admin', 'hr_admin'],
        'documents.verify'     => ['super_admin', 'hr_admin', 'records_reviewer', 'records_approver'],
        'documents.restricted' => ['super_admin', 'records_approver'],
        // service certificates on request (owner request 2026-11-20)
        'certificates.issue'   => ['super_admin', 'hr_admin'],
        'reports.view'         => ['super_admin', 'hr_admin', 'records_reviewer', 'records_approver', 'auditor'],
        'org.view'             => ['super_admin', 'hr_admin', 'records_reviewer', 'records_approver', 'auditor'],
        'org.manage'           => ['super_admin'],
        'audit.view'           => ['super_admin', 'auditor'],
        'api.manage'           => ['super_admin'],   // API clients of other PCG systems (docs/API.md)
        // Re-enlistment: non-officers whose ETE (end of term of enlistment) is near
        'reenlistment.view'    => ['super_admin', 'hr_admin', 'reenlistment_admin', 'auditor'],
        'reenlistment.export'  => ['super_admin', 'hr_admin', 'reenlistment_admin'],
        // the re-enlistment process (status and requirements checklist per member, owner request 2026-11-20)
        'reenlistment.manage'  => ['super_admin', 'hr_admin', 'reenlistment_admin'],
        // Adjutant: Coast Guard awards and decorations (SOI 1.a) and Coast Guard schooling (SOI 3.a)
        'soi.adjutant'         => ['super_admin', 'adjutant'],
        'soi.reopen'           => ['super_admin', 'hr_admin', 'adjutant'],
        // Leave (owner request 2026-11-20): see requests and the calendar, decide requests, manage credits
        // (the Adjutant too, for the members of their command/unit: owner request 2026-11-20)
        // AI analytics and the HR assistant (TOR V5 1.9 / 1.10, docs/AI_ANALYTICS_AND_ASSISTANT.md)
        'insights.view'        => ['super_admin', 'hr_admin', 'records_approver', 'auditor'],
        'assistant.manage'     => ['super_admin', 'hr_admin'],   // articles (approval by another person), escalations
        'ai.oversight'         => ['super_admin', 'auditor'],    // reported outputs, model disclosure, question log
        // Support ticketing and HRMIS user training records (docs/SUPPORT_AND_TRAINING.md). Every admin files and
        // follows their own tickets; support.manage sees the whole queue and the SLA report.
        'support.manage'       => ['super_admin'],
        'training_records.view'   => ['super_admin', 'hr_admin', 'auditor'],
        'training_records.manage' => ['super_admin', 'hr_admin'],
        // PNPKI document signing (TOR V5 1.12, docs/DIGITAL_SIGNATURES.md): see and check signed documents,
        // run documents round their signatories, register signatories' public certificates
        'signing.view'         => ['super_admin', 'hr_admin', 'records_approver', 'auditor'],
        'signing.manage'       => ['super_admin', 'hr_admin'],
        'signing.certificates' => ['super_admin'],
        'attendance.view'      => ['super_admin', 'hr_admin', 'auditor'],
        'attendance.manage'    => ['super_admin', 'hr_admin'],
        'leave.view'           => ['super_admin', 'hr_admin', 'auditor', 'adjutant'],
        'leave.approve'        => ['super_admin', 'hr_admin', 'adjutant'],
        'leave.credits'        => ['super_admin', 'hr_admin', 'adjutant'],
        // Functional service units HRPC, CMC, PMC, GAD, RBAS (owner request 2026-12-01). What a person
        // may do inside a unit is decided by their unit roles (App\Support\Units\UnitAccess), not here.
        'units.access'         => ['super_admin', 'service_unit'],
        'units.manage'         => ['super_admin'],   // unit settings, staff and roles, policy rules, source register
    ];

    public static function allows(?string $role, string $capability): bool
    {
        return $role !== null && in_array($role, self::MATRIX[$capability] ?? [], true);
    }

    public static function can(string $capability): bool
    {
        return self::allows(session('admin_role'), $capability);
    }

    /** Roles that may be limited to a command/unit. */
    public static function scopableRoles(): array
    {
        return ['hr_admin', 'records_reviewer', 'records_approver', 'auditor', 'adjutant'];
    }
}
