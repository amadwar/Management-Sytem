<?php

use App\Application\Platform\TenantAccess;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Module;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->seed([AuthorizationSeeder::class, ModuleSeeder::class]);
    $this->operator = User::factory()->create(['tenant_id' => null, 'is_platform_admin' => true]);
    $this->company = Tenant::factory()->create();
    $this->member = crmUser($this->company);
    $this->plan = Plan::query()->create(['public_id' => (string) Str::uuid(), 'name' => 'Pilot', 'code' => 'pilot', 'monthly_price' => 25, 'annual_price' => 250, 'currency_code' => 'EUR', 'is_active' => true, 'modules' => ['crm'], 'trial_days' => 14, 'users_limit' => 1, 'branches_limit' => 1]);
    $this->assignment = ['version' => 1, 'action' => 'subscription', 'plan_id' => $this->plan->public_id, 'kind' => 'trial', 'trial_days' => 14, 'starts_at' => now()->format('Y-m-d\TH:i:sP'), 'request_key' => (string) Str::uuid(), 'reason' => 'Pilot vereinbart'];
});

it('enforces the exclusive trial end for an already authenticated company user', function () {
    $this->actingAs($this->operator)->postJson('/api/v1/platform/tenants/'.$this->company->public_id.'/access', $this->assignment)->assertOk()->assertJsonPath('data.access.state', 'trial');
    $this->actingAs($this->member)->getJson('/api/v1/crm/customers')->assertOk();
    $this->travelTo(Subscription::withoutGlobalScopes()->first()->ends_at);
    $this->getJson('/api/v1/crm/customers')->assertForbidden()->assertJsonPath('code', 'company_access_unavailable');
    $this->getJson('/api/v1/auth/access')->assertOk()->assertJsonPath('data.state', 'expired');
});

it('accepts only 14 to 30 trial days and rejects overlap without altering the current license', function () {
    $url = '/api/v1/platform/tenants/'.$this->company->public_id.'/access';
    $this->actingAs($this->operator)->postJson($url, [...$this->assignment, 'trial_days' => 13])->assertUnprocessable();
    $this->postJson($url, [...$this->assignment, 'trial_days' => 31])->assertUnprocessable();
    $this->postJson($url, [...$this->assignment, 'trial_days' => 30])->assertOk();
    $this->postJson($url, [...$this->assignment, 'version' => 2, 'request_key' => (string) Str::uuid()])->assertUnprocessable();
    expect(Subscription::withoutGlobalScopes()->count())->toBe(1);
});

it('replays a successful assignment safely and rejects changed retry data and stale writes', function () {
    $url = '/api/v1/platform/tenants/'.$this->company->public_id.'/access';
    $this->actingAs($this->operator)->postJson($url, $this->assignment)->assertOk();
    $this->postJson($url, $this->assignment)->assertOk();
    $this->postJson($url, [...$this->assignment, 'trial_days' => 30])->assertConflict();
    $this->postJson($url, ['version' => 1, 'action' => 'access', 'status' => 'suspended', 'reason' => 'Old screen'])->assertConflict();
    expect(Subscription::withoutGlobalScopes()->count())->toBe(1);
});

it('pauses and resumes without extending time and keeps cancellation terminal', function () {
    $url = '/api/v1/platform/tenants/'.$this->company->public_id.'/access';
    $this->actingAs($this->operator)->postJson($url, $this->assignment)->assertOk();
    $subscription = Subscription::withoutGlobalScopes()->first();
    $payload = ['action' => 'subscription_status', 'subscription_id' => $subscription->public_id, 'reason' => 'Vereinbarung'];
    $this->postJson($url, [...$payload, 'version' => 2, 'status' => 'paused'])->assertOk()->assertJsonPath('data.access.allowed', false);
    $this->postJson($url, [...$payload, 'version' => 3, 'status' => 'resumed'])->assertOk()->assertJsonPath('data.access.allowed', true);
    expect($subscription->fresh()->ends_at->toISOString())->toBe($subscription->ends_at->toISOString());
    $this->postJson($url, [...$payload, 'version' => 4, 'status' => 'cancelled'])->assertOk()->assertJsonPath('data.access.allowed', false);
    $this->postJson($url, [...$payload, 'version' => 5, 'status' => 'resumed'])->assertUnprocessable();
});

it('retains assigned plan snapshots when a plan is changed or retired', function () {
    $this->actingAs($this->operator)->postJson('/api/v1/platform/tenants/'.$this->company->public_id.'/access', $this->assignment)->assertOk();
    $this->plan->update(['is_active' => false, 'modules' => [], 'name' => 'Changed']);
    expect(app(TenantAccess::class)->moduleAllowed($this->company->fresh(), 'crm'))->toBeTrue();
    expect(app(TenantAccess::class)->state($this->company->fresh())['plan_name'])->toBe('Pilot');
});

it('applies module and permission blocks even to a company owner and protects company boundaries', function () {
    $url = '/api/v1/platform/tenants/'.$this->company->public_id.'/access';
    $this->actingAs($this->operator)->postJson($url, ['version' => 1, 'action' => 'permission', 'code' => 'crm.customers.view', 'enabled' => false, 'reason' => 'Feature disabled'])->assertOk();
    $this->actingAs($this->member)->getJson('/api/v1/crm/customers')->assertForbidden();
    $this->getJson('/api/v1/platform/tenants')->assertForbidden();
    $this->postJson($url, ['version' => 2, 'action' => 'access', 'status' => 'active', 'reason' => 'Bypass'])->assertForbidden();
    $this->actingAs($this->operator)->postJson($url, ['version' => 2, 'action' => 'module', 'code' => 'crm', 'mode' => 'off', 'reason' => 'Disabled'])->assertOk();
    expect(app(TenantAccess::class)->moduleAllowed($this->company->fresh(), 'crm'))->toBeFalse();
});

it('blocks scheduled licenses until the exact start and enforces plan capacity', function () {
    $start = now()->addDay()->startOfSecond();
    $this->actingAs($this->operator)->postJson('/api/v1/platform/tenants/'.$this->company->public_id.'/access', [...$this->assignment, 'starts_at' => $start->format('Y-m-d\TH:i:sP')])->assertOk()->assertJsonPath('data.access.state', 'scheduled');
    $access = app(TenantAccess::class);
    expect($access->state($this->company->fresh())['allowed'])->toBeFalse();
    $this->travelTo($start);
    expect($access->state($this->company->fresh())['allowed'])->toBeTrue();
    expect(fn () => $access->assertCapacity($this->company->fresh(), 'users'))->toThrow(HttpException::class);
});

it('disables inactive platform administrators including existing sessions', function () {
    $this->operator->update(['status' => 'suspended']);
    $this->actingAs($this->operator)->getJson('/api/v1/platform/overview')->assertForbidden();
});

it('prevents self activation of operator-blocked modules and preserves isolation', function () {
    $role = $this->member->roles()->first();
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('code', ['modules.manage', 'organization.update', 'finance.manage'])->pluck('id'));
    $module = Module::query()->where('code', 'crm')->firstOrFail();
    $this->actingAs($this->operator)->postJson('/api/v1/platform/tenants/'.$this->company->public_id.'/access', ['version' => 1, 'action' => 'module', 'code' => 'crm', 'mode' => 'off', 'reason' => 'Operator decision'])->assertOk();
    $this->actingAs($this->member)->putJson('/api/v1/modules/crm/activation', ['enabled' => true])->assertForbidden();
    $other = Tenant::factory()->create();
    $otherUser = crmUser($other);
    $this->actingAs($otherUser)->getJson('/api/v1/crm/customers')->assertOk();
    $this->actingAs($this->member)->getJson('/api/v1/crm/customers')->assertForbidden();
    expect(app(TenantAccess::class)->moduleAllowed($other, 'crm'))->toBeTrue();
});

it('validates assignment keys before querying UUID columns and protects foreign subscription IDs', function () {
    $url = '/api/v1/platform/tenants/'.$this->company->public_id.'/access';
    $this->actingAs($this->operator)->postJson($url, [...$this->assignment, 'request_key' => 'invalid'])->assertUnprocessable();
    $this->postJson($url, $this->assignment)->assertOk();
    $other = Tenant::factory()->create();
    $this->postJson('/api/v1/platform/tenants/'.$other->public_id.'/access', ['version' => 1, 'action' => 'subscription_status', 'subscription_id' => Subscription::withoutGlobalScopes()->first()->public_id, 'status' => 'cancelled', 'reason' => 'Wrong company'])->assertNotFound();
});

it('enforces company suspension and rejects a valid login to an expired company', function () {
    $this->member->update(['password' => 'StrongPassword!2026']);
    $this->actingAs($this->operator)->postJson('/api/v1/platform/tenants/'.$this->company->public_id.'/access', $this->assignment)->assertOk();
    $this->company->update(['status' => 'suspended']);
    $this->actingAs($this->member)->getJson('/api/v1/crm/customers')->assertForbidden()->assertJsonPath('access.state', 'suspended');
    $this->company->update(['status' => 'active']);
    $this->travelTo(Subscription::withoutGlobalScopes()->first()->ends_at);
    $this->postJson('/api/v1/auth/login', ['workspace' => $this->company->slug, 'email' => $this->member->email, 'password' => 'StrongPassword!2026'])->assertForbidden()->assertJsonPath('code', 'company_access_unavailable');
});

it('creates and retires versioned plans with valid currency and trial boundaries', function () {
    $this->seed(ReferenceDataSeeder::class);
    $payload = ['name' => 'Professional', 'code' => 'professional', 'modules' => ['crm', 'finance'], 'monthly_price' => '20.00', 'annual_price' => '200.00', 'currency_code' => 'EUR', 'trial_days' => 30, 'users_limit' => 5, 'branches_limit' => null];
    $this->actingAs($this->operator)->postJson('/api/v1/platform/plans', [...$payload, 'currency_code' => 'ZZZ'])->assertUnprocessable();
    $this->postJson('/api/v1/platform/plans', [...$payload, 'modules' => ['unknown']])->assertUnprocessable();
    $id = $this->postJson('/api/v1/platform/plans', $payload)->assertCreated()->json('data.public_id');
    $this->putJson('/api/v1/platform/plans/'.$id, ['version' => 1, 'is_active' => false])->assertOk()->assertJsonPath('data.version', 2);
    $this->putJson('/api/v1/platform/plans/'.$id, ['version' => 1, 'name' => 'Old screen'])->assertConflict();
    $this->postJson('/api/v1/platform/tenants/'.$this->company->public_id.'/access', [...$this->assignment, 'plan_id' => $id])->assertUnprocessable();
    $this->getJson('/api/v1/platform/catalog')->assertOk()->assertJsonStructure(['data' => ['modules', 'permissions', 'currencies']]);
    $this->getJson('/api/v1/platform/overview')->assertOk();
    $this->getJson('/api/v1/platform/activity')->assertOk()->assertJsonPath('total', 2);
});

it('enforces user and branch limits through the actual creation endpoints', function () {
    $this->member->roles()->first()->permissions()->syncWithoutDetaching(Permission::query()->whereIn('code', ['users.view', 'users.create', 'branches.view', 'branches.create'])->pluck('id'));
    $this->actingAs($this->operator)->postJson('/api/v1/platform/tenants/'.$this->company->public_id.'/access', $this->assignment)->assertOk();
    $this->actingAs($this->member)->postJson('/api/v1/users', ['name' => 'Extra', 'email' => 'extra@example.test', 'password' => 'StrongPassword!2026', 'role_ids' => []])->assertUnprocessable();
    $this->postJson('/api/v1/branches', ['name' => 'First', 'code' => 'first'])->assertCreated();
    $this->postJson('/api/v1/branches', ['name' => 'Second', 'code' => 'second'])->assertUnprocessable();
    expect(User::withoutGlobalScopes()->where('tenant_id', $this->company->id)->count())->toBe(1);
});

it('rolls back onboarding when a selected module was blocked by the operator', function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->member->roles()->first()->permissions()->syncWithoutDetaching(Permission::query()->whereIn('code', ['modules.manage', 'organization.update', 'finance.manage'])->pluck('id'));
    Organization::withoutGlobalScopes()->create(['tenant_id' => $this->company->id, 'public_id' => (string) Str::uuid(), 'legal_name' => 'Original', 'display_name' => 'Original', 'email' => 'original@example.test']);
    $this->actingAs($this->operator)->postJson('/api/v1/platform/tenants/'.$this->company->public_id.'/access', ['version' => 1, 'action' => 'module', 'code' => 'crm', 'mode' => 'off', 'reason' => 'Disabled'])->assertOk();
    $profile = ['legal_name' => 'Changed', 'display_name' => 'Changed', 'email' => 'pilot@example.test', 'phone' => '000', 'address' => 'Test', 'country_id' => Country::query()->first()->id, 'currency_id' => Currency::query()->where('code', 'EUR')->first()->id, 'locale' => 'de', 'timezone' => 'Europe/Berlin', 'modules' => ['crm']];
    $this->actingAs($this->member)->putJson('/api/v1/onboarding', $profile)->assertForbidden();
    $this->assertDatabaseHas('organizations', ['tenant_id' => $this->company->id, 'display_name' => 'Original']);
});
