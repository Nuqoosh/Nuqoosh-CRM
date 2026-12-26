<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfessionalCrmSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function authenticateUser(User $user): void
    {
        Sanctum::actingAs($user);
        Auth::guard('api')->setUser($user);
    }

    public function test_company_list_is_available_before_active_company_selection(): void
    {
        [$user, $company] = $this->makeEmployeeWithCompany(activeCompany: false);

        $this->authenticateUser($user);

        $this->getJson('/api/companies')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.companies.0.id', $company->id)
            ->assertJsonPath('data.active_company_id', null);
    }

    public function test_user_cannot_select_an_unassigned_company(): void
    {
        [$user] = $this->makeEmployeeWithCompany(activeCompany: false);

        $otherCompany = Company::create([
            'name' => 'Other Company',
            'is_active' => true,
        ]);

        $this->authenticateUser($user);

        $this->postJson('/api/companies/select', [
            'company_id' => $otherCompany->id,
        ])->assertForbidden();
    }

    public function test_cross_company_client_is_never_visible_by_changing_the_url_id(): void
    {
        [$user] = $this->makeEmployeeWithCompany(activeCompany: true);

        // Give this test user permission to access the clients endpoints.
        // The test can then verify company-level data isolation.
        $user->givePermissionTo('clients.view');

        $otherCompany = Company::create([
            'name' => 'Restricted Company',
            'is_active' => true,
        ]);

        $restrictedClient = Client::create([
            'company_id' => $otherCompany->id,
            'name' => 'Restricted Client',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->authenticateUser($user);

        $this->getJson("/api/clients/{$restrictedClient->id}")
            ->assertNotFound();

        $this->getJson('/api/clients')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Restricted Client']);
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('StrongPassword123!'),
            'is_active' => false,
        ]);

        $user->assignRole('employee');

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'StrongPassword123!',
        ])->assertForbidden();
    }

    /** @return array{0: User, 1: Company} */
    private function makeEmployeeWithCompany(bool $activeCompany): array
    {
        $company = Company::create([
            'name' => fake()->unique()->company(),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'is_active' => true,
            'active_company_id' => $activeCompany ? $company->id : null,
        ]);

        $user->companies()->attach($company->id, [
            'role' => 'employee',
        ]);

        $user->assignRole('employee');

        return [$user, $company];
    }
}
