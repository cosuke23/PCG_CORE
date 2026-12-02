<?php

/*
|--------------------------------------------------------------------------
| Functional service units (owner request 2026-12-01)
|--------------------------------------------------------------------------
| HRPC, CMC, PMC, GAD and RBAS as functional service units inside the HRMIS.
| They are software units that process cases; they are NOT org_units and
| adding them does not reorganise PCG. Parent office and jurisdiction are
| set per unit in functional_units (admin screen), not here.
|
| Requirement labels used in this file and in docs/FUNCTIONAL_UNITS.md:
|   [USER]   user-requested feature
|   [PROP]   proposed workflow (to be confirmed with the unit)
|   [POLICY] policy confirmation required: kept as an inactive rule
|   [SRC]    verified source requirement (none yet: no source could be
|            retrieved on 2026-12-01, see the source register)
*/

$terminal = ['approved', 'not_approved', 'appointed', 'withdrawn', 'closed', 'effective', 'not_recommended',
    'resolved', 'consolidated', 'exported', 'outcome_recorded', 'issued', 'declined'];

return [

    // ---------------------------------------------------------------- units [USER]
    'units' => [
        'HRPC' => [
            'name' => 'Human Resource Procurement Center',
            'official_name' => 'Human Resource Procurement Center',
            'icon' => 'user-plus',
            'responsibility' => 'Recruitment and applicant processing for Officer and Non-Officer categories, including Special Enlistment and Lateral Entry.',
        ],
        'CMC' => [
            'name' => 'Career Management Center',
            'official_name' => 'Career Management Center',
            'icon' => 'ranking-star',
            'responsibility' => 'Career development, qualifications, assignment history and promotion processing.',
        ],
        'PMC' => [
            'name' => 'Personnel Management Center',
            'official_name' => 'Personnel Management Center',
            'icon' => 'id-card',
            'responsibility' => 'Personnel administration, leave review and monitoring, absence verification and AWOL case records.',
        ],
        'GAD' => [
            'name' => 'Gender and Development',
            'official_name' => 'Gender and Development',
            'icon' => 'venus-mars',
            'responsibility' => 'GAD plans, budgets, activities, participation, accomplishment reporting and restricted referrals.',
        ],
        'RBAS' => [
            'name' => 'Retirement and Benefits Administration Service',
            // official-name alias as identified in Source S1 (to be confirmed when S1 is retrieved)
            'official_name' => 'Coast Guard Retirement and Benefits Administration Service (CGRBAS)',
            'icon' => 'hand-holding-heart',
            'responsibility' => 'Retirement, separation, benefits-case administration, pensioner records and beneficiary-service processing.',
        ],
    ],

    // ---------------------------------------------------------------- staff roles inside a unit [PROP]
    // A person can hold several. No role gives legal authority: "approver" and
    // "recorder" only allow recording a decision that the competent authority made.
    'roles' => [
        'head' => 'Unit head: assigns cases, manages unit staff (except sensitive handlers), sets legal holds',
        'processor' => 'Processor: prepares, edits and submits cases',
        'reviewer' => 'Reviewer: checks completeness, returns for completion, forwards for review',
        'approver' => 'Approver: records an approval decision (never on a case they prepared or submitted)',
        'recorder' => 'Recorder: records external official decisions, orders and outcomes with their references',
        'sensitive_handler' => 'Sensitive handler: designated to see restricted case files and sensitive attachments (assigned by a super admin only)',
        'viewer' => 'Viewer: reads the unit\'s non-restricted cases',
    ],

    // Personnel categories: never apply one category's rules to another.
    'categories' => [
        'officer' => 'Officer',
        'non_officer' => 'Non-Officer / enlisted',
        'nup' => 'Non-Uniformed Personnel',
    ],

    // HRPC entry schemes (pathways, not ranks). Which category x scheme pairs are
    // open is decided by active policy rules "hrpc.scheme.<category>.<scheme>". [POLICY]
    'schemes' => [
        'regular' => 'Regular recruitment',
        'special_enlistment' => 'Special Enlistment',
        'lateral_entry' => 'Lateral Entry',
    ],

    // Days after which an open case counts as "aging" on dashboards. [PROP]
    'aging_days' => (int) env('PCG_UNITS_AGING_DAYS', 30),
    // Groups smaller than this are shown as "fewer than N" in GAD aggregates.
    'small_cell' => (int) env('PCG_UNITS_SMALL_CELL', 5),
    // Attachments
    'attachment_max_kb' => 10240,
    'attachment_mimes' => 'pdf,jpg,jpeg,png',

    // ---------------------------------------------------------------- case types and workflows
    // statuses: key => label. transitions: action => [from, to, role, label, ...]
    //   reason: a reason is required   reference: an order/decision reference is required
    //   date: an effective/decision date is required   evidence: an attachment must already exist
    //   not_preparer: the actor may not be the one who created or submitted the case (separation of duties)
    //   not_actor_of: the actor may not be the one who did these earlier actions
    // fields: the case form (stored in unit_cases.data, except mapped columns).
    'case_types' => [

        // ======================================================= HRPC [USER] workflow [PROP]
        'hrpc_application' => [
            'unit' => 'HRPC', 'label' => 'Application', 'prefix' => 'HRPC',
            'statuses' => [
                'draft' => 'Draft', 'submitted' => 'Submitted', 'completeness_review' => 'Completeness review',
                'returned' => 'Returned for completion', 'screening' => 'Screening / evaluation',
                'for_decision' => 'For authorized decision', 'approved' => 'Approved', 'not_approved' => 'Not approved',
                'appointed' => 'Appointment / enlistment recorded', 'on_hold' => 'On hold', 'withdrawn' => 'Withdrawn',
            ],
            'transitions' => [
                'submit' => ['from' => ['draft', 'returned'], 'to' => 'submitted', 'role' => 'processor', 'label' => 'Submit application'],
                'review' => ['from' => ['submitted'], 'to' => 'completeness_review', 'role' => 'reviewer', 'label' => 'Review application'],
                'return' => ['from' => ['completeness_review', 'screening'], 'to' => 'returned', 'role' => 'reviewer', 'label' => 'Return for completion', 'reason' => true],
                'screen' => ['from' => ['completeness_review'], 'to' => 'screening', 'role' => 'reviewer', 'label' => 'Forward to screening'],
                'forward' => ['from' => ['screening'], 'to' => 'for_decision', 'role' => 'reviewer', 'label' => 'Forward for review'],
                'approve' => ['from' => ['for_decision'], 'to' => 'approved', 'role' => 'approver', 'label' => 'Record approval', 'reference' => true, 'not_preparer' => true],
                'disapprove' => ['from' => ['for_decision'], 'to' => 'not_approved', 'role' => 'approver', 'label' => 'Record not approved', 'reference' => true, 'reason' => true, 'not_preparer' => true],
                'appoint' => ['from' => ['approved'], 'to' => 'appointed', 'role' => 'recorder', 'label' => 'Record appointment / enlistment',
                    'reference' => true, 'date' => true, 'evidence' => true, 'not_preparer' => true, 'hook' => 'hrpc_appoint'],
                'hold' => ['from' => ['submitted', 'completeness_review', 'screening', 'for_decision'], 'to' => 'on_hold', 'role' => 'reviewer', 'label' => 'Put on hold', 'reason' => true],
                'resume' => ['from' => ['on_hold'], 'to' => '@previous', 'role' => 'reviewer', 'label' => 'Resume'],
                'withdraw' => ['from' => ['draft', 'submitted', 'completeness_review', 'returned', 'screening', 'on_hold'], 'to' => 'withdrawn', 'role' => 'processor', 'label' => 'Record withdrawal', 'reason' => true],
            ],
            'fields' => [
                ['name' => 'category', 'label' => 'Applicant category', 'type' => 'select', 'options' => 'categories', 'required' => true, 'column' => true],
                ['name' => 'scheme', 'label' => 'Entry scheme', 'type' => 'select', 'options' => 'schemes', 'required' => true, 'column' => true],
                ['name' => 'cycle_id', 'label' => 'Recruitment cycle', 'type' => 'cycle', 'column' => true],
                ['name' => 'submission_date', 'label' => 'Date submitted by the applicant', 'type' => 'date'],
                ['name' => 'checklist', 'label' => 'Document checklist (one item per line, mark received with [x])', 'type' => 'textarea'],
                ['name' => 'screening_schedule', 'label' => 'Screening / interview schedule', 'type' => 'datetime'],
                ['name' => 'evaluation_result', 'label' => 'Authorized evaluation result (as issued)', 'type' => 'text'],
                ['name' => 'board_record', 'label' => 'Interview / board record reference', 'type' => 'text'],
                ['name' => 'medical_clearance', 'label' => 'Medical clearance status', 'type' => 'select', 'options' => ['pending' => 'Pending', 'cleared' => 'Cleared', 'not_cleared' => 'Not cleared']],
                ['name' => 'deficiencies', 'label' => 'Deficiencies', 'type' => 'textarea'],
            ],
            'applicant' => true,
        ],

        // ======================================================= CMC [USER] workflow [PROP]
        'cmc_promotion' => [
            'unit' => 'CMC', 'label' => 'Promotion dossier', 'prefix' => 'CMC',
            'statuses' => [
                'draft' => 'Dossier in preparation', 'for_consideration' => 'For consideration', 'returned' => 'Returned for completion',
                'recommended' => 'Recommended', 'not_recommended' => 'Not recommended', 'approved' => 'Approved',
                'effective' => 'Effective (order recorded)', 'withdrawn' => 'Withdrawn',
            ],
            'transitions' => [
                'submit' => ['from' => ['draft', 'returned'], 'to' => 'for_consideration', 'role' => 'processor', 'label' => 'Submit for consideration'],
                'return' => ['from' => ['for_consideration'], 'to' => 'returned', 'role' => 'reviewer', 'label' => 'Return for completion', 'reason' => true],
                'recommend' => ['from' => ['for_consideration'], 'to' => 'recommended', 'role' => 'recorder', 'label' => 'Record board recommendation', 'reference' => true, 'not_preparer' => true],
                'not_recommend' => ['from' => ['for_consideration'], 'to' => 'not_recommended', 'role' => 'recorder', 'label' => 'Record not recommended', 'reference' => true, 'reason' => true, 'not_preparer' => true],
                'approve' => ['from' => ['recommended'], 'to' => 'approved', 'role' => 'approver', 'label' => 'Record approval by the approving authority', 'reference' => true, 'date' => true, 'not_preparer' => true, 'not_actor_of' => ['recommend']],
                'order' => ['from' => ['approved'], 'to' => 'effective', 'role' => 'recorder', 'label' => 'Record Promotion Order', 'reference' => true, 'date' => true, 'evidence' => true, 'not_preparer' => true, 'hook' => 'cmc_order'],
                'withdraw' => ['from' => ['draft', 'for_consideration', 'returned'], 'to' => 'withdrawn', 'role' => 'processor', 'label' => 'Withdraw dossier', 'reason' => true],
            ],
            'fields' => [
                ['name' => 'category', 'label' => 'Personnel category', 'type' => 'select', 'options' => 'categories', 'required' => true, 'column' => true],
                ['name' => 'target_rank_id', 'label' => 'Rank considered for', 'type' => 'rank', 'required' => true],
                ['name' => 'promotion_cycle', 'label' => 'Promotion cycle', 'type' => 'text'],
                ['name' => 'checklist', 'label' => 'Consideration checklist (one item per line, [x] = complete)', 'type' => 'textarea'],
                ['name' => 'performance', 'label' => 'Relevant performance records', 'type' => 'textarea'],
                ['name' => 'dev_plan', 'label' => 'Career-development plan', 'type' => 'textarea'],
            ],
            'personnel' => true,
        ],

        // ======================================================= PMC absence [USER] workflow [PROP]
        'pmc_absence' => [
            'unit' => 'PMC', 'label' => 'Absence case', 'prefix' => 'PMC-ABS', 'restricted' => true,
            'statuses' => [
                'pending_verification' => 'Absence pending verification', 'under_review' => 'Under review',
                'for_decision' => 'For authorized decision', 'awol_recorded' => 'AWOL recorded (per official order)',
                'resolved' => 'Resolved: not AWOL', 'returned_to_duty' => 'Returned to duty', 'closed' => 'Closed',
            ],
            'transitions' => [
                'review' => ['from' => ['pending_verification'], 'to' => 'under_review', 'role' => 'reviewer', 'label' => 'Start verification'],
                'forward' => ['from' => ['under_review'], 'to' => 'for_decision', 'role' => 'reviewer', 'label' => 'Forward for review'],
                'resolve' => ['from' => ['pending_verification', 'under_review', 'for_decision'], 'to' => 'resolved', 'role' => 'reviewer', 'label' => 'Record resolution (not AWOL)', 'reason' => true],
                'record_awol' => ['from' => ['for_decision'], 'to' => 'awol_recorded', 'role' => 'recorder', 'label' => 'Record official AWOL order',
                    'reference' => true, 'date' => true, 'evidence' => true, 'not_preparer' => true],
                'return_to_duty' => ['from' => ['awol_recorded', 'under_review', 'for_decision'], 'to' => 'returned_to_duty', 'role' => 'recorder', 'label' => 'Record return to duty', 'date' => true],
                'close' => ['from' => ['resolved', 'returned_to_duty'], 'to' => 'closed', 'role' => 'head', 'label' => 'Close case'],
            ],
            'fields' => [
                ['name' => 'absence_from', 'label' => 'Absent from', 'type' => 'date', 'required' => true],
                ['name' => 'absence_to', 'label' => 'Absent until (if known)', 'type' => 'date'],
                ['name' => 'duty_evidence', 'label' => 'Duty / attendance evidence', 'type' => 'textarea'],
                ['name' => 'orders', 'label' => 'Leave or movement orders checked', 'type' => 'textarea'],
                ['name' => 'communications', 'label' => 'Communications and explanations received', 'type' => 'textarea'],
                ['name' => 'reviewing_officer', 'label' => 'Reviewing officer', 'type' => 'text'],
            ],
            'personnel' => true,
        ],

        // ======================================================= PMC leave-balance verification [USER/PROP]
        'pmc_leave_check' => [
            'unit' => 'PMC', 'label' => 'Leave balance verification', 'prefix' => 'PMC-LV',
            'statuses' => ['open' => 'Open', 'verified' => 'Verified', 'discrepancy' => 'Discrepancy found', 'corrected' => 'Correction recorded', 'closed' => 'Closed'],
            'transitions' => [
                'verify' => ['from' => ['open'], 'to' => 'verified', 'role' => 'reviewer', 'label' => 'Verify Leave Balance'],
                'flag' => ['from' => ['open'], 'to' => 'discrepancy', 'role' => 'reviewer', 'label' => 'Record discrepancy', 'reason' => true],
                'correct' => ['from' => ['discrepancy'], 'to' => 'corrected', 'role' => 'approver', 'label' => 'Record authorized correction',
                    'reference' => true, 'reason' => true, 'not_preparer' => true, 'not_actor_of' => ['flag'], 'hook' => 'pmc_correct'],
                'close' => ['from' => ['verified', 'corrected'], 'to' => 'closed', 'role' => 'head', 'label' => 'Close'],
            ],
            'fields' => [
                ['name' => 'pool', 'label' => 'Leave credits', 'type' => 'select', 'options' => 'leave_pools', 'required' => true],
                ['name' => 'correction_days', 'label' => 'Correction (days, + or −), only when correcting', 'type' => 'number'],
                ['name' => 'notes', 'label' => 'Reconciliation notes', 'type' => 'textarea'],
            ],
            'personnel' => true,
        ],

        // ======================================================= GAD plan and budget [USER] workflow [PROP]
        'gad_plan' => [
            'unit' => 'GAD', 'label' => 'GAD Plan and Budget', 'prefix' => 'GPB',
            'statuses' => ['draft' => 'Draft', 'submitted' => 'Submitted', 'under_review' => 'Under review', 'returned' => 'Returned for completion',
                'approved' => 'Approved', 'consolidated' => 'Consolidated', 'exported' => 'Exported / submitted'],
            'transitions' => [
                'submit' => ['from' => ['draft', 'returned'], 'to' => 'submitted', 'role' => 'processor', 'label' => 'Submit plan'],
                'review' => ['from' => ['submitted'], 'to' => 'under_review', 'role' => 'reviewer', 'label' => 'Review plan'],
                'return' => ['from' => ['under_review'], 'to' => 'returned', 'role' => 'reviewer', 'label' => 'Return for completion', 'reason' => true],
                'approve' => ['from' => ['under_review'], 'to' => 'approved', 'role' => 'approver', 'label' => 'Record approval', 'reference' => true, 'not_preparer' => true],
                'consolidate' => ['from' => ['approved'], 'to' => 'consolidated', 'role' => 'head', 'label' => 'Mark consolidated'],
                'export' => ['from' => ['consolidated'], 'to' => 'exported', 'role' => 'head', 'label' => 'Record submission', 'reference' => true, 'date' => true],
            ],
            'fields' => [
                ['name' => 'year', 'label' => 'Reporting year', 'type' => 'number', 'required' => true],
                ['name' => 'office', 'label' => 'Office / unit submitting', 'type' => 'text', 'required' => true],
                ['name' => 'template', 'label' => 'Reporting template used', 'type' => 'text'],
                ['name' => 'deadline', 'label' => 'Submission deadline (as issued for this year)', 'type' => 'date'],
            ],
            'items' => true,
        ],
        'gad_report' => [
            'unit' => 'GAD', 'label' => 'GAD Accomplishment Report', 'prefix' => 'GAR',
            'statuses' => ['draft' => 'Draft', 'submitted' => 'Submitted', 'under_review' => 'Under review', 'returned' => 'Returned for completion',
                'approved' => 'Approved', 'consolidated' => 'Consolidated', 'exported' => 'Exported / submitted'],
            'transitions' => [
                'submit' => ['from' => ['draft', 'returned'], 'to' => 'submitted', 'role' => 'processor', 'label' => 'Submit report'],
                'review' => ['from' => ['submitted'], 'to' => 'under_review', 'role' => 'reviewer', 'label' => 'Review report'],
                'return' => ['from' => ['under_review'], 'to' => 'returned', 'role' => 'reviewer', 'label' => 'Return for completion', 'reason' => true],
                'approve' => ['from' => ['under_review'], 'to' => 'approved', 'role' => 'approver', 'label' => 'Record approval', 'reference' => true, 'not_preparer' => true],
                'consolidate' => ['from' => ['approved'], 'to' => 'consolidated', 'role' => 'head', 'label' => 'Mark consolidated'],
                'export' => ['from' => ['consolidated'], 'to' => 'exported', 'role' => 'head', 'label' => 'Record submission', 'reference' => true, 'date' => true],
            ],
            'fields' => [
                ['name' => 'year', 'label' => 'Reporting year', 'type' => 'number', 'required' => true],
                ['name' => 'office', 'label' => 'Office / unit reporting', 'type' => 'text', 'required' => true],
                ['name' => 'plan_reference', 'label' => 'Approved plan (reference number)', 'type' => 'text'],
                ['name' => 'deadline', 'label' => 'Submission deadline (as issued for this year)', 'type' => 'date'],
            ],
            'items' => true,
        ],
        // restricted referral register: only designated sensitive handlers [USER] workflow [PROP]
        'gad_referral' => [
            'unit' => 'GAD', 'label' => 'Restricted referral', 'prefix' => 'GAD-REF', 'restricted' => true, 'handlers_only' => true,
            'statuses' => ['received' => 'Received', 'referred' => 'Referred to the designated body', 'in_progress' => 'With the designated body',
                'decision_recorded' => 'Decision recorded', 'closed' => 'Closed'],
            'transitions' => [
                'refer' => ['from' => ['received'], 'to' => 'referred', 'role' => 'sensitive_handler', 'label' => 'Record referral', 'reference' => true],
                'acknowledge' => ['from' => ['referred'], 'to' => 'in_progress', 'role' => 'sensitive_handler', 'label' => 'Record acknowledgment by the designated body'],
                'record_decision' => ['from' => ['in_progress'], 'to' => 'decision_recorded', 'role' => 'sensitive_handler', 'label' => 'Record the official decision', 'reference' => true, 'date' => true, 'not_preparer' => true],
                'close' => ['from' => ['decision_recorded'], 'to' => 'closed', 'role' => 'sensitive_handler', 'label' => 'Close referral'],
            ],
            'fields' => [
                ['name' => 'designated_body', 'label' => 'Referred to', 'type' => 'select', 'required' => true,
                    'options' => ['gbsh_desk' => 'GBSH Desk', 'codi' => 'Committee on Decorum and Investigation (CODI)', 'disciplinary' => 'Disciplinary authority', 'other' => 'Other designated office']],
                ['name' => 'received_on', 'label' => 'Received on', 'type' => 'date', 'required' => true],
                ['name' => 'narrative', 'label' => 'Summary (restricted)', 'type' => 'textarea'],
            ],
        ],

        // ======================================================= RBAS [USER] workflow [PROP]
        'rbas_retirement' => [
            'unit' => 'RBAS', 'label' => 'Retirement / separation', 'prefix' => 'RBAS-RET',
            'statuses' => [
                'draft' => 'Draft', 'documents_review' => 'Documents under review', 'returned' => 'Returned for completion',
                'clearance' => 'For clearance / verification', 'for_review' => 'For authorized review', 'approved' => 'Approved',
                'forwarded' => 'Forwarded to responsible office', 'outcome_recorded' => 'Outcome recorded', 'closed' => 'Closed',
            ],
            'transitions' => [
                'submit' => ['from' => ['draft', 'returned'], 'to' => 'documents_review', 'role' => 'processor', 'label' => 'Submit for document review'],
                'return' => ['from' => ['documents_review', 'clearance', 'for_review'], 'to' => 'returned', 'role' => 'reviewer', 'label' => 'Return for completion', 'reason' => true],
                'to_clearance' => ['from' => ['documents_review'], 'to' => 'clearance', 'role' => 'reviewer', 'label' => 'Forward to clearance / verification'],
                'forward_review' => ['from' => ['clearance'], 'to' => 'for_review', 'role' => 'reviewer', 'label' => 'Forward for review'],
                'approve' => ['from' => ['for_review'], 'to' => 'approved', 'role' => 'approver', 'label' => 'Record approval', 'reference' => true, 'not_preparer' => true],
                'forward_office' => ['from' => ['approved'], 'to' => 'forwarded', 'role' => 'processor', 'label' => 'Forward to responsible office', 'reference' => true],
                'record_outcome' => ['from' => ['forwarded'], 'to' => 'outcome_recorded', 'role' => 'recorder', 'label' => 'Record outcome from the responsible office',
                    'reference' => true, 'date' => true, 'evidence' => true, 'not_preparer' => true, 'hook' => 'rbas_outcome'],
                'close' => ['from' => ['outcome_recorded'], 'to' => 'closed', 'role' => 'head', 'label' => 'Close case'],
            ],
            'fields' => [
                ['name' => 'category', 'label' => 'Personnel category', 'type' => 'select', 'options' => 'categories', 'required' => true, 'column' => true],
                ['name' => 'kind', 'label' => 'Type', 'type' => 'select', 'required' => true,
                    'options' => ['retirement' => 'Retirement', 'separation' => 'Separation', 'other' => 'Other (state in notes)']],
                ['name' => 'planned_date', 'label' => 'Planned retirement / separation date', 'type' => 'date'],
                ['name' => 'service_history', 'label' => 'Service-history verification notes', 'type' => 'textarea'],
                ['name' => 'clearances', 'label' => 'Clearance checklist (one per line, [x] = cleared)', 'type' => 'textarea'],
                ['name' => 'responsible_office', 'label' => 'Responsible office (Legal, Finance, records…)', 'type' => 'text'],
                ['name' => 'estimate_note', 'label' => 'Estimate (only from a validated estimator; label it as an estimate)', 'type' => 'text'],
            ],
            'personnel' => true, 'beneficiaries' => true,
        ],
        'rbas_claim' => [
            'unit' => 'RBAS', 'label' => 'Benefits claim / pensioner service', 'prefix' => 'RBAS-CLM',
            'statuses' => [
                'draft' => 'Draft', 'documents_review' => 'Documents under review', 'returned' => 'Returned for completion',
                'clearance' => 'For clearance / verification', 'for_review' => 'For authorized review', 'approved' => 'Approved',
                'forwarded' => 'Forwarded to responsible office', 'outcome_recorded' => 'Outcome recorded', 'closed' => 'Closed',
            ],
            'transitions' => [
                'submit' => ['from' => ['draft', 'returned'], 'to' => 'documents_review', 'role' => 'processor', 'label' => 'Submit for document review'],
                'return' => ['from' => ['documents_review', 'clearance', 'for_review'], 'to' => 'returned', 'role' => 'reviewer', 'label' => 'Return for completion', 'reason' => true],
                'to_clearance' => ['from' => ['documents_review'], 'to' => 'clearance', 'role' => 'reviewer', 'label' => 'Forward to clearance / verification'],
                'forward_review' => ['from' => ['clearance'], 'to' => 'for_review', 'role' => 'reviewer', 'label' => 'Forward for review'],
                'approve' => ['from' => ['for_review'], 'to' => 'approved', 'role' => 'approver', 'label' => 'Record approval', 'reference' => true, 'not_preparer' => true],
                'forward_office' => ['from' => ['approved'], 'to' => 'forwarded', 'role' => 'processor', 'label' => 'Forward to responsible office', 'reference' => true],
                'record_outcome' => ['from' => ['forwarded'], 'to' => 'outcome_recorded', 'role' => 'recorder', 'label' => 'Record outcome from the responsible office',
                    'reference' => true, 'date' => true, 'evidence' => true, 'not_preparer' => true, 'hook' => 'rbas_outcome'],
                'close' => ['from' => ['outcome_recorded'], 'to' => 'closed', 'role' => 'head', 'label' => 'Close case'],
            ],
            'fields' => [
                ['name' => 'claim_type', 'label' => 'Service requested', 'type' => 'select', 'required' => true, 'options' => [
                    'benefit_claim' => 'Benefits claim', 'pensioner_verification' => 'Pensioner verification', 'certificate' => 'Certificate request',
                    'pension_document' => 'Pension document request', 'beneficiary_service' => 'Beneficiary service']],
                ['name' => 'pensioner_status', 'label' => 'Pensioner verification status', 'type' => 'select', 'options' => ['not_applicable' => 'Not applicable', 'pending' => 'Pending', 'verified' => 'Verified by the responsible authority', 'not_verified' => 'Not verified']],
                ['name' => 'responsible_office', 'label' => 'Responsible office', 'type' => 'text'],
                ['name' => 'details', 'label' => 'Details', 'type' => 'textarea'],
            ],
            'personnel' => true, 'beneficiaries' => true,
        ],
    ],

    'terminal' => $terminal,

    // ---------------------------------------------------------------- policy rules seeded INACTIVE [POLICY]
    // Each needs a verified source, effective date and owner before an authorized
    // person can activate it. Nothing here is a PCG rule until then.
    'policy_seeds' => [
        ['key' => 'hrpc.scheme.officer.regular', 'unit' => 'HRPC', 'category' => 'officer', 'title' => 'Officer: regular recruitment open', 'source' => 'S1', 'missing' => 'Confirm the officer entry programs and their governing issuance (S1 only routes inquiries).'],
        ['key' => 'hrpc.scheme.non_officer.regular', 'unit' => 'HRPC', 'category' => 'non_officer', 'title' => 'Non-Officer: regular recruitment open', 'source' => 'S1', 'missing' => 'Confirm the enlistment program and its governing issuance.'],
        ['key' => 'hrpc.scheme.officer.lateral_entry', 'unit' => 'HRPC', 'category' => 'officer', 'title' => 'Officer: Lateral Entry open', 'source' => 'S2', 'missing' => 'Confirm that Lateral Entry applies to this category and the issuance that sets it.'],
        ['key' => 'hrpc.scheme.officer.special_enlistment', 'unit' => 'HRPC', 'category' => 'officer', 'title' => 'Officer: Special Enlistment open', 'source' => null, 'missing' => 'Special Enlistment for officers is not established by any reference supplied; confirm or keep closed.'],
        ['key' => 'hrpc.scheme.non_officer.special_enlistment', 'unit' => 'HRPC', 'category' => 'non_officer', 'title' => 'Non-Officer: Special Enlistment open', 'source' => null, 'missing' => 'Confirm the Special Enlistment issuance, its categories and conditions.'],
        ['key' => 'hrpc.scheme.non_officer.lateral_entry', 'unit' => 'HRPC', 'category' => 'non_officer', 'title' => 'Non-Officer: Lateral Entry open', 'source' => null, 'missing' => 'Lateral Entry for non-officers is not established by any reference supplied; confirm or keep closed.'],
        ['key' => 'hrpc.eligibility', 'unit' => 'HRPC', 'category' => 'all', 'title' => 'Eligibility criteria (age, education, examinations, medical)', 'source' => 'S2', 'missing' => 'Age limits, examination cutoffs and other criteria must come from the current issuance; none are invented here.'],
        ['key' => 'cmc.promotion.requirements', 'unit' => 'CMC', 'category' => 'all', 'title' => 'Promotion requirements (time in grade, schooling, board)', 'source' => 'S3', 'missing' => 'Retrieve the IRR of RA 9993 and later issuances; the existing time-in-grade defaults (2 / 3 years) in config/pcg.php are placeholders, not verified.'],
        ['key' => 'cmc.promotion.authority', 'unit' => 'CMC', 'category' => 'all', 'title' => 'Promotion board and approving authority per rank', 'source' => 'S2', 'missing' => 'Confirm which board recommends and which authority approves for each rank (S2/S3).'],
        ['key' => 'pmc.leave.counting', 'unit' => 'PMC', 'category' => 'all', 'title' => 'Leave entitlements, accrual and counting rules', 'source' => 'S1', 'missing' => 'The leave module runs on owner-set defaults (config pcg.leave) until the PCG directive is supplied; confirm per category.'],
        ['key' => 'pmc.awol.threshold', 'unit' => 'PMC', 'category' => 'all', 'title' => 'When an unexplained absence becomes AWOL', 'source' => 'S3', 'missing' => 'No threshold is set: the system never turns an absence into AWOL; only a recorded official order does.'],
        ['key' => 'gad.planning', 'unit' => 'GAD', 'category' => 'all', 'title' => 'GAD planning and reporting templates, deadlines, budget share', 'source' => 'S6', 'missing' => 'Use the PCW circular for the actual reporting year (S6 covers FY 2027) and the PCG SOP (S4).'],
        ['key' => 'gad.referral.roles', 'unit' => 'GAD', 'category' => 'all', 'title' => 'Designated referral handlers (GBSH Desk, CODI) and access', 'source' => 'S5', 'missing' => 'Confirm the designated roles and the confidentiality rules of PCG Circular 15-24 before using the referral register.'],
        ['key' => 'rbas.eligibility', 'unit' => 'RBAS', 'category' => 'all', 'title' => 'Retirement and separation eligibility conditions', 'source' => 'S2', 'missing' => 'Retirement conditions must come from current law and issuances; none are applied automatically.'],
        ['key' => 'rbas.benefit.formula', 'unit' => 'RBAS', 'category' => 'all', 'title' => 'Benefit and pension formulas', 'source' => 'S2', 'missing' => 'No formula or percentage is implemented; an estimator stays off until a verified formula is activated.'],
    ],

    // ---------------------------------------------------------------- source register seeds
    'source_seeds' => [
        ['code' => 'S1', 'issuer' => 'Philippine Coast Guard', 'title' => 'PCG Citizen\'s Charter 2025', 'doc_no' => 'PCG Citizen\'s Charter', 'doc_date' => '2025-03-30',
            'section' => 'PDF pp.304 (HRPC), 309-310 and 318-323 (CGRBAS), 391-392 (local leave)', 'url' => 'https://www.coastguard.gov.ph/images/2025/CC/PCG_CC_03302025.pdf',
            'supports' => 'HRPC inquiry routing; CGRBAS services and official name; leave service'],
        ['code' => 'S2', 'issuer' => 'Congress of the Philippines', 'title' => 'Philippine Coast Guard Law of 2009', 'doc_no' => 'Republic Act No. 9993', 'doc_date' => '2010-02-12',
            'section' => 'Provisions on appointment, promotion, benefits and retirement', 'url' => 'https://elibrary.judiciary.gov.ph/thebookshelf/showdocs/2/17034',
            'supports' => 'Appointment and promotion authorities; benefits; retirement'],
        ['code' => 'S3', 'issuer' => 'Department of Transportation / PCG', 'title' => 'Implementing Rules and Regulations of RA 9993', 'doc_no' => 'IRR of RA 9993', 'doc_date' => null,
            'section' => 'Promotion rules; references on personnel status, discipline and benefits', 'url' => 'https://mepcom.coastguard.gov.ph/wp-content/uploads/2024/02/IRR-of-Republic-Act-No-9993-1.pdf',
            'supports' => 'Promotion board and approval roles; AWOL / personnel status references'],
        ['code' => 'S4', 'issuer' => 'Philippine Coast Guard', 'title' => 'Reconstitution of the PCG GAD Focal Point System', 'doc_no' => 'SOP 13-24', 'doc_date' => '2024-06-14',
            'section' => 'GAD organization, planning, reporting and consolidation', 'url' => 'https://www.coastguard.gov.ph/images/GAD/SOP_13-24_RECONSTITUTION_OF_THE_PCG_GAD_GFPS.pdf',
            'supports' => 'GAD planning and reporting workflow'],
        ['code' => 'S5', 'issuer' => 'Philippine Coast Guard', 'title' => 'Safe Spaces Policy', 'doc_no' => 'PCG Circular 15-24', 'doc_date' => '2024-06-13',
            'section' => 'GBSH Desk, CODI, confidentiality, disciplinary roles', 'url' => 'https://www.coastguard.gov.ph/images/GAD/CIRCULAR_15-24_SAFE_SPACES_POLICY.pdf',
            'supports' => 'Restricted referral register roles and confidentiality'],
        ['code' => 'S6', 'issuer' => 'Philippine Commission on Women', 'title' => 'Preparation and online submission of FY 2027 GAD Plans and Budget', 'doc_no' => 'PCW MC 2026-04', 'doc_date' => null,
            'section' => 'Whole circular', 'url' => 'https://pcw.gov.ph/pcw-memorandum-circular-no-2026-04-preparation-and-online-submission-of-fiscal-year-fy-2027-gender-and-development-gad-plans-and-budget/',
            'supports' => 'GPB templates and deadlines for FY 2027'],
        ['code' => 'S7', 'issuer' => 'MEPCOM', 'title' => 'MEPCOM leave-audit report', 'doc_no' => 'Article', 'doc_date' => '2024-11-30',
            'section' => 'Whole article', 'url' => 'https://mepcom.coastguard.gov.ph/9871-2/',
            'supports' => 'Context for leave-balance reconciliation (not an entitlement rule)'],
        ['code' => 'S8', 'issuer' => 'Congress of the Philippines / NPC', 'title' => 'Data Privacy Act of 2012', 'doc_no' => 'Republic Act No. 10173', 'doc_date' => '2012-08-15',
            'section' => 'Lawful processing, security, access', 'url' => 'https://privacy.gov.ph/DATA-PRIVACY-ACT/',
            'supports' => 'Data minimization, restricted access, security of personal data'],
    ],
];
