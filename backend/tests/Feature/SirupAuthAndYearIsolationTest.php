<?php

namespace Tests\Feature;

use App\Models\FiscalYear;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SirupAuthAndYearIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_login_succeeds_with_valid_credentials_and_fiscal_year_access(): void
    {
        $fy2027 = FiscalYear::where('year', 2027)->firstOrFail();

        $response = $this->postJson('/api/auth/login', [
            'username' => 'timkerja',
            'password' => 'Password123!',
            'fiscal_year_id' => $fy2027->id,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'active_fiscal_year', 'user'])
            ->assertJsonPath('active_fiscal_year.year', 2027)
            ->assertJsonPath('user.username', 'timkerja');
    }

    public function test_login_fails_with_invalid_password_and_writes_audit_log(): void
    {
        $fy2027 = FiscalYear::where('year', 2027)->firstOrFail();

        $response = $this->postJson('/api/auth/login', [
            'username' => 'timkerja',
            'password' => 'SalahPassword!',
            'fiscal_year_id' => $fy2027->id,
        ]);

        $response->assertStatus(401);
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'auth',
            'action' => 'login_failed',
        ]);
    }

    public function test_login_blocked_if_user_lacks_fiscal_year_access_and_header_tampering_blocked(): void
    {
        $fy2026 = FiscalYear::where('year', 2026)->firstOrFail();
        $fy2027 = FiscalYear::where('year', 2027)->firstOrFail();

        $user = User::create([
            'name' => 'Operator 2027 Only',
            'username' => 'op2027',
            'email' => 'op2027@bkkbanten.go.id',
            'is_active' => true,
            'password' => 'Password123!',
        ]);
        $user->assignRole('Tim Kerja');
        $user->fiscalYears()->attach($fy2027->id);

        // Attempt login to 2026 without access -> 403
        $this->postJson('/api/auth/login', [
            'username' => 'op2027',
            'password' => 'Password123!',
            'fiscal_year_id' => $fy2026->id,
        ])->assertStatus(403);

        // Login to 2027 succeeds
        $loginRes = $this->postJson('/api/auth/login', [
            'username' => 'op2027',
            'password' => 'Password123!',
            'fiscal_year_id' => $fy2027->id,
        ])->assertOk();

        $token = $loginRes->json('token');

        // Tampering X-Fiscal-Year-Id header to 2026 is rejected on backend
        $this->withToken($token)
            ->withHeader('X-Fiscal-Year-Id', (string) $fy2026->id)
            ->getJson('/api/dashboard')
            ->assertStatus(403);
    }

    public function test_role_restrictions_prevent_tim_kerja_from_admin_or_ppk_actions(): void
    {
        $fy2027 = FiscalYear::where('year', 2027)->firstOrFail();

        $login = $this->postJson('/api/auth/login', [
            'username' => 'timkerja',
            'password' => 'Password123!',
            'fiscal_year_id' => $fy2027->id,
        ])->assertOk();

        $token = $login->json('token');

        $this->withToken($token)->getJson('/api/users')->assertStatus(403);
        $this->withToken($token)->getJson('/api/fiscal-years')->assertStatus(403);
        $this->withToken($token)->getJson('/api/rka-imports')->assertStatus(403);
    }
}
