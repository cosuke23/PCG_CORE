<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every non-public route must redirect anonymous visitors to the right
 * login page. These checks run before any database query.
 */
class AccessControlTest extends TestCase
{
    public static function adminRoutes(): array
    {
        return [
            ['get', '/admin/dashboard'],
            ['get', '/admin/leave'],
            ['post', '/admin/leave/1/review'],
            ['get', '/admin/leave/credits'],
            ['get', '/admin/leave/credits/1'],
            ['post', '/admin/leave/credits/1'],
            ['get', '/admin/leave/credits/import'],
            ['post', '/admin/leave/credits/import/confirm'],
            ['get', '/admin/leave/credits/import/template'],
            ['get', '/admin/leave/1/print'],
            ['get', '/admin/leave/readiness'],
            ['get', '/admin/leave/summary'],
            ['get', '/admin/deployments'],
            ['get', '/admin/promotions'],
            ['get', '/admin/expiring'],
            ['get', '/admin/trends'],
            ['get', '/admin/certificates'],
            ['post', '/admin/certificates/1'],
            ['get', '/admin/certificates/1/print'],
            ['post', '/admin/reenlistment/1/case'],
            ['get', '/admin/promotions/export'],
            ['get', '/admin/unit-check'],
            ['post', '/admin/unit-check/1/use-assignment'],
            ['post', '/admin/unit-check/1/use-mother-unit'],
            ['post', '/admin/deployments'],
            ['post', '/admin/deployments/1/end'],
            ['get', '/admin/leave/export'],
            ['post', '/admin/approve/1'],
            ['post', '/admin/members/1/password'],
            ['post', '/admin/reject/1'],
            ['get', '/admin/hr-analytics'],
            ['post', '/unit-users/store'],
            ['get', '/administrative-tracks'],
            ['get', '/personnel-administrative-training'],
            ['get', '/operation-tracks'],
            ['post', '/operation-tracks'],
            ['get', '/personnel/operational-training'],
            ['get', '/admin/training-applications'],
            ['get', '/admin/training-courses'],
            ['get', '/training-courses/1/students'],
            ['post', '/training-courses/1/students/import-csv'],
            ['get', '/admin/osaert'],
            ['post', '/admin/osaert/bulk-upload'],
            ['get', '/admin/organization'],
            ['get', '/admin/positions'],
            ['get', '/admin/api-clients'],
            ['get', '/admin/attendance'],
            ['get', '/admin/attendance/report'],
            ['get', '/admin/attendance/report/export'],
            ['get', '/admin/attendance/person/1'],
            ['get', '/admin/attendance/person/1/dtr'],
            ['get', '/admin/attendance/setup'],
            ['get', '/admin/attendance/import'],
            ['get', '/admin/signing'],
            ['get', '/admin/signing/new'],
            ['get', '/admin/signing/verify'],
            ['get', '/admin/signing/documents/1'],
            ['get', '/admin/signing/documents/1/versions/1'],
            ['get', '/admin/signing/certificates'],
            ['get', '/admin/insights'],
            ['get', '/admin/assistant/articles'],
            ['get', '/admin/assistant/articles/new'],
            ['get', '/admin/assistant/articles/1'],
            ['get', '/admin/assistant/try'],
            ['get', '/admin/assistant/escalations'],
            ['get', '/admin/assistant/oversight'],
            ['get', '/admin/separations'],
            ['get', '/admin/hrmis'],
            ['post', '/admin/hrmis/export'],
            ['get', '/admin/adjutant'],
            ['get', '/admin/soi'],
            ['get', '/admin/password'],
            ['post', '/admin/password'],
            ['post', '/admin/soi/1/reopen'],
            ['get', '/admin/soi/1/edit'],
            ['post', '/admin/soi/1/step1'],
            ['get', '/admin/adjutant/1'],
            ['post', '/admin/adjutant/1/awards'],
            ['post', '/admin/adjutant/1/awards/1/delete'],
            ['post', '/admin/adjutant/1/trainings'],
            ['post', '/admin/adjutant/1/trainings/1/delete'],
            ['get', '/admin/personnel'],
            ['get', '/admin/personnel/create'],
            ['get', '/admin/personnel/1/edit'],
            ['post', '/admin/personnel/1'],
            ['post', '/admin/personnel/1/promotions'],
            ['post', '/admin/personnel/1/trainings'],
            ['post', '/admin/personnel/1/documents'],
            ['get', '/admin/registrations'],
            ['get', '/admin/registrations/create'],
            ['post', '/admin/registrations'],
            ['get', '/admin/registrations/1'],
            ['post', '/admin/registrations/1/submit'],
            ['post', '/admin/registrations/1/review'],
            ['post', '/admin/registrations/1/decide'],
            ['get', '/admin/documents'],
            ['get', '/admin/documents/1/download'],
            ['post', '/admin/documents/1/verify'],
            ['get', '/admin/reports'],
            ['get', '/admin/reenlistment'],
            ['get', '/admin/units'],
            ['get', '/admin/units/HRPC'],
            ['get', '/admin/units/HRPC/cases'],
            ['get', '/admin/units/HRPC/cases/new'],
            ['post', '/admin/units/HRPC/cases'],
            ['get', '/admin/units/HRPC/cases/1'],
            ['post', '/admin/units/HRPC/cases/1'],
            ['post', '/admin/units/HRPC/cases/1/act/submit'],
            ['post', '/admin/units/HRPC/cases/1/assign'],
            ['post', '/admin/units/HRPC/cases/1/legal-hold'],
            ['post', '/admin/units/HRPC/cases/1/attachments'],
            ['get', '/admin/units/HRPC/attachments/1'],
            ['post', '/admin/units/GAD/cases/1/items'],
            ['post', '/admin/units/RBAS/cases/1/beneficiaries'],
            ['post', '/admin/units/RBAS/cases/1/beneficiaries/1'],
            ['post', '/admin/units/RBAS/cases/1/handoff'],
            ['get', '/admin/units/PMC/handoffs'],
            ['get', '/admin/units/PMC/guide'],
            ['post', '/admin/units/PMC/handoffs/1/acknowledge'],
            ['get', '/admin/units/HRPC/export'],
            ['get', '/admin/units/GAD/report'],
            ['get', '/admin/units/CMC/career'],
            ['get', '/admin/units/CMC/career/1'],
            ['get', '/admin/units/PMC/leave'],
            ['get', '/admin/units/HRPC/cycles'],
            ['post', '/admin/units/HRPC/cycles'],
            ['get', '/admin/units-admin'],
            ['post', '/admin/units-admin/units/HRPC'],
            ['post', '/admin/units-admin/members'],
            ['post', '/admin/units-admin/members/1/deactivate'],
            ['post', '/admin/units-admin/rules/1/version'],
            ['post', '/admin/units-admin/rules/1/activate'],
            ['post', '/admin/units-admin/rules/1/retire'],
            ['post', '/admin/units-admin/sources/1'],
            ['get', '/admin/reenlistment/export'],
            ['get', '/admin/reenlistment/1'],
            ['get', '/admin/personnel/1'],
            ['get', '/admin/personnel/1/service-record'],
            ['post', '/admin/personnel/1/assignments'],
            ['post', '/admin/organization'],
            ['post', '/admin/positions'],
            ['post', '/admin/api-clients'],
            ['post', '/admin/api-clients/1/revoke'],
            ['post', '/admin/attendance/enrollments'],
            ['post', '/admin/attendance/enrollments/1/end'],
            ['post', '/admin/attendance/devices'],
            ['post', '/admin/attendance/devices/1'],
            ['post', '/admin/attendance/import'],
            ['post', '/admin/attendance/import/confirm'],
            ['post', '/admin/attendance/person/1/punch'],
            ['post', '/admin/attendance/punches/1/void'],
            ['post', '/admin/signing'],
            ['post', '/admin/signing/verify'],
            ['post', '/admin/signing/documents/1/signed'],
            ['post', '/admin/signing/documents/1/cancel'],
            ['post', '/admin/signing/certificates'],
            ['post', '/admin/signing/certificates/1/deactivate'],
            ['post', '/admin/insights/report'],
            ['post', '/admin/assistant/articles'],
            ['post', '/admin/assistant/articles/1/approve'],
            ['post', '/admin/assistant/articles/1/retire'],
            ['post', '/admin/assistant/try'],
            ['post', '/admin/assistant/escalations/1/reply'],
            ['post', '/admin/assistant/feedback/1/review'],
            ['post', '/admin/separations/1/reverse'],
            ['post', '/admin/personnel/1/separation'],
            ['post', '/admin/positions/1'],
            ['post', '/admin/positions/1/fill'],
            ['post', '/admin/positions/1/vacate'],
            ['post', '/admin/organization/1'],
            ['post', '/admin/organization/1/status'],
            ['get', '/admin/help'],
            ['get', '/admin/help/hr-admin'],
            ['get', '/admin/support'],
            ['get', '/admin/support/report'],
            ['get', '/admin/support/1'],
            ['post', '/admin/support'],
            ['post', '/admin/support/1/reply'],
            ['post', '/admin/support/1/status'],
            ['post', '/admin/support/1/assign'],
            ['get', '/admin/training-records'],
            ['get', '/admin/training-records/export'],
            ['get', '/admin/training-records/1'],
            ['get', '/admin/training-records/1/print'],
            ['post', '/admin/training-records'],
            ['post', '/admin/training-records/1/status'],
            ['post', '/admin/training-records/1/people'],
            ['post', '/admin/training-records/1/attendance'],
            ['post', '/admin/training-records/1/people/1/remove'],
        ];
    }

    public static function unitRoutes(): array
    {
        return [
            ['get', '/unit/dashboard'],
            ['get', '/unit/dashboardM1'],
            ['get', '/unit/help'],
            ['get', '/unit/help/unit-checker'],
            ['get', '/unit/support'],
            ['get', '/unit/support/1'],
            ['post', '/unit/support'],
            ['post', '/unit/support/1/reply'],
            ['get', '/unit/search-serial/12345'],
            ['post', '/unit/documents/review'],
            ['post', '/unit/disciplinary/store'],
            ['delete', '/unit/disciplinary/delete/1'],
            ['get', '/unit/201-files'],
            ['get', '/unit/password'],
            ['post', '/unit/password'],
            ['get', '/unit/201-files/12345'],
            ['post', '/unit/201-files/review'],
            ['get', '/unit/leave'],
            ['post', '/unit/leave/1/review'],
            ['get', '/unit/leave/credits'],
            ['get', '/unit/leave/credits/1'],
            ['post', '/unit/leave/credits/1'],
            ['get', '/unit/leave/credits/import'],
            ['post', '/unit/leave/credits/import'],
            ['post', '/unit/leave/credits/import/confirm'],
            ['get', '/unit/leave/credits/import/template'],
            ['get', '/unit/leave/1/print'],
            ['get', '/unit/leave/readiness'],
            ['get', '/unit/leave/summary'],
            ['get', '/unit/deployments'],
            ['get', '/unit/roster'],
            ['post', '/unit/roster'],
            ['post', '/unit/roster/1/remove'],
            ['get', '/unit/recall'],
            ['post', '/unit/recall'],
            ['get', '/unit/recall/1'],
            ['post', '/unit/recall/1/close'],
            ['post', '/unit/deployments'],
            ['post', '/unit/deployments/1/end'],
            ['get', '/unit/leave/export'],
        ];
    }

    public static function applicantRoutes(): array
    {
        return [
            ['get', '/dashboard'],
            ['get', '/profile'],
            ['get', '/upload-documents'],
            ['post', '/documents/upload'],
            ['get', '/upload-201'],
            ['post', '/upload-201'],
            ['post', '/temp-save/step1'],
            ['post', '/soi/submit'],
            ['get', '/generate-soi'],
            ['get', '/mobile-app'],
            ['get', '/mobile-app/download'],
            ['get', '/leave'],
            ['get', '/notifications'],
            ['get', '/security'],
            ['get', '/assistant'],
            ['get', '/help'],
            ['get', '/help/member'],
            ['get', '/support'],
            ['get', '/support/1'],
            ['get', '/password/new'],
            ['post', '/password/new'],
            ['get', '/certificates'],
            ['get', '/my-duties'],
            ['get', '/recall/1'],
            ['post', '/recall/1'],
            ['post', '/certificates'],
            ['get', '/certificates/1/print'],
            ['post', '/security/login-code'],
            ['post', '/security/devices/others'],
            ['post', '/security/devices/1'],
            ['post', '/leave'],
            ['post', '/assistant'],
            ['post', '/support'],
            ['post', '/support/1/reply'],
            ['post', '/assistant/1/escalate'],
            ['post', '/assistant/1/report'],
            ['post', '/leave/1/cancel'],
            ['get', '/leave/1/print'],
            ['get', '/applicant/operational-training'],
        ];
    }

    #[DataProvider('adminRoutes')]
    public function test_admin_routes_require_admin_session(string $method, string $uri)
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->$method($uri)->assertRedirect(route('admin.login'));
    }

    #[DataProvider('unitRoutes')]
    public function test_unit_routes_require_unit_session(string $method, string $uri)
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->$method($uri)->assertRedirect('/unit/login');
    }

    #[DataProvider('applicantRoutes')]
    public function test_applicant_routes_require_login(string $method, string $uri)
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->$method($uri)->assertRedirect(route('login'));
    }

    public function test_unit_json_endpoint_returns_401_for_ajax()
    {
        $this->getJson('/unit/search-serial/12345')->assertStatus(401);
    }

    public function test_security_headers_are_sent()
    {
        $this->get('/admin/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    /**
     * Several routes used to point at methods or views that did not exist
     * (always HTTP 500). Every controller action must exist.
     */
    public function test_every_route_points_to_an_existing_controller_method()
    {
        $missing = [];

        foreach (app('router')->getRoutes() as $route) {
            $action = $route->getActionName();

            if (!str_contains($action, '@') || !str_starts_with($action, 'App\\')) {
                continue;
            }

            [$class, $method] = explode('@', $action);

            if (!class_exists($class) || !method_exists($class, $method)) {
                $missing[] = $route->uri() . ' -> ' . $action;
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_new_admin_pages_require_admin_session()
    {
        $this->get('/admin/unit-users')->assertRedirect(route('admin.login'));
        $this->post('/admin/unit-users/1/password')->assertRedirect(route('admin.login'));
        $this->post('/admin/unit-users/1/status')->assertRedirect(route('admin.login'));
    }
}
