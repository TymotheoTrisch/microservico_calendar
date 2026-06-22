<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class AdminPanelAuthorizationMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('admin.auth.enabled', true);
        config()->set('admin.auth.bootstrap_enabled', true);
        config()->set('admin.auth.bootstrap_email', 'admin@local');
        config()->set('admin.auth.bootstrap_name', 'Calendar Admin');
        config()->set('admin.auth.bootstrap_password_hash', Hash::make('secret-admin-password'));
        config()->set('admin.auth.token_secret', 'admin-test-token-secret');
        config()->set('admin.auth.token_ttl_minutes', 60);
    }

    public function test_every_permission_protected_admin_route_requires_authentication(): void
    {
        $routes = $this->permissionProtectedAdminRoutes();

        $this->assertGreaterThan(25, count($routes), 'Admin route matrix should cover the protected panel surface.');

        foreach ($routes as $route) {
            $this->json($this->primaryMethod($route), $this->sampleUri($route))
                ->assertUnauthorized()
                ->assertJsonPath('error.code', 'admin.auth_required');
        }
    }

    public function test_every_permission_protected_admin_route_rejects_sessions_without_required_permission(): void
    {
        $token = $this->adminTokenWithRoles([]);
        $routes = $this->permissionProtectedAdminRoutes();

        $this->assertGreaterThan(25, count($routes), 'Admin route matrix should cover the protected panel surface.');

        foreach ($routes as $route) {
            $permission = $this->routePermission($route);
            $this->assertNotNull($permission, $route->uri());

            $this->withAdminSession($token)
                ->json($this->primaryMethod($route), $this->sampleUri($route))
                ->assertForbidden()
                ->assertJsonPath('error.code', 'admin.permission_denied')
                ->assertJsonPath('error.details.permission', $permission);
        }
    }

    /**
     * @return array<int, LaravelRoute>
     */
    private function permissionProtectedAdminRoutes(): array
    {
        return collect(Route::getRoutes())
            ->filter(fn (LaravelRoute $route): bool => str_starts_with($route->uri(), 'api/admin/'))
            ->filter(fn (LaravelRoute $route): bool => $this->routePermission($route) !== null)
            ->values()
            ->all();
    }

    private function routePermission(LaravelRoute $route): ?string
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'admin.permission:')) {
                return substr($middleware, strlen('admin.permission:'));
            }
        }

        return null;
    }

    private function primaryMethod(LaravelRoute $route): string
    {
        $methods = array_values(array_filter($route->methods(), static fn (string $method): bool => $method !== 'HEAD'));

        return $methods[0] ?? 'GET';
    }

    private function sampleUri(LaravelRoute $route): string
    {
        return '/'.preg_replace('/\{[^}]+\}/', '00000000-0000-4000-8000-000000000001', $route->uri());
    }

    /**
     * @param  array<int, string>  $roles
     */
    private function adminTokenWithRoles(array $roles): string
    {
        config()->set('admin.auth.bootstrap_roles', $roles !== [] ? $roles : ['no_access']);

        return (string) $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@local',
            'password' => 'secret-admin-password',
        ])->json('data.token');
    }
}
