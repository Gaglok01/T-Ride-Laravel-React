<?php

namespace Tests\Unit\Rbac;

use App\Http\Middleware\EnsureActiveStaff;
use Illuminate\Http\Request;
use Tests\TestCase;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveStaffTest extends TestCase
{
    private function checkStatus(
        string $status,
        string $path = '/api/admin/me'
    ): Response {
        $request = Request::create($path, 'GET');

        $request->setUserResolver(
            fn ($guard = null) => (object) [
                'status' => $status,
            ]
        );

        return (new EnsureActiveStaff())->handle(
            $request,
            fn ($request) => new Response('ALLOWED', 200)
        );
    }

    public function test_active_staff_is_allowed(): void
    {
        $this->assertSame(
            200,
            $this->checkStatus('active')->getStatusCode()
        );
    }

    public function test_suspended_staff_is_denied(): void
    {
        $this->assertSame(
            403,
            $this->checkStatus('suspended')->getStatusCode()
        );
    }

    public function test_inactive_staff_is_denied(): void
    {
        $this->assertSame(
            403,
            $this->checkStatus('inactive')->getStatusCode()
        );
    }

    public function test_missing_user_is_denied(): void
    {
        $request = Request::create('/api/admin/me', 'GET');
        $request->setUserResolver(fn ($guard = null) => null);

        $response = (new EnsureActiveStaff())->handle(
            $request,
            fn ($request) => new Response('ALLOWED', 200)
        );

        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_non_admin_path_is_unaffected(): void
    {
        $this->assertSame(
            200,
            $this->checkStatus(
                'suspended',
                '/api/app/driver/heat-map'
            )->getStatusCode()
        );
    }
}
