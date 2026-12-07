<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\PageController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\LoginController;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TempRegistrationController;
use App\Http\Controllers\ApplicantDocumentController;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminLoginController;

use App\Http\Controllers\UnitDocumentController;
use App\Http\Controllers\UnitUserController;

use App\Http\Controllers\HRAnalyticsController;

use App\Http\Controllers\AdministrativeTrackController;
use App\Http\Controllers\PersonnelAdministrativeTrainingController;

use App\Http\Controllers\OperationTrackController;
use App\Http\Controllers\PersonnelOperationalTrainingController;

use App\Http\Controllers\TrainingCourseController;
use App\Http\Controllers\CourseStudentController;

use App\Http\Controllers\ApplicantTrainingController;
use App\Http\Controllers\TrainingApplicationController;

use App\Http\Controllers\OsaertController;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| MEPCOM HRMIS Web Routes
|
| Four audiences, each with its own access check:
|   - public          : no login
|   - applicant       : Laravel "auth" guard (users table)
|   - unit checker    : "unit.session" (unit_users table, session flag)
|   - admin           : "admin.session" (credentials from .env, session flag)
|
| Removed in the security hardening (they pointed at missing controller
| methods and always returned HTTP 500):
|   /services, /decision/submit, /meptdi-lms, GET /applicant/training/apply
| Face verification (/face-verify...) removed 2026-10-30: never linked,
| never finished; restore from git history (commit 88f19be) if needed.
|
*/


/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
*/

// PCG HRMIS main landing page; the MEPCOM HRMIS home (its command system) is /mepcom
Route::get('/', [PageController::class, 'pcg'])->name('home');
Route::get('/mepcom', [PageController::class, 'home'])->name('mepcom');
// 3D ship of the landing page, gzip-compressed by the app (ShipModelController)
Route::get('/3d/ship-model', [\App\Http\Controllers\ShipModelController::class, 'show'])->name('ship.model');
// uptime probe: {"status":"ok"} or 503, no details (App\Support\Monitor)
Route::get('/health', \App\Http\Controllers\HealthController::class)->middleware('throttle:60,1')->name('health');
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/privacy', [PageController::class, 'privacy'])->name('privacy');
Route::get('/contact', [\App\Http\Controllers\ContactController::class, 'show'])->name('contact');
Route::post('/contact', [\App\Http\Controllers\ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');

Route::get('/institutes/meptdi', function () {
    return view('pages.meptdi');
})->name('meptdi');

// Public OSAERT certificate verification
// Public OSAERT certificate verification (QR codes on printed certificates
// link to /osaert/verify/{id}). Throttled to slow down enumeration.
Route::middleware('throttle:public-verify')->group(function () {
    Route::get('/osaert/verify', [OsaertController::class, 'verify'])
        ->name('osaert.verify');
    Route::get('/osaert/verify/{trainee}', [OsaertController::class, 'verifyCertificate'])
        ->name('osaert.verify.certificate');
    // service certificates printed from PCG HRMIS (QR code -> /verify/certificate/{code})
    Route::get('/verify/certificate', [\App\Http\Controllers\ServiceCertificateController::class, 'verify'])->name('certificate.verify');
    Route::get('/verify/certificate/{code}', [\App\Http\Controllers\ServiceCertificateController::class, 'verify'])->where('code', '[A-Za-z0-9-]{1,20}')->name('certificate.verify.code');
    // documents signed with PNPKI certificates (docs/DIGITAL_SIGNATURES.md); "check your copy" never stores the file
    Route::get('/verify/document', [\App\Http\Controllers\DocumentSigningController::class, 'publicShow'])->name('signing.verify');
    Route::get('/verify/document/{code}', [\App\Http\Controllers\DocumentSigningController::class, 'publicShow'])->where('code', '[A-Za-z0-9-]{1,20}')->name('signing.verify.code');
    Route::post('/verify/document/{code}', [\App\Http\Controllers\DocumentSigningController::class, 'publicCheck'])->where('code', '[A-Za-z0-9-]{1,20}')->middleware('throttle:public-check')->name('signing.verify.check');
});


// Uploaded personnel files. FileController checks the viewer: admins and
// unit checkers see all files, personnel only their own.
Route::get('/files/{path}', [\App\Http\Controllers\FileController::class, 'show'])
    ->where('path', '.*')
    ->name('files.show');


/*
|--------------------------------------------------------------------------
| Applicant registration & login
|--------------------------------------------------------------------------
*/

Route::get('/register', [RegisterController::class, 'showRegistrationForm'])
    ->name('register');
Route::post('/register.submit', [RegisterController::class, 'register'])
    ->middleware('throttle:register')
    ->name('register.submit');

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])
    ->middleware('throttle:login')
    ->name('login.store');

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
// optional emailed sign-in code for members (App\Support\MemberLoginCode, chosen on /security)
Route::get('/login/code', [LoginController::class, 'codeForm'])->name('login.code');
Route::post('/login/code', [LoginController::class, 'codeVerify'])->middleware('throttle:login')->name('login.code.verify');
Route::post('/login/code/resend', [LoginController::class, 'codeResend'])->middleware('throttle:login')->name('login.code.resend');


/*
|--------------------------------------------------------------------------
| APPLICANT (logged-in personnel)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'member.device', 'member.password'])->group(function () {
    // emailed new password from HR: choose your own before anything else opens (owner request 2026-11-30)
    Route::get('/password/new', [\App\Http\Controllers\ChoosePasswordController::class, 'memberEdit'])->name('member.password.edit');
    Route::post('/password/new', [\App\Http\Controllers\ChoosePasswordController::class, 'memberUpdate'])
        ->middleware('throttle:member-writes')->name('member.password.update');
    // HR assistant (TOR V5 1.10, docs/AI_ANALYTICS_AND_ASSISTANT.md)
    Route::get('/assistant', [\App\Http\Controllers\AssistantController::class, 'index'])->name('assistant');
    Route::post('/assistant', [\App\Http\Controllers\AssistantController::class, 'ask'])->middleware('throttle:member-writes')->name('assistant.ask');
    Route::post('/assistant/{message}/escalate', [\App\Http\Controllers\AssistantController::class, 'escalate'])->whereNumber('message')->middleware('throttle:member-writes')->name('assistant.escalate');
    Route::post('/assistant/{message}/report', [\App\Http\Controllers\AssistantController::class, 'report'])->whereNumber('message')->middleware('throttle:member-writes')->name('assistant.report');

    // User manual and support tickets (docs/SUPPORT_AND_TRAINING.md)
    Route::get('/help', [\App\Http\Controllers\HelpController::class, 'index'])->name('help');
    Route::get('/help/{manual}', [\App\Http\Controllers\HelpController::class, 'show'])->where('manual', '[a-z-]+')->name('help.show');
    Route::get('/support', [\App\Http\Controllers\SupportController::class, 'index'])->name('support.index');
    Route::post('/support', [\App\Http\Controllers\SupportController::class, 'store'])->middleware('throttle:member-writes')->name('support.store');
    Route::get('/support/{ticket}', [\App\Http\Controllers\SupportController::class, 'show'])->whereNumber('ticket')->name('support.show');
    Route::post('/support/{ticket}/reply', [\App\Http\Controllers\SupportController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:member-writes')->name('support.reply');
    Route::get('/security', [\App\Http\Controllers\SecurityController::class, 'index'])->name('security');
    Route::get('/my-duties', [\App\Http\Controllers\DutyRosterController::class, 'mine'])->name('duties');
    Route::get('/recall/{id}', [\App\Http\Controllers\RecallController::class, 'member'])->whereNumber('id')->name('recall.show');
    Route::post('/recall/{id}', [\App\Http\Controllers\RecallController::class, 'answer'])->whereNumber('id')->middleware('throttle:member-writes')->name('recall.answer');
    Route::get('/certificates', [\App\Http\Controllers\ServiceCertificateController::class, 'index'])->name('certificates');
    Route::post('/certificates', [\App\Http\Controllers\ServiceCertificateController::class, 'store'])->middleware('throttle:member-writes')->name('certificates.store');
    Route::get('/certificates/{id}/print', [\App\Http\Controllers\ServiceCertificateController::class, 'memberPrint'])->whereNumber('id')->name('certificates.print');
    Route::post('/security/login-code', [\App\Http\Controllers\SecurityController::class, 'loginCode'])->middleware('throttle:member-writes')->name('security.login-code');
    Route::post('/security/devices/others', [\App\Http\Controllers\SecurityController::class, 'signOutOthers'])->middleware('throttle:member-writes')->name('security.devices.others');
    Route::post('/security/devices/{id}', [\App\Http\Controllers\SecurityController::class, 'signOutDevice'])->whereNumber('id')->middleware('throttle:member-writes')->name('security.devices.one');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/profile', [DashboardController::class, 'profile'])->name('profile');
    Route::get('/upload-documents', [DashboardController::class, 'uploadDocuments'])
        ->name('upload.documents');
    Route::post('/profile/update', [DashboardController::class, 'updateProfile'])
        ->middleware(['throttle:member-uploads', 'soi.open'])->name('profile.update');
    // submit the SOI: from then on every step is read-only (App\Support\SoiLock)
    Route::post('/soi/submit', [\App\Http\Controllers\SoiController::class, 'submit'])
        ->middleware(['throttle:member-writes', 'soi.open'])->name('soi.submit');

    Route::post('/documents/upload', [ApplicantDocumentController::class, 'store'])
        ->middleware('throttle:member-uploads')->name('documents.store');
    Route::get('/documents/upload', [ApplicantDocumentController::class, 'create']);

    Route::get('/upload-201', [ApplicantDocumentController::class, 'index_201'])
        ->name('upload.201');
    Route::post('/upload-201', [ApplicantDocumentController::class, 'store_201'])
        ->middleware('throttle:member-uploads')->name('upload.201.store');


    // Multi-step profile (SOI) form
    Route::post('/temp-save/step1', [TempRegistrationController::class, 'saveStep1'])->middleware(['throttle:member-writes', 'soi.open'])->name('temp.save.step1');
    Route::post('/temp-save/step2', [TempRegistrationController::class, 'saveStep2'])->middleware(['throttle:member-writes', 'soi.open'])->name('temp.save.step2');
    Route::post('/temp-save/step3', [TempRegistrationController::class, 'saveStep3'])->middleware(['throttle:member-writes', 'soi.open'])->name('temp.save.step3');
    Route::post('/temp-save/step4', [TempRegistrationController::class, 'saveStep4'])->middleware(['throttle:member-writes', 'soi.open'])->name('temp.save.step4');
    Route::post('/temp-save/step5', [TempRegistrationController::class, 'saveStep5'])->middleware(['throttle:member-writes', 'soi.open'])->name('temp.save.step5');
    Route::post('/temp-save/step6', [TempRegistrationController::class, 'saveStep6'])->middleware(['throttle:member-writes', 'soi.open'])->name('temp.save.step6');

    // /reinlist/store (one-shot SOI save) was retired 2026-11-08: no page used it and it
    // replaced Adjutant-recorded rows; the SOI saves through /temp-save/step1..6.

    Route::get('/generate-soi', [ProfileController::class, 'generateSOI'])
        ->name('generate.soi');

    // PCG HRMIS Android app: download only once the SOI is submitted (MobileAppController)
    Route::get('/mobile-app', [\App\Http\Controllers\MobileAppController::class, 'show'])
        ->name('mobile.app');
    Route::get('/mobile-app/download', [\App\Http\Controllers\MobileAppController::class, 'download'])
        ->middleware('throttle:member-writes')->name('mobile.app.download');

    // Leave (owner request 2026-11-20): file on the calendar, the unit checker approves (LeaveController)
    Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications');
    Route::get('/leave', [\App\Http\Controllers\LeaveController::class, 'index'])->name('leave.index');
    Route::post('/leave', [\App\Http\Controllers\LeaveController::class, 'store'])
        ->middleware('throttle:member-writes')->name('leave.store');
    Route::post('/leave/{id}/cancel', [\App\Http\Controllers\LeaveController::class, 'cancel'])
        ->whereNumber('id')->middleware('throttle:member-writes')->name('leave.cancel');
    Route::get('/leave/{id}/print', [\App\Http\Controllers\LeavePrintController::class, 'member'])->whereNumber('id')->name('leave.print');

    Route::get('/applicant/administrative-training', [ApplicantTrainingController::class, 'administrative'])
        ->name('applicant.administrative.training');
    Route::get('/applicant/operational-training', [ApplicantTrainingController::class, 'operational'])
        ->name('applicant.operational.training');
    // GET /applicant/training/apply removed: unlinked, and its view never existed.
    Route::post('/applicant/training/apply', [ApplicantTrainingController::class, 'store'])
        ->middleware('throttle:member-writes')->name('applicant.training.store');
});


/*
|--------------------------------------------------------------------------
| ADMIN
|--------------------------------------------------------------------------
*/

Route::get('/admin/login', [AdminLoginController::class, 'showLogin'])->name('admin.login');
// Sign-in page for the re-enlistment office: same accounts, password and email code.
Route::get('/reenlistment/login', [AdminLoginController::class, 'showReenlistmentLogin'])->name('reenlistment.login');
Route::get('/adjutant/login', [AdminLoginController::class, 'showAdjutantLogin'])->name('adjutant.login');
Route::post('/admin/login', [AdminLoginController::class, 'login'])
    ->middleware('throttle:admin-login')
    ->name('admin.login.submit');
// Sign-out is POST only (with the CSRF token), so another site cannot sign people out.
Route::post('/admin/logout', [AdminLoginController::class, 'logout'])->name('admin.logout');

// Two-factor sign-in (after the password, before the admin session exists)
Route::prefix('admin/two-factor')->name('admin.two-factor.')->group(function () {
    Route::get('/setup', [AdminLoginController::class, 'showSetup'])->name('setup');
    Route::post('/setup', [AdminLoginController::class, 'confirmSetup'])->middleware('throttle:two-factor')->name('setup.confirm');
    Route::get('/challenge', [AdminLoginController::class, 'showChallenge'])->name('challenge');
    Route::post('/challenge', [AdminLoginController::class, 'verifyChallenge'])->middleware('throttle:two-factor')->name('challenge.verify');
    Route::post('/challenge/resend', [AdminLoginController::class, 'resendCode'])->middleware('throttle:two-factor')->name('challenge.resend');
    Route::get('/recovery-codes', [AdminLoginController::class, 'showRecoveryCodes'])->name('recovery-codes');
});

/*
| Roles (admin_users.role): super_admin = everything; hr_admin = registrations,
| HR analytics, unit accounts, training, messages; lms_admin = training
| tracks, applications, courses, students, OSAERT. Every state-changing
| request is written to admin_audit_logs (admin.audit).
*/
Route::middleware(['admin.session', 'admin.audit'])->group(function () {

    // ---- first sign-in with an emailed temporary password: choose your own (every role) ----
    Route::get('/admin/password', [\App\Http\Controllers\ChoosePasswordController::class, 'adminEdit'])->name('admin.password.edit');
    Route::post('/admin/password', [\App\Http\Controllers\ChoosePasswordController::class, 'adminUpdate'])
        ->middleware('throttle:member-writes')->name('admin.password.update');

    // ---- super admin + HR admin, organisation-wide pages ----
    Route::middleware(['admin.role:super_admin,hr_admin', 'admin.orgwide'])->group(function () {
        Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');
        Route::post('/admin/approve/{id}', [AdminController::class, 'approve']);
        Route::post('/admin/reject/{id}', [AdminController::class, 'reject']);
        // email a member a new random password (they choose their own at the next sign-in)
        Route::post('/admin/members/{id}/password', [AdminController::class, 'emailMemberPassword'])
            ->whereNumber('id')->middleware('throttle:member-writes')->name('admin.members.password');

        Route::get('/admin/hr-analytics', [HRAnalyticsController::class, 'index'])
            ->name('admin.hr-analytics');

        // Unit checker accounts
        Route::post('/unit-users/store', [UnitUserController::class, 'store'])
            ->name('unit-users.store');
        Route::get('/admin/unit-users', [\App\Http\Controllers\UnitAccountController::class, 'index'])
            ->name('admin.unit-users.index');
        Route::post('/admin/unit-users/{id}/password', [\App\Http\Controllers\UnitAccountController::class, 'updatePassword'])
            ->whereNumber('id')->name('admin.unit-users.password');
        Route::post('/admin/unit-users/{id}/role', [\App\Http\Controllers\UnitAccountController::class, 'updateRole'])
            ->whereNumber('id')->name('admin.unit-users.role');
        Route::post('/admin/unit-users/{id}/status', [\App\Http\Controllers\UnitAccountController::class, 'updateStatus'])
            ->whereNumber('id')->name('admin.unit-users.status');

        // Contact messages
        Route::get('/admin/messages', [\App\Http\Controllers\ContactController::class, 'index'])->name('admin.messages.index');
        Route::post('/admin/messages/{id}/status', [\App\Http\Controllers\ContactController::class, 'updateStatus'])
            ->whereNumber('id')->name('admin.messages.status');
    });

    // ---- HRMIS modules: capability per route (App\Support\AdminPermissions),
    //      data limited to the admin's command/unit (App\Services\OrgScope) ----
    Route::get('/admin/hrmis', [\App\Http\Controllers\HrmisDashboardController::class, 'index'])
        ->middleware('admin.can:personnel.view')->name('admin.hrmis.index');
    Route::post('/admin/hrmis/export', [\App\Http\Controllers\HrmisDashboardController::class, 'export'])
        ->middleware(['admin.can:personnel.view', 'admin.can:reports.view'])->name('admin.hrmis.export');
    // service certificates: requests, issue/decline/revoke, print (App\Support\ServiceCertificates)
    Route::get('/admin/certificates', [\App\Http\Controllers\ServiceCertificateController::class, 'adminIndex'])->middleware('admin.can:personnel.view')->name('admin.certificates');
    Route::post('/admin/certificates/{id}', [\App\Http\Controllers\ServiceCertificateController::class, 'decide'])->whereNumber('id')->middleware('admin.can:certificates.issue')->name('admin.certificates.decide');
    Route::get('/admin/certificates/{id}/print', [\App\Http\Controllers\ServiceCertificateController::class, 'adminPrint'])->whereNumber('id')->middleware('admin.can:personnel.view')->name('admin.certificates.print');
    // command trends (App\Support\Trends)
    Route::get('/admin/trends', [\App\Http\Controllers\TrendsController::class, 'index'])->middleware('admin.can:personnel.view')->name('admin.trends');
    // training certificates and 201 documents expiring (App\Support\CertificateExpiry)
    Route::get('/admin/expiring', [\App\Http\Controllers\ExpiringController::class, 'index'])
        ->middleware('admin.can:personnel.view')->name('admin.expiring');
    // promotion eligibility by time in grade and schooling (App\Support\PromotionEligibility)
    Route::get('/admin/promotions', [\App\Http\Controllers\PromotionEligibilityController::class, 'index'])
        ->middleware('admin.can:personnel.view')->name('admin.promotions');
    Route::get('/admin/promotions/export', [\App\Http\Controllers\PromotionEligibilityController::class, 'export'])
        ->middleware(['admin.can:personnel.view', 'admin.can:reports.view'])->name('admin.promotions.export');
    // one unit per member: sign-up unit vs HRMIS assignment (App\Support\UnitMismatch)
    Route::get('/admin/unit-check', [\App\Http\Controllers\UnitMismatchController::class, 'index'])
        ->middleware('admin.can:personnel.view')->name('admin.unit-check');
    Route::post('/admin/unit-check/{user}/use-assignment', [\App\Http\Controllers\UnitMismatchController::class, 'useAssignment'])
        ->whereNumber('user')->middleware('admin.can:personnel.edit')->name('admin.unit-check.use-assignment');
    Route::post('/admin/unit-check/{user}/use-mother-unit', [\App\Http\Controllers\UnitMismatchController::class, 'useMotherUnit'])
        ->whereNumber('user')->middleware('admin.can:personnel.edit')->name('admin.unit-check.use-mother-unit');

    Route::get('/admin/organization', [\App\Http\Controllers\OrganizationController::class, 'index'])
        ->middleware('admin.can:org.view')->name('admin.organization.index');

    Route::get('/admin/separations', [\App\Http\Controllers\SeparationController::class, 'index'])
        ->middleware('admin.can:personnel.view')->name('admin.separations.index');
    Route::post('/admin/separations/{separation}/reverse', [\App\Http\Controllers\SeparationController::class, 'reverse'])
        ->whereNumber('separation')->middleware('admin.can:personnel.edit')->name('admin.separations.reverse');

    // API clients of other PCG systems (TOR V5 1.11, docs/API.md)
    Route::prefix('admin/api-clients')->name('admin.api-clients.')->middleware('admin.can:api.manage')
        ->controller(\App\Http\Controllers\ApiClientController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/{client}/revoke', 'revoke')->whereNumber('client')->name('revoke');
        });

    // NUP attendance (TOR V5 1.6, owner request 2026-12-08, docs/NUP_ATTENDANCE.md)
    Route::prefix('admin/attendance')->name('admin.attendance.')
        ->controller(\App\Http\Controllers\AttendanceController::class)->group(function () {
            Route::middleware('admin.can:attendance.view')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/report', 'report')->name('report');
                Route::get('/report/export', 'export')->name('export');
                Route::get('/person/{personnel}', 'person')->whereNumber('personnel')->name('person');
                Route::get('/person/{personnel}/dtr', 'dtr')->whereNumber('personnel')->name('dtr');
            });
            Route::middleware('admin.can:attendance.manage')->group(function () {
                Route::get('/setup', 'setup')->name('setup');
                Route::post('/enrollments', 'enroll')->name('enroll');
                Route::post('/enrollments/{enrollment}/end', 'unenroll')->whereNumber('enrollment')->name('unenroll');
                Route::post('/devices', 'storeDevice')->name('devices.store');
                Route::post('/devices/{device}', 'updateDevice')->whereNumber('device')->name('devices.update');
                Route::get('/import', 'importForm')->name('import');
                Route::post('/import', 'importPreview')->name('import.preview');
                Route::post('/import/confirm', 'importConfirm')->name('import.confirm');
                Route::post('/person/{personnel}/punch', 'punch')->whereNumber('personnel')->name('punch');
                Route::post('/punches/{punch}/void', 'void')->whereNumber('punch')->name('void');
            });
        });

    // AI analytics, the HR assistant's knowledge and oversight (TOR V5 1.9 / 1.10, docs/AI_ANALYTICS_AND_ASSISTANT.md)
    Route::get('/admin/insights', [\App\Http\Controllers\InsightsController::class, 'index'])->middleware('admin.can:insights.view')->name('admin.insights');
    Route::post('/admin/insights/report', [\App\Http\Controllers\InsightsController::class, 'report'])->middleware('admin.can:insights.view')->name('admin.insights.report');
    Route::prefix('admin/assistant')->name('admin.assistant.')
        ->controller(\App\Http\Controllers\AdminAssistantController::class)->group(function () {
            Route::middleware('admin.can:assistant.manage')->group(function () {
                Route::get('/articles', 'articles')->name('articles');
                Route::get('/articles/new', 'create')->name('create');
                Route::post('/articles', 'store')->name('store');
                Route::get('/articles/{article}', 'show')->whereNumber('article')->name('show');
                Route::post('/articles/{article}/approve', 'approve')->whereNumber('article')->name('approve');
                Route::post('/articles/{article}/retire', 'retire')->whereNumber('article')->name('retire');
                Route::get('/try', 'tryForm')->name('try');
                Route::post('/try', 'tryAsk')->name('try.ask');
                Route::get('/escalations', 'escalations')->name('escalations');
                Route::post('/escalations/{escalation}/reply', 'reply')->whereNumber('escalation')->name('reply');
            });
            Route::middleware('admin.can:ai.oversight')->group(function () {
                Route::get('/oversight', 'oversight')->name('oversight');
                Route::post('/feedback/{feedback}/review', 'review')->whereNumber('feedback')->name('review');
            });
        });

    // User manuals, support tickets and HRMIS training records (docs/SUPPORT_AND_TRAINING.md)
    Route::get('/admin/help', [\App\Http\Controllers\HelpController::class, 'index'])->name('admin.help');
    Route::get('/admin/help/{manual}', [\App\Http\Controllers\HelpController::class, 'show'])->where('manual', '[a-z-]+')->name('admin.help.show');
    Route::prefix('admin/support')->name('admin.support.')->controller(\App\Http\Controllers\SupportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:staff-writes')->name('store');
        Route::get('/report', 'report')->middleware('admin.can:support.manage')->name('report');
        Route::get('/{ticket}', 'show')->whereNumber('ticket')->name('show');
        Route::post('/{ticket}/reply', 'reply')->whereNumber('ticket')->middleware('throttle:staff-writes')->name('reply');
        Route::post('/{ticket}/status', 'status')->whereNumber('ticket')->middleware('admin.can:support.manage')->name('status');
        Route::post('/{ticket}/assign', 'assign')->whereNumber('ticket')->middleware('admin.can:support.manage')->name('assign');
    });
    Route::prefix('admin/training-records')->name('admin.training-records.')->controller(\App\Http\Controllers\TrainingRecordsController::class)->group(function () {
        Route::middleware('admin.can:training_records.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->name('export');
            Route::get('/{training}', 'show')->whereNumber('training')->name('show');
            Route::get('/{training}/print', 'print')->whereNumber('training')->name('print');
        });
        Route::middleware('admin.can:training_records.manage')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/{training}/status', 'status')->whereNumber('training')->name('status');
            Route::post('/{training}/people', 'addPerson')->whereNumber('training')->name('add');
            Route::post('/{training}/attendance', 'attendance')->whereNumber('training')->name('attendance');
            Route::post('/{training}/people/{person}/remove', 'removePerson')->whereNumber('training')->whereNumber('person')->name('remove');
        });
    });

    // PNPKI document signing (TOR V5 1.12, owner request 2026-12-08, docs/DIGITAL_SIGNATURES.md)
    Route::prefix('admin/signing')->name('admin.signing.')
        ->controller(\App\Http\Controllers\DocumentSigningController::class)->group(function () {
            Route::middleware('admin.can:signing.view')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/verify', 'verifyForm')->name('verify');
                Route::post('/verify', 'verifyCheck')->name('verify.check');
                Route::get('/documents/{document}', 'show')->whereNumber('document')->name('show');
                Route::get('/documents/{document}/versions/{version}', 'download')->whereNumber(['document', 'version'])->name('download');
            });
            Route::middleware('admin.can:signing.manage')->group(function () {
                Route::get('/new', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::post('/documents/{document}/signed', 'upload')->whereNumber('document')->name('upload');
                Route::post('/documents/{document}/cancel', 'cancel')->whereNumber('document')->name('cancel');
            });
            Route::middleware('admin.can:signing.certificates')->group(function () {
                Route::get('/certificates', 'certificates')->name('certificates');
                Route::post('/certificates', 'storeCertificate')->name('certificates.store');
                Route::post('/certificates/{certificate}/deactivate', 'deactivateCertificate')->whereNumber('certificate')->name('certificates.deactivate');
            });
        });

    // positions, holders and the manpower complement (TOR V5 1.3 / 1.7, owner request 2026-12-07)
    Route::prefix('admin/positions')->name('admin.positions.')
        ->controller(\App\Http\Controllers\PositionController::class)->group(function () {
            Route::get('/', 'index')->middleware('admin.can:org.view')->name('index');
            Route::middleware('admin.can:personnel.edit')->group(function () {
                Route::post('/', 'store')->name('store');
                Route::post('/{position}', 'update')->whereNumber('position')->name('update');
                Route::post('/{position}/fill', 'fill')->whereNumber('position')->name('fill');
                Route::post('/{position}/vacate', 'vacate')->whereNumber('position')->name('vacate');
            });
        });

    Route::prefix('admin/personnel')->name('admin.personnel.')
        ->controller(\App\Http\Controllers\PersonnelController::class)->group(function () {
            Route::middleware('admin.can:personnel.view')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{personnel}', 'show')->whereNumber('personnel')->name('show');
                Route::get('/{personnel}/service-record', 'serviceRecord')->whereNumber('personnel')->name('service-record');
            });
            Route::middleware('admin.can:personnel.edit')->group(function () {
                Route::get('/create', 'create')->name('create'); // new people come in through registrations
                Route::get('/{personnel}/edit', 'edit')->whereNumber('personnel')->name('edit');
                Route::post('/{personnel}', 'update')->whereNumber('personnel')->name('update');
                Route::post('/{personnel}/assignments', 'assign')->whereNumber('personnel')->name('assign');
                Route::post('/{personnel}/promotions', 'promote')->whereNumber('personnel')->name('promote');
                Route::post('/{personnel}/trainings', 'addTraining')->whereNumber('personnel')->name('trainings.store');
                // retirement and separation records (TOR V5 1.2, owner request 2026-12-07)
                Route::post('/{personnel}/separation', [\App\Http\Controllers\SeparationController::class, 'store'])->whereNumber('personnel')->name('separation.store');
            });
            Route::post('/{personnel}/documents', [\App\Http\Controllers\PersonnelDocumentController::class, 'store'])
                ->middleware('admin.can:documents.upload')->whereNumber('personnel')->name('documents.store');
        });

    Route::prefix('admin/registrations')->name('admin.registrations.')
        ->controller(\App\Http\Controllers\RegistrationController::class)->group(function () {
            Route::middleware('admin.can:registration.review')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{registration}', 'show')->whereNumber('registration')->name('show');
                Route::post('/{registration}/review', 'review')->whereNumber('registration')->name('review');
            });
            Route::middleware('admin.can:registration.create')->group(function () {
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{registration}/edit', 'edit')->whereNumber('registration')->name('edit');
                Route::post('/{registration}', 'update')->whereNumber('registration')->name('update');
                Route::post('/{registration}/submit', 'submit')->whereNumber('registration')->name('submit');
            });
            Route::post('/{registration}/decide', 'decide')->middleware('admin.can:registration.approve')
                ->whereNumber('registration')->name('decide');
        });

    Route::prefix('admin/documents')->name('admin.documents.')
        ->controller(\App\Http\Controllers\PersonnelDocumentController::class)->group(function () {
            Route::middleware('admin.can:documents.view')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{document}/download', 'download')->whereNumber('document')->name('download');
            });
            Route::post('/{document}/verify', 'verify')->middleware('admin.can:documents.verify')
                ->whereNumber('document')->name('verify');
        });

    // ---- Re-enlistment: non-officers whose ETE is near (read-only; views and exports audited)
    // ---- Leave (owner request 2026-11-20): requests, calendar and credits of the admin's scope (AdminLeaveController) ----
    Route::middleware('admin.can:leave.view')->prefix('admin/leave')->name('admin.leave.')
        ->controller(\App\Http\Controllers\AdminLeaveController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{id}/print', [\App\Http\Controllers\LeavePrintController::class, 'admin'])->whereNumber('id')->name('print');
            Route::get('/readiness', [\App\Http\Controllers\ReadinessController::class, 'admin'])->name('readiness');
            Route::get('/summary', [\App\Http\Controllers\LeaveReportController::class, 'adminSummary'])->name('summary');
            Route::get('/export', [\App\Http\Controllers\LeaveReportController::class, 'adminExport'])->name('export');
            Route::post('/{id}/review', 'review')->whereNumber('id')->middleware('admin.can:leave.approve')->name('review');
            Route::get('/credits', 'credits')->name('credits');
            Route::get('/credits/{user}', 'creditsShow')->whereNumber('user')->name('credits.show');
            Route::post('/credits/{user}', 'creditsStore')->whereNumber('user')->middleware('admin.can:leave.credits')->name('credits.store');
            Route::middleware('admin.can:leave.credits')->group(function () {
                Route::get('/credits/import', 'importForm')->name('credits.import');
                Route::post('/credits/import', 'importPreview');
                Route::post('/credits/import/confirm', 'importConfirm')->name('credits.import.confirm');
                Route::get('/credits/import/template', 'importTemplate')->name('credits.import.template');
            });
        });

    // ---- Deployments / sea duty (owner request 2026-11-20): leave.view sees, leave.credits records (DeploymentController) ----
    Route::middleware('admin.can:leave.view')->prefix('admin/deployments')->name('admin.deployments')
        ->controller(\App\Http\Controllers\DeploymentController::class)->group(function () {
            Route::get('/', 'adminIndex')->name('');
            Route::post('/', 'adminStore')->middleware('admin.can:leave.credits')->name('.store');
            Route::post('/{id}/end', 'adminEnd')->whereNumber('id')->middleware('admin.can:leave.credits')->name('.end');
        });

    // ---- SOI submissions: Adjutant, HR admin (own command/unit) and super admin reopen a submitted SOI ----
    Route::middleware('admin.can:soi.reopen')->prefix('admin/soi')->name('admin.soi.')
        ->controller(\App\Http\Controllers\SoiSubmissionController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/{user}/reopen', 'reopen')->whereNumber('user')->name('reopen');
            Route::get('/{user}/edit', 'edit')->whereNumber('user')->name('edit');
            Route::post('/{user}/step{step}', 'save')->whereNumber('user')->where('step', '[1-6]')->name('save');
        });

    // ---- Adjutant: Coast Guard awards and decorations, Coast Guard schooling (members' SOI) ----
    Route::middleware('admin.can:soi.adjutant')->prefix('admin/adjutant')->name('admin.adjutant.')
        ->controller(\App\Http\Controllers\AdjutantController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{user}', 'show')->whereNumber('user')->name('show');
            Route::post('/{user}/awards', 'storeAward')->whereNumber('user')->name('awards.store');
            Route::post('/{user}/awards/{id}/delete', 'destroyAward')->whereNumber(['user', 'id'])->name('awards.destroy');
            Route::post('/{user}/trainings', 'storeTraining')->whereNumber('user')->name('trainings.store');
            Route::post('/{user}/trainings/{id}/delete', 'destroyTraining')->whereNumber(['user', 'id'])->name('trainings.destroy');
        });

    // ---- functional service units HRPC, CMC, PMC, GAD, RBAS (owner request 2026-12-01) ----
    // admin.can:units.access lets staff in; the unit role and record scope are checked per request (UnitAccess).
    Route::middleware(['admin.can:units.manage'])->prefix('admin/units-admin')->name('admin.units-admin.')
        ->controller(\App\Http\Controllers\UnitAdminController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/units/{code}', 'updateUnit')->where('code', '[A-Za-z]+')->name('unit');
            Route::post('/members', 'saveMember')->name('member');
            Route::post('/members/{member}/deactivate', 'deactivateMember')->whereNumber('member')->name('member.deactivate');
            Route::post('/rules/{rule}/version', 'newRuleVersion')->whereNumber('rule')->name('rule.version');
            Route::post('/rules/{rule}/activate', 'activateRule')->whereNumber('rule')->name('rule.activate');
            Route::post('/rules/{rule}/retire', 'retireRule')->whereNumber('rule')->name('rule.retire');
            Route::post('/sources/{source}', 'updateSource')->whereNumber('source')->name('source');
        });
    Route::middleware(['admin.can:units.access'])->prefix('admin/units')->name('admin.units.')
        ->controller(\App\Http\Controllers\UnitController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{code}', 'dashboard')->where('code', '[A-Za-z]+')->name('dashboard');
            Route::get('/{code}/cases', 'cases')->where('code', '[A-Za-z]+')->name('cases');
            Route::get('/{code}/cases/new', 'create')->where('code', '[A-Za-z]+')->name('create');
            Route::post('/{code}/cases', 'store')->where('code', '[A-Za-z]+')->middleware('throttle:member-writes')->name('store');
            Route::get('/{code}/cases/{id}', 'show')->where('code', '[A-Za-z]+')->whereNumber('id')->name('case');
            Route::post('/{code}/cases/{id}', 'update')->where('code', '[A-Za-z]+')->whereNumber('id')->middleware('throttle:member-writes')->name('update');
            Route::post('/{code}/cases/{id}/act/{action}', 'act')->where(['code' => '[A-Za-z]+', 'action' => '[a-z_]+'])->whereNumber('id')->middleware('throttle:member-writes')->name('act');
            Route::post('/{code}/cases/{id}/assign', 'assign')->where('code', '[A-Za-z]+')->whereNumber('id')->name('assign');
            Route::post('/{code}/cases/{id}/legal-hold', 'legalHold')->where('code', '[A-Za-z]+')->whereNumber('id')->name('legal-hold');
            Route::post('/{code}/cases/{id}/attachments', 'upload')->where('code', '[A-Za-z]+')->whereNumber('id')->middleware('throttle:member-uploads')->name('upload');
            Route::get('/{code}/attachments/{att}', 'download')->where('code', '[A-Za-z]+')->whereNumber('att')->name('download');
            Route::post('/{code}/cases/{id}/items', 'addItem')->where('code', '[A-Za-z]+')->whereNumber('id')->name('items');
            Route::post('/{code}/cases/{id}/beneficiaries', 'addBeneficiary')->where('code', '[A-Za-z]+')->whereNumber('id')->name('beneficiaries');
            Route::post('/{code}/cases/{id}/beneficiaries/{ben}', 'verifyBeneficiary')->where('code', '[A-Za-z]+')->whereNumber(['id', 'ben'])->name('beneficiary.verify');
            Route::post('/{code}/cases/{id}/handoff', 'sendHandoff')->where('code', '[A-Za-z]+')->whereNumber('id')->name('handoff');
            Route::get('/{code}/handoffs', 'handoffs')->where('code', '[A-Za-z]+')->name('handoffs');
            Route::get('/{code}/guide', 'guide')->where('code', '[A-Za-z]+')->name('guide');
            Route::post('/{code}/handoffs/{handoff}/{step}', 'handoffAct')->where(['code' => '[A-Za-z]+', 'step' => 'acknowledge|complete'])->whereNumber('handoff')->name('handoff.act');
            Route::get('/{code}/export', 'export')->where('code', '[A-Za-z]+')->name('export');
            Route::get('/{code}/report', 'report')->where('code', '[A-Za-z]+')->name('report');
            Route::get('/{code}/career', 'careerSearch')->where('code', '[A-Za-z]+')->name('career.search');
            Route::get('/{code}/career/{personnel}', 'career')->where('code', '[A-Za-z]+')->whereNumber('personnel')->name('career');
            Route::get('/{code}/leave', 'leave')->where('code', '[A-Za-z]+')->name('leave');
            Route::get('/{code}/cycles', 'cycles')->where('code', '[A-Za-z]+')->name('cycles');
            Route::post('/{code}/cycles', 'storeCycle')->where('code', '[A-Za-z]+')->name('cycles.store');
        });

    Route::middleware(['admin.can:reenlistment.view', 'admin.orgwide'])->prefix('admin/reenlistment')->name('admin.reenlistment.')
        ->controller(\App\Http\Controllers\ReenlistmentController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->middleware('admin.can:reenlistment.export')->name('export');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::post('/{id}/case', 'saveCase')->whereNumber('id')->middleware('admin.can:reenlistment.manage')->name('case');
        });

    Route::get('/admin/reports', [\App\Http\Controllers\ReportController::class, 'index'])
        ->middleware('admin.can:reports.view')->name('admin.reports.index');

    // audit log: super admins and organisation-wide auditors
    Route::get('/admin/accounts/audit-log', [\App\Http\Controllers\AdminAccountController::class, 'auditLog'])
        ->middleware(['admin.can:audit.view', 'admin.orgwide'])->name('admin.accounts.audit');

    // ---- super admin only: organizational structure changes ----
    Route::middleware('admin.role:super_admin')->prefix('admin/organization')->name('admin.organization.')
        ->controller(\App\Http\Controllers\OrganizationController::class)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/{unit}', 'update')->whereNumber('unit')->name('update');
            Route::post('/{unit}/status', 'status')->whereNumber('unit')->name('status');
        });

    // ---- all admin roles: training tracks and applications (organisation-wide) ----
    Route::middleware(['admin.role:super_admin,hr_admin,lms_admin', 'admin.orgwide'])->group(function () {
        Route::get('/administrative-tracks', [AdministrativeTrackController::class, 'index'])
            ->name('administrative.tracks');
        Route::get('/personnel-administrative-training', [PersonnelAdministrativeTrainingController::class, 'index'])
            ->name('personnel.administrative.training');

        Route::prefix('operation-tracks')
            ->name('operation_tracks.')
            ->group(function () {
                Route::get('/', [OperationTrackController::class, 'index'])->name('index');
                Route::post('/', [OperationTrackController::class, 'store'])->name('store');
                Route::put('/{operationTrack}', [OperationTrackController::class, 'update'])->name('update');
                Route::delete('/{operationTrack}', [OperationTrackController::class, 'destroy'])->name('destroy');
            });

        Route::get('/personnel/operational-training', [PersonnelOperationalTrainingController::class, 'index'])
            ->name('personnel.operational.training');

        Route::prefix('admin/training-applications')
            ->name('admin.training-applications.')
            ->group(function () {
                Route::get('/', [TrainingApplicationController::class, 'index'])->name('index');
                Route::patch('/{application}/status', [TrainingApplicationController::class, 'updateStatus'])
                    ->name('status');
            });
    });

    // ---- super admin + LMS admin: MEPTDI LMS and OSAERT ----
    Route::middleware('admin.role:super_admin,lms_admin')->group(function () {
        Route::prefix('admin')
            ->name('admin.')
            ->group(function () {
                Route::resource('training-courses', TrainingCourseController::class)->except(['show']);
            });

        Route::prefix('training-courses/{course}/students')
            ->name('training-courses.students.')
            ->group(function () {
                Route::get('/', [CourseStudentController::class, 'index'])->name('index');
                Route::get('/create', [CourseStudentController::class, 'create'])->name('create');
                Route::post('/', [CourseStudentController::class, 'store'])->name('store');
                Route::get('/csv-template', [CourseStudentController::class, 'downloadTemplate'])->name('csv-template');
                Route::delete('/{student}', [CourseStudentController::class, 'destroy'])->name('destroy');
            });

        Route::post('/training-courses/{course}/students/import-csv', [CourseStudentController::class, 'importCsv'])
            ->name('import-csv');

        Route::prefix('admin/osaert')
            ->name('admin.osaert.')
            ->controller(OsaertController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/template', 'template')->name('template');
                Route::post('/bulk-upload', 'bulkUpload')->name('bulk-upload');
                Route::get('/certificates', 'certificates')->name('certificates');
            });
    });

    // ---- super admin only: administrator accounts and audit log ----
    Route::middleware('admin.role:super_admin')->prefix('admin/accounts')->name('admin.accounts.')
        ->controller(\App\Http\Controllers\AdminAccountController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/{admin}/role', 'updateRole')->name('role');
            Route::post('/{admin}/status', 'updateStatus')->name('status');
            Route::post('/{admin}/password', 'resetPassword')->name('password');
            Route::post('/{admin}/two-factor/reset', 'resetTwoFactor')->name('two-factor.reset');
        });
});


/*
|--------------------------------------------------------------------------
| UNIT CHECKERS
|--------------------------------------------------------------------------
*/

Route::get('/unit/login', [UnitUserController::class, 'loginForm']);
Route::post('/unit/login', [UnitUserController::class, 'login'])->middleware('throttle:unit-login');
Route::get('/unit/loginM1', [UnitUserController::class, 'loginFormM1']);
Route::post('/unit/loginM1', [UnitUserController::class, 'loginM1'])->middleware('throttle:unit-login');
Route::post('/unit/logout', [UnitUserController::class, 'logout'])->name('unit.logout');
// second sign-in step for unit and M1 checkers: emailed code (App\Support\UnitLoginCode)
Route::get('/unit/two-factor', [UnitUserController::class, 'twoFactorForm'])->name('unit.two-factor');
Route::post('/unit/two-factor', [UnitUserController::class, 'twoFactorVerify'])->middleware('throttle:unit-login')->name('unit.two-factor.verify');
Route::post('/unit/two-factor/resend', [UnitUserController::class, 'twoFactorResend'])->middleware('throttle:unit-login')->name('unit.two-factor.resend');

Route::middleware(['unit.session'])->group(function () {

    // first sign-in with an emailed temporary password: choose your own
    Route::get('/unit/password', [\App\Http\Controllers\ChoosePasswordController::class, 'unitEdit'])->name('unit.password.edit');
    Route::post('/unit/password', [\App\Http\Controllers\ChoosePasswordController::class, 'unitUpdate'])
        ->middleware('throttle:member-writes')->name('unit.password.update');

    Route::get('/unit/dashboard', [UnitUserController::class, 'dashboard'])->name('unit.dashboard');

    // Document review (approve / reject per document). The forms post to
    // /unit/documents/review, which used to point at an empty controller.
    // Unit checkers may only review their own unit (checked in the controller).
    Route::post('/unit/documents/review', [UnitDocumentController::class, 'review'])
        ->name('unit.documents.review');
    Route::post('/unit/documents/review-final', [UnitDocumentController::class, 'review'])
        ->name('unit.documents.review.final');

    // 201 file review (owner decision 2026-11-09): own-unit checkers for their
    // unit's members, M1 checkers for all (scoped in the controllers)
    Route::get('/unit/201-files', [UnitUserController::class, 'index_201'])->name('unit.201files');
    Route::post('/unit/201-files/review', [UnitDocumentController::class, 'review201'])
        ->name('unit.201files.review');

    // Leave approval (owner request 2026-11-20): own-unit checkers for their unit, M1 for all (UnitLeaveController)
    Route::get('/unit/leave', [\App\Http\Controllers\UnitLeaveController::class, 'index'])->name('unit.leave');
    Route::get('/unit/leave/{id}/print', [\App\Http\Controllers\LeavePrintController::class, 'unit'])->whereNumber('id')->name('unit.leave.print');
    Route::get('/unit/leave/readiness', [\App\Http\Controllers\ReadinessController::class, 'unit'])->name('unit.leave.readiness');
    Route::get('/unit/leave/summary', [\App\Http\Controllers\LeaveReportController::class, 'unitSummary'])->name('unit.leave.summary');
    Route::get('/unit/deployments', [\App\Http\Controllers\DeploymentController::class, 'unitIndex'])->name('unit.deployments');
    Route::get('/unit/roster', [\App\Http\Controllers\DutyRosterController::class, 'index'])->name('unit.roster');
    Route::post('/unit/roster', [\App\Http\Controllers\DutyRosterController::class, 'store'])->middleware('throttle:member-writes')->name('unit.roster.store');
    Route::post('/unit/roster/{id}/remove', [\App\Http\Controllers\DutyRosterController::class, 'destroy'])->whereNumber('id')->middleware('throttle:member-writes')->name('unit.roster.remove');
    Route::get('/unit/recall', [\App\Http\Controllers\RecallController::class, 'unitIndex'])->name('unit.recall');
    // User manual and support tickets (docs/SUPPORT_AND_TRAINING.md)
    Route::get('/unit/help', [\App\Http\Controllers\HelpController::class, 'index'])->name('unit.help');
    Route::get('/unit/help/{manual}', [\App\Http\Controllers\HelpController::class, 'show'])->where('manual', '[a-z-]+')->name('unit.help.show');
    Route::get('/unit/support', [\App\Http\Controllers\SupportController::class, 'index'])->name('unit.support.index');
    Route::post('/unit/support', [\App\Http\Controllers\SupportController::class, 'store'])->middleware('throttle:staff-writes')->name('unit.support.store');
    Route::get('/unit/support/{ticket}', [\App\Http\Controllers\SupportController::class, 'show'])->whereNumber('ticket')->name('unit.support.show');
    Route::post('/unit/support/{ticket}/reply', [\App\Http\Controllers\SupportController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:staff-writes')->name('unit.support.reply');
    Route::post('/unit/recall', [\App\Http\Controllers\RecallController::class, 'unitSend'])->middleware('throttle:member-writes')->name('unit.recall.send');
    Route::get('/unit/recall/{id}', [\App\Http\Controllers\RecallController::class, 'unitShow'])->whereNumber('id')->name('unit.recall.show');
    Route::post('/unit/recall/{id}/close', [\App\Http\Controllers\RecallController::class, 'unitClose'])->whereNumber('id')->name('unit.recall.close');
    Route::post('/unit/deployments', [\App\Http\Controllers\DeploymentController::class, 'unitStore'])->middleware('throttle:member-writes')->name('unit.deployments.store');
    Route::post('/unit/deployments/{id}/end', [\App\Http\Controllers\DeploymentController::class, 'unitEnd'])->whereNumber('id')->middleware('throttle:member-writes')->name('unit.deployments.end');
    Route::get('/unit/leave/export', [\App\Http\Controllers\LeaveReportController::class, 'unitExport'])->name('unit.leave.export');
    Route::post('/unit/leave/{id}/review', [\App\Http\Controllers\UnitLeaveController::class, 'review'])
        ->whereNumber('id')->middleware('throttle:member-writes')->name('unit.leave.review');

    // Leave credits (owner request 2026-11-20): balances, opening balance, RNR days, adjustments (UnitLeaveCreditController)
    Route::get('/unit/leave/credits', [\App\Http\Controllers\UnitLeaveCreditController::class, 'index'])->name('unit.leave.credits');
    Route::get('/unit/leave/credits/{user}', [\App\Http\Controllers\UnitLeaveCreditController::class, 'show'])
        ->whereNumber('user')->name('unit.leave.credits.show');
    Route::get('/unit/leave/credits/import', [\App\Http\Controllers\UnitLeaveCreditController::class, 'importForm'])->name('unit.leave.credits.import');
    Route::post('/unit/leave/credits/import', [\App\Http\Controllers\UnitLeaveCreditController::class, 'importPreview'])
        ->middleware('throttle:member-uploads');
    Route::post('/unit/leave/credits/import/confirm', [\App\Http\Controllers\UnitLeaveCreditController::class, 'importConfirm'])
        ->middleware('throttle:member-writes')->name('unit.leave.credits.import.confirm');
    Route::get('/unit/leave/credits/import/template', [\App\Http\Controllers\UnitLeaveCreditController::class, 'importTemplate'])->name('unit.leave.credits.import.template');
    Route::post('/unit/leave/credits/{user}', [\App\Http\Controllers\UnitLeaveCreditController::class, 'store'])
        ->whereNumber('user')->middleware('throttle:member-writes')->name('unit.leave.credits.store');

    // M1 checkers only (all units)
    Route::middleware(['unit.m1'])->group(function () {
        Route::get('/unit/dashboardM1', [UnitUserController::class, 'dashboardM1'])->name('unit.dashboard.m1');

        Route::get('/unit/search-serial/{serial}', [UnitUserController::class, 'searchSerial']);

        Route::post('/unit/disciplinary/store', [UnitUserController::class, 'storeDisciplinary'])
            ->name('disciplinary.store');
        Route::delete('/unit/disciplinary/delete/{id}', [UnitUserController::class, 'deleteDisciplinary'])
            ->name('disciplinary.delete');

        Route::prefix('unit')->group(function () {
            Route::get('/201-files/{id}', [UnitUserController::class, 'show_201'])->name('unit.201files.show');
        });
    });
});
