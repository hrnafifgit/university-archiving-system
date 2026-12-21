<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AiSystemEntryPointTest extends TestCase
{
    use DatabaseTransactions;

    private const AI_PERMISSION = 'ai_assistant.view';

    private const AI_SYSTEM_URL = 'https://ai.example.test/';

    private const AI_SYSTEM_SECRET = 'test-ai-system-secret';

    public function test_role_grant_shows_entry_point_and_redirects_to_configured_ai_system(): void
    {
        config(['services.ai_system.url' => self::AI_SYSTEM_URL]);
        config(['services.ai_system.sso_secret' => self::AI_SYSTEM_SECRET]);
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', ['dashboard.view']);
        $permission = AppPermission::where('permission_code', self::AI_PERMISSION)->firstOrFail();
        $role = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$permission->permission_id]);
        AppUser::forgetAuthCache((string) $user->user_id);

        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('ai.system.redirect'), false)
            ->assertSee('id="uas-ai-fab"', false)
            ->assertSee('fixed bottom-8 left-3 sm:bottom-5 sm:left-5', false);

        $response = $this->get(route('ai.system.redirect'))->assertRedirect();
        $redirectUrl = (string) $response->headers->get('Location');
        parse_str((string) parse_url($redirectUrl, PHP_URL_QUERY), $query);

        $this->assertSame('/handoff', parse_url($redirectUrl, PHP_URL_PATH));
        $this->assertSame((string) $user->user_id, $query['user_id']);
        $this->assertGreaterThan(time(), (int) $query['expires']);
        $this->assertSame(
            hash_hmac('sha256', $query['user_id'].'|'.$query['expires'].'|/handoff', self::AI_SYSTEM_SECRET),
            $query['signature'],
        );
    }

    public function test_role_grant_shows_entry_point_and_returns_friendly_error_when_url_is_unconfigured(): void
    {
        config(['services.ai_system.url' => '']);
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', ['dashboard.view']);
        $permission = AppPermission::where('permission_code', self::AI_PERMISSION)->firstOrFail();
        $role = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$permission->permission_id]);
        AppUser::forgetAuthCache((string) $user->user_id);

        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('ai.system.redirect'), false);

        $this->get(route('ai.system.redirect'))
            ->assertServiceUnavailable()
            ->assertSeeText('The external AI service URL is not configured yet. Please contact an administrator.');
    }

    public function test_user_without_ai_permission_does_not_see_entry_or_access_redirect(): void
    {
        config(['services.ai_system.url' => self::AI_SYSTEM_URL]);
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', ['dashboard.view']);

        $this->assertFalse($user->hasPermission(self::AI_PERMISSION));
        $this->actingAsAppUser($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('ai.system.redirect'), false);

        $this->get(route('ai.system.redirect'))->assertForbidden();
    }

    public function test_direct_deny_hides_entry_and_blocks_role_granted_ai_permission(): void
    {
        config(['services.ai_system.url' => self::AI_SYSTEM_URL]);
        config(['services.ai_system.sso_secret' => self::AI_SYSTEM_SECRET]);
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', ['dashboard.view']);
        $permission = AppPermission::where('permission_code', self::AI_PERMISSION)->firstOrFail();
        $role = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$permission->permission_id]);
        $user->directPermissions()->syncWithoutDetaching([
            $permission->permission_id => [
                'effect' => 'deny',
                'expires_at' => null,
            ],
        ]);
        AppUser::forgetAuthCache((string) $user->user_id);
        $user = $user->fresh(['roles.permissions', 'directPermissions']);

        $this->assertFalse($user->hasPermission(self::AI_PERMISSION));
        $this->actingAsAppUser($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('ai.system.redirect'), false);

        $this->get(route('ai.system.redirect'))->assertForbidden();

        $this->withHeaders($this->signedIdentityHeaders($user))
            ->getJson(route('ai.system.identity', ['user_id' => $user->user_id]))
            ->assertForbidden();
    }

    public function test_ai_identity_endpoint_returns_context_for_a_signed_authorized_user(): void
    {
        config(['services.ai_system.sso_secret' => self::AI_SYSTEM_SECRET]);
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', ['dashboard.view']);
        $permission = AppPermission::where('permission_code', self::AI_PERMISSION)->firstOrFail();
        $role = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$permission->permission_id]);
        AppUser::forgetAuthCache((string) $user->user_id);
        $user = $user->fresh(['roles.permissions', 'directPermissions']);

        $response = $this->withHeaders($this->signedIdentityHeaders($user))
            ->getJson(route('ai.system.identity', ['user_id' => $user->user_id]))
            ->assertOk()
            ->assertJsonPath('user_id', (string) $user->user_id)
            ->assertJsonPath('username', (string) $user->username);

        $this->assertContains('ai_assistant.view', $response->json('permissions'));
    }

    public function test_loopback_ai_url_rewrites_host_to_request_lan_host(): void
    {
        config(['services.ai_system.url' => 'http://127.0.0.1:8100']);
        config(['services.ai_system.sso_secret' => self::AI_SYSTEM_SECRET]);
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', ['dashboard.view']);
        $permission = AppPermission::where('permission_code', self::AI_PERMISSION)->firstOrFail();
        $role = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$permission->permission_id]);
        AppUser::forgetAuthCache((string) $user->user_id);

        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));

        $response = $this->get('http://192.168.8.160:8000/ai-system')->assertRedirect();
        $location = (string) $response->headers->get('Location');

        $this->assertSame('192.168.8.160', parse_url($location, PHP_URL_HOST));
        $this->assertSame(8100, parse_url($location, PHP_URL_PORT));
        $this->assertSame('/handoff', parse_url($location, PHP_URL_PATH));
    }

    /**
     * @return array<string, string>
     */
    private function signedIdentityHeaders(AppUser $user): array
    {
        $timestamp = (string) time();
        $userId = (string) $user->user_id;
        $canonical = $timestamp.'|'.$userId.'|GET|/ai-system/identity';

        return [
            'X-AI-Internal-Secret' => self::AI_SYSTEM_SECRET,
            'X-AI-User-Id' => $userId,
            'X-AI-Timestamp' => $timestamp,
            'X-AI-Signature' => hash_hmac('sha256', $canonical, self::AI_SYSTEM_SECRET),
        ];
    }
}
