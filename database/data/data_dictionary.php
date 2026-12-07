<?php

/*
 * Descriptions for the data dictionary (php artisan pcg:data-dictionary).
 * The command reads the table layout from the connected database and adds
 * these descriptions; a table or column missing here is still listed, with
 * its type, and flagged "no description" so it can be added.
 *
 * groups: one ERD diagram per group (tables in the order shown).
 * links:  logical joins that are not foreign keys in the database
 *         (most older tables join on serial_number).
 * Schema only: never put example values or personal data in this file.
 */

return [
    'groups' => [
        'Personnel master and organization' => ['org_units', 'ranks', 'personnel', 'personnel_assignments', 'promotions', 'positions', 'position_holders',
            'personnel_separations', 'personnel_trainings', 'personnel_documents', 'document_categories', 'document_access_logs', 'personnel_deployments',
            'service_certificates', 'reenlistment_cases', 'personnel_registrations', 'registration_events'],
        'Member accounts, SOI and required documents' => ['users', 'reinlist_basic_info', 'reinlist_personal_info', 'reinlist_profile', 'reinlist_dependents',
            'reinlist_academic', 'reinlist_vocational', 'reinlist_trainings', 'reinlist_appointments', 'reinlist_careers', 'reinlist_duties',
            'reinlist_cg_awards_decorations', 'reinlist_disciplinary_actions', 'reinlist_awards', 'reinlist_civilian_awards', 'reinlist_cg_appreciations', 'reinlist_cg_certificates', 'reinlist_cg_letters', 'reinlist_cg_plaques', 'reinlist_military_letters', 'reinlist_other_appreciations', 'reinlist_other_letters', 'reinlist_other_plaques',
            'personnel_data', 'personnel_201_files', 'rejected_documents',
            'member_devices', 'member_notifications'],
        'Leave, readiness and operations' => ['leave_requests', 'leave_credit_entries', 'attendance_enrollments', 'attendance_punches', 'attendance_devices', 'duty_assignments', 'recalls', 'recall_responses'],
        'Functional units' => ['functional_units', 'functional_unit_members', 'unit_cases', 'unit_case_events', 'unit_case_items', 'unit_case_attachments',
            'unit_case_beneficiaries', 'unit_handoffs', 'unit_notifications', 'policy_sources', 'policy_rules', 'recruitment_cycles', 'hrpc_applicants'],
        'Document signing' => ['signing_documents', 'signing_steps', 'signing_versions', 'signing_certificates'],
        'AI analytics and HR assistant' => ['assistant_articles', 'assistant_messages', 'assistant_escalations', 'ai_feedback'],
        'Support and HRMIS training' => ['support_tickets', 'support_ticket_events', 'system_trainings', 'system_training_attendance'],
        'Accounts, checkers and audit' => ['admin_users', 'admin_audit_logs', 'unit_users', 'api_clients', 'contact_messages', 'profiles', 'applicants'],
        'Training (MEPTDI LMS, OSAERT, tracks)' => ['courses', 'course_students', 'training_courses', 'training_applications', 'administrative_tracks',
            'operation_tracks', 'rank_equivalencies', 'osaert_trainees'],
    ],

    'links' => [
        // [from table, from column, to table, to column]
        ['users', 'serial_number', 'personnel', 'serial_number'],
        ['reinlist_basic_info', 'serial_number', 'users', 'serial_number'],
        ['reinlist_personal_info', 'serial_number', 'users', 'serial_number'],
        ['reinlist_profile', 'serial_number', 'users', 'serial_number'],
        ['reinlist_dependents', 'serial_number', 'users', 'serial_number'],
        ['reinlist_academic', 'serial_number', 'users', 'serial_number'],
        ['reinlist_vocational', 'serial_number', 'users', 'serial_number'],
        ['reinlist_trainings', 'serial_number', 'users', 'serial_number'],
        ['reinlist_appointments', 'serial_number', 'users', 'serial_number'],
        ['reinlist_careers', 'serial_number', 'users', 'serial_number'],
        ['reinlist_duties', 'serial_number', 'users', 'serial_number'],
        ['reinlist_cg_awards_decorations', 'serial_number', 'users', 'serial_number'],
        ['reinlist_disciplinary_actions', 'serial_number', 'users', 'serial_number'],
        ['reinlist_awards', 'serial_number', 'users', 'serial_number'],
        ['reinlist_civilian_awards', 'serial_number', 'users', 'serial_number'],
        ['reinlist_cg_appreciations', 'serial_number', 'users', 'serial_number'],
        ['reinlist_cg_certificates', 'serial_number', 'users', 'serial_number'],
        ['reinlist_cg_letters', 'serial_number', 'users', 'serial_number'],
        ['reinlist_cg_plaques', 'serial_number', 'users', 'serial_number'],
        ['reinlist_military_letters', 'serial_number', 'users', 'serial_number'],
        ['reinlist_other_appreciations', 'serial_number', 'users', 'serial_number'],
        ['reinlist_other_letters', 'serial_number', 'users', 'serial_number'],
        ['reinlist_other_plaques', 'serial_number', 'users', 'serial_number'],
        ['personnel_data', 'serial_number', 'users', 'serial_number'],
        ['personnel_201_files', 'serial_number', 'users', 'serial_number'],
        ['rejected_documents', 'serial_number', 'users', 'serial_number'],
        ['member_devices', 'user_id', 'users', 'id'],
        ['member_notifications', 'user_id', 'users', 'id'],
        ['leave_requests', 'serial_number', 'users', 'serial_number'],
        ['leave_credit_entries', 'serial_number', 'users', 'serial_number'],
        ['duty_assignments', 'serial_number', 'users', 'serial_number'],
        ['recall_responses', 'recall_id', 'recalls', 'id'],
        ['course_students', 'course_id', 'courses', 'id'],
        ['course_students', 'serial_number', 'users', 'serial_number'],
        ['training_applications', 'serial_number', 'users', 'serial_number'],
        ['registration_events', 'registration_id', 'personnel_registrations', 'id'],
        ['admin_audit_logs', 'admin_email', 'admin_users', 'email'],
        ['api_clients', 'created_by', 'admin_users', 'id'],
        ['attendance_enrollments', 'personnel_id', 'personnel', 'id'],
        ['attendance_punches', 'personnel_id', 'personnel', 'id'],
        ['attendance_punches', 'device_id', 'attendance_devices', 'id'],
        ['attendance_devices', 'org_unit_id', 'org_units', 'id'],
        ['attendance_devices', 'api_client_id', 'api_clients', 'id'],
        ['signing_documents', 'org_unit_id', 'org_units', 'id'],
        ['signing_steps', 'document_id', 'signing_documents', 'id'],
        ['assistant_escalations', 'message_id', 'assistant_messages', 'id'],
        ['assistant_articles', 'replaces_id', 'assistant_articles', 'id'],
        ['signing_steps', 'certificate_id', 'signing_certificates', 'id'],
        ['signing_steps', 'signed_version_id', 'signing_versions', 'id'],
        ['signing_versions', 'document_id', 'signing_documents', 'id'],
        ['signing_versions', 'step_id', 'signing_steps', 'id'],
        ['signing_certificates', 'personnel_id', 'personnel', 'id'],
        ['support_ticket_events', 'ticket_id', 'support_tickets', 'id'],
        ['support_tickets', 'assigned_to', 'admin_users', 'id'],
        ['system_trainings', 'org_unit_id', 'org_units', 'id'],
        ['system_training_attendance', 'training_id', 'system_trainings', 'id'],
        ['system_training_attendance', 'serial_number', 'personnel', 'serial_number'],
    ],

    'tables' => [
        // personnel master
        'org_units' => ['Organization tree: commands, units and sub-units (parent_id). Never hardcode units; read them from here.', [
            'parent_id' => 'Parent unit; null for the top.', 'code' => 'Short unit code shown everywhere (unique).', 'type' => 'Level of the unit in the tree.',
            'is_active' => 'Inactive units stay for history but cannot receive new assignments.']],
        'ranks' => ['Rank list for officers and non-officers with seniority order.', [
            'code' => 'Rank code (e.g. the abbreviation on documents).', 'classification' => 'officer or non_officer.', 'seniority' => 'Higher number = more senior, within a classification.']],
        'personnel' => ['Personnel master: one row per serial number. The rank of record lives here.', [
            'serial_number' => 'Service serial number; join key to the older tables (unique).', 'rank_id' => 'Rank of record; changed only by a promotion.',
            'rank_date' => 'Date of the current rank.', 'classification' => 'officer or non_officer.', 'service_status' => 'active, on leave etc.; retired / separated only through a separation record.',
            'date_entered_service' => 'Date entered the service.', 'user_id' => 'Linked member account, if any.']],
        'personnel_assignments' => ['Effective-dated unit assignments. A transfer closes the current row (end_date) and opens a new one; history is never edited.', [
            'org_unit_id' => 'Unit assigned to.', 'start_date' => 'First day in the unit.', 'end_date' => 'Last day; null = current assignment.', 'order_reference' => 'Order that made the assignment.']],
        'promotions' => ['Rank history. Written only through App\\Support\\Promotions::record, which also updates the rank of record.', [
            'from_rank_id' => 'Rank before.', 'to_rank_id' => 'Rank after.', 'effective_date' => 'Date the promotion takes effect.', 'order_reference' => 'Promotion order.']],
        'positions' => ['Authorized positions per unit, from the table of organization.', [
            'source_reference' => 'Table of organization or order that authorizes the position (required).', 'classification' => 'officer / non_officer, taken from the rank.',
            'is_active' => 'Inactive positions are not counted in the authorized strength.']],
        'position_holders' => ['Who holds a position and when; one current holder per position and one position per person.', [
            'end_date' => 'Null = holds it now.', 'end_reason' => 'Why the holding ended (e.g. Transferred, Retirement).']],
        'personnel_separations' => ['Retirement and separation records. Reversed with a reason, never deleted.', [
            'type' => 'retirement, resignation, discharge, end_of_enlistment, death, other.', 'effective_date' => 'Date the separation takes effect.',
            'org_unit_id' => 'Unit the person left (keeps scoped reports correct).', 'reversed_at' => 'Set when the record was a mistake; the person is active again.']],
        'personnel_trainings' => ['Training, courses and qualifications recorded by HR.', ['valid_until' => 'Expiry of the certificate, if any (reminders).']],
        'personnel_documents' => ['201 documents kept by HR, versioned, files encrypted in the document root.', [
            'is_current' => 'Latest version of the document.', 'status' => 'Verification status.', 'expires_on' => 'Expiry date, if any (reminders).']],
        'document_categories' => ['Kinds of 201 documents; restricted categories need documents.restricted.', []],
        'document_access_logs' => ['Who viewed or downloaded a 201 document.', []],
        'personnel_deployments' => ['Deployments and sea duty; an ended deployment can grant RNR days.', []],
        'service_certificates' => ['Service certificates issued on request, with a public verification code.', ['code' => 'Code in the QR; verified at /verify/certificate/{code}.']],
        'reenlistment_cases' => ['Re-enlistment process per member: status and requirements checklist.', []],
        'personnel_registrations' => ['Registrations entered or approved by HR before a personnel record exists.', []],
        'registration_events' => ['History of each registration decision.', []],

        // member side
        'users' => ['Member accounts (self-registration). serial_number joins to the SOI and document tables.', [
            'serial_number' => 'Service serial number; one approved account per serial.', 'status' => 'Pending / Approved / Rejected (mixed case in older rows).',
            'mother_unit' => 'Unit chosen at sign-up; unit checkers see their own unit only.', 'registration_type' => 'officer or non_officer.',
            'soi_submitted_at' => 'SOI locked since this time.', 'must_change_password' => 'Must choose an own password at next sign-in.',
            'privacy_consent_at' => 'When the member accepted the privacy notice.', 'login_code_enabled' => 'Member chose an emailed sign-in code.']],
        'reinlist_basic_info' => ['SOI step 1: name, rank (copied from the master, read-only), service dates.', []],
        'reinlist_personal_info' => ['SOI step 2: personal details, government identifiers and emergency contact.', [
            'emergency_contact_name' => 'Person to notify in case of emergency.', 'emergency_contact_relationship' => 'Relationship to the member.',
            'emergency_contact_number' => 'Contact number of that person.', 'emergency_contact_address' => 'Address of that person.']],
        'reinlist_profile' => ['SOI extra: organization, eligibility and retirement notes.', []],
        'reinlist_dependents' => ['SOI: dependents.', []],
        'reinlist_academic' => ['SOI: education.', []],
        'reinlist_vocational' => ['SOI: vocational courses.', []],
        'reinlist_trainings' => ['SOI: schooling; category coastguard rows are recorded by the Adjutant (added_by).', []],
        'reinlist_appointments' => ['SOI: appointments.', []],
        'reinlist_careers' => ['SOI: career summary.', []],
        'reinlist_duties' => ['SOI: duty assignments declared by the member.', []],
        'reinlist_cg_awards_decorations' => ['SOI 1.a Coast Guard awards and decorations, recorded by the Adjutant (added_by).', []],
        'reinlist_disciplinary_actions' => ['SOI: disciplinary actions (restricted).', []],
        'reinlist_awards' => ['SOI: other awards.', []],
        'reinlist_civilian_awards' => ['SOI: civilian awards.', []],
        'reinlist_cg_appreciations' => ['SOI: Coast Guard letters of appreciation.', []],
        'reinlist_cg_certificates' => ['SOI: Coast Guard certificates.', []],
        'reinlist_cg_letters' => ['SOI: Coast Guard letters.', []],
        'reinlist_cg_plaques' => ['SOI: Coast Guard plaques.', []],
        'reinlist_military_letters' => ['SOI: letters from other military services.', []],
        'reinlist_other_appreciations' => ['SOI: other appreciations.', []],
        'reinlist_other_letters' => ['SOI: other letters.', []],
        'reinlist_other_plaques' => ['SOI: other plaques.', []],
        'personnel_data' => ['Required documents per member (10 files plus residence pin), reviewed by unit checkers.', [
            'status' => 'Pending while the checker reviews; nothing can change meanwhile.', 'latitude' => 'Residence pin.', 'longitude' => 'Residence pin.',
            'nbi_clearance_expiration' => 'Valid-until date of the NBI clearance (reminders).']],
        'personnel_201_files' => ['Member-uploaded 201 file sections, reviewed by unit checkers.', ['status' => 'Pending / reviewed; null on older rows.']],
        'rejected_documents' => ['Items returned by a checker with a comment; marked complied when the member uploads again.', []],
        'member_devices' => ['Devices a member signed in from (/security).', []],
        'member_notifications' => ['Notifications in the member bell and the Android app.', []],
        'profiles' => ['Older applicant profile table (face verification era); kept, not used by new pages.', []],
        'applicants' => ['Legacy face-verification table name; left alone (HRPC uses hrpc_applicants).', []],

        // leave and operations
        'leave_requests' => ['Leave filed by members and decided by unit checkers or admins.', ['status' => 'pending, approved, declined, cancelled.', 'type' => 'Key in App\\Support\\LeaveTypes.']],
        'leave_credit_entries' => ['Leave credit ledger per member and pool (opening, grant, used, restored, adjustment).', []],
        'duty_assignments' => ['Duty roster per unit.', []],
        'recalls' => ['Emergency recall sent to a unit.', []],
        'recall_responses' => ['Each member\'s answer to a recall.', []],

        // functional units
        'functional_units' => ['HRPC, CMC, PMC, GAD and RBAS service units.', []],
        'functional_unit_members' => ['Staff of a functional unit with their unit role and optional scope.', []],
        'unit_cases' => ['Cases handled by a functional unit; stages from config/pcg_units.php.', ['lock_version' => 'Optimistic lock: a save from an old copy is refused.']],
        'unit_case_events' => ['Every step taken on a case, with who, reference and date.', []],
        'unit_case_items' => ['Lines of a case (e.g. GAD plan lines).', []],
        'unit_case_attachments' => ['Files attached to a case (encrypted).', []],
        'unit_case_beneficiaries' => ['RBAS beneficiaries, verified by someone other than the preparer.', []],
        'unit_handoffs' => ['Handoffs of a member\'s matter between units.', []],
        'unit_notifications' => ['Notices to a unit role about a case.', []],
        'policy_sources' => ['Register of policy sources (laws, issuances) with verification state.', []],
        'policy_rules' => ['Versioned policy rules; inactive until a verified source exists and another super admin activates them.', []],
        'recruitment_cycles' => ['HRPC recruitment cycles.', []],
        'hrpc_applicants' => ['HRPC applicants for a recruitment cycle.', []],

        // accounts and audit
        'admin_users' => ['Admin console accounts with role, scope (org_unit_id) and two-step sign-in data (encrypted).', [
            'role' => 'See App\\Support\\AdminPermissions.', 'org_unit_id' => 'Records limited to this unit and below; null = all.']],
        'admin_audit_logs' => ['Audit log of admin, unit checker, member and system actions; ids and codes only.', ['admin_email' => 'Actor: admin email, "unit: <email>", "member: <email>" or system.']],
        'unit_users' => ['Unit checker and M1 checker accounts.', ['role' => 'checker or m1_checker (all units).']],
        'attendance_enrollments' => ['Non-Uniformed Personnel tracked for attendance (docs/NUP_ATTENDANCE.md); absences count from created_at.', [
            'device_user_id' => 'User number on the office time clocks (unique); cleared when tracking stops.',
            'work_start' => 'Own start time HH:MM; null = office hours in config pcg.attendance.', 'work_end' => 'Own end time HH:MM; null = office hours.']],
        'attendance_punches' => ['Time-in/out punches from time clocks (file import, API) or added by HR with a reason. Append-only: voided with a reason, never edited or deleted.', [
            'punched_at' => 'Philippine (Asia/Manila) time as the time clock shows it.', 'direction' => 'in, out, or null when the clock did not say.',
            'source' => 'import, api or manual.', 'fingerprint' => 'SHA-256 of person and second: the same punch is kept once.',
            'note' => 'Reason for a manual punch.', 'void_reason' => 'Why the punch was voided.']],
        'signing_documents' => ['Documents going round their signatories for PNPKI digital signatures (docs/DIGITAL_SIGNATURES.md). Cancelled with a reason, never deleted.', [
            'code' => 'Public check code (XXXX-XXXX-XXXX) for /verify/document.', 'original_sha256' => 'SHA-256 of the file as first uploaded.',
            'current_version' => 'Latest version number in signing_versions.', 'status' => 'in_progress | completed | cancelled.']],
        'signing_steps' => ['The signatories of a document in order and what the server found in each signature.', [
            'certificate_id' => 'The registered certificate that must make this signature.', 'signed_at' => 'Signing time inside the signature (UTC).',
            'signature_summary' => 'JSON: state, signer, issuer, serial, fingerprint, chain, revocation, notes (no file content).']],
        'signing_versions' => ['Every version of a signed document: the original, then one per signature. Files are encrypted in the signed-documents area.', [
            'file_path' => 'Logical path in the signed-documents upload area.', 'sha256' => 'SHA-256 of the plain file.', 'step_id' => 'The signature this version added (NULL for the original).']],
        'signing_certificates' => ['Public PNPKI certificates of signatories (never a private key). Deactivated with a reason, never deleted.', [
            'fingerprint_sha256' => 'SHA-256 fingerprint of the certificate; signatures are matched by it.', 'chain_trusted' => 'Whether it led to the installed PNPKI trust bundle when registered.']],
        'assistant_articles' => ['What the HR assistant may quote, written by HR from a PCG-approved source and approved by a second officer (docs/AI_ANALYTICS_AND_ASSISTANT.md). Changed by a replacement, retired with a reason, never deleted.', [
            'question_hints' => 'Other ways members ask the question, one per line (search only).', 'source_document' => 'The policy, FAQ or directive it comes from.',
            'audience' => 'members | admins | all.', 'status' => 'draft (never used) | approved | retired.', 'replaces_id' => 'The approved article this one retires when approved.']],
        'assistant_messages' => ['Questions to the HR assistant and its answers, kept PCG_ASSISTANT_RETENTION_DAYS (pcg:assistant-purge).', [
            'user_id' => 'The member who asked (NULL when HR tried it).', 'admin_user_id' => 'The HR officer who tried it on /admin/assistant/try.',
            'kind' => 'personal | guide | article | unknown | refused.', 'sources' => 'JSON ids of what was quoted (guide:key, article:id) or the record tables read.',
            'generated' => 'Worded by the PCG-hosted language model.']],
        'assistant_escalations' => ['Questions a member sent from the assistant to an HR officer, with the answer.', [
            'serial_number' => 'The member (from their account, for OrgScope).', 'status' => 'open | answered.']],
        'ai_feedback' => ['Reports of questionable AI outputs (insights cards, assistant answers) and their review.', [
            'source' => 'insights | assistant.', 'reference' => 'Card key (with unit) or assistant_messages.id.', 'reporter' => '"admin: id" or "member: id".']],
        'support_tickets' => ['Support tickets for the SLA, filed by members, unit checkers and admins (docs/SUPPORT_AND_TRAINING.md). Never deleted.', [
            'reference' => 'HD-<year>-<number>, shown to the person who filed it.', 'requester_type' => 'member (users.id) | unit (unit_users.id) | admin (admin_users.id).',
            'severity' => 'critical | high | normal | low (sets the due times from config pcg.support.sla).', 'status' => 'open | acknowledged | in_progress | resolved | closed.',
            'response_due_at' => 'Set when filed; met when responded_at is not later.', 'resolution_due_at' => 'Set when filed; met when resolved_at is not later.',
            'reopened_count' => 'Times it went back to in_progress after resolved or closed.']],
        'support_ticket_events' => ['Append-only history of each ticket: filing, replies, internal notes, status changes, assignments.', [
            'kind' => 'created | reply | note | status | assigned.', 'internal' => 'Seen only by support staff (support.manage).']],
        'system_trainings' => ['Training sessions on using the HRMIS (TOR user training program).', [
            'audience' => 'member | unit_checker | hr_admin | adjutant | functional_units | super_admin | trainers | all (App\Support\SystemTraining).', 'org_unit_id' => 'Unit holding it (OrgScope); null = all units.',
            'status' => 'planned | held | cancelled (cancel_reason required).']],
        'system_training_attendance' => ['Participants of each HRMIS training session and whether they attended.', [
            'serial_number' => 'Personnel serial; null for a guest (participant_name and unit typed in).', 'attended' => 'Ticked after the session.']],
        'attendance_devices' => ['Registered office time clocks.', [
            'code' => 'What the clock or file is called, e.g. MEPCOM-HQ-1.', 'api_client_id' => 'The only API client allowed to send punches for it.',
            'last_seen_at' => 'When punches last arrived from it.']],
        'api_clients' => ['Tokens for other PCG systems to read the API (docs/API.md); only the SHA-256 of each token is stored. Revoked, never deleted.', [
            'token_hash' => 'SHA-256 of the token (the token is shown once).', 'token_prefix' => 'First characters, to recognise a token.',
            'scopes' => 'JSON list of read scopes (App\\Support\\ApiClients::SCOPES).', 'org_unit_id' => 'Limited to this unit and below; null = all units.',
            'allowed_ips' => 'Comma-separated addresses allowed; null = any.']],
        'contact_messages' => ['Messages from the public contact form.', []],

        // training
        'courses' => ['MEPTDI LMS courses.', []],
        'course_students' => ['Students enrolled in a MEPTDI course.', []],
        'training_courses' => ['Courses offered in the training tracks.', []],
        'training_applications' => ['Member applications for a training track course.', []],
        'administrative_tracks' => ['Administrative training track: course per rank and years in grade.', []],
        'operation_tracks' => ['Operations training track: course per rank and years in grade.', []],
        'rank_equivalencies' => ['Maps account rank codes to training track ranks.', []],
        'osaert_trainees' => ['OSAERT trainees (oil spill response training).', []],

        // framework
        'migrations' => ['Laravel migration log (additive pcg migrations only).', []],
        'failed_jobs' => ['Laravel failed queue jobs.', []],
        'password_resets' => ['Laravel password reset tokens.', []],
        'personal_access_tokens' => ['Laravel Sanctum table (unused).', []],
    ],
];
