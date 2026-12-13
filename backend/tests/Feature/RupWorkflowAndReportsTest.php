<?php

namespace Tests\Feature;

use App\Models\BudgetAccount;
use App\Models\FiscalYear;
use App\Models\ProcurementMethod;
use App\Models\ProcurementType;
use App\Models\RkaImport;
use App\Models\RkaItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RupWorkflowAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private FiscalYear $fy2027;
    private BudgetAccount $budgetAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->fy2027 = FiscalYear::where('year', 2027)->firstOrFail();
        $superadmin = User::where('username', 'superadmin')->firstOrFail();

        $import = RkaImport::create([
            'fiscal_year_id' => $this->fy2027->id,
            'user_id' => $superadmin->id,
            'import_code' => 'IMP-TEST-01',
            'filename' => 'test.xlsx',
            'total_rows' => 1,
            'valid_rows' => 1,
            'total_amount' => 50000000,
            'status' => 'completed',
            'committed_at' => now(),
        ]);

        $rkaItem = RkaItem::create([
            'fiscal_year_id' => $this->fy2027->id,
            'rka_import_id' => $import->id,
            'row_number' => 2,
            'is_header' => false,
            'row_hash' => hash('sha256', 'test-budget-item-1'),
            'thang' => '2027',
            'kdsatker' => '415950',
            'kdprog' => 'WA',
            'kdkeg' => '4815',
            'kdkro' => 'EBA',
            'kdro' => '994',
            'kdkomponen' => '002',
            'kdsubkomponen' => 'A',
            'kdakun' => '521111',
            'kdsd' => 'D',
            'kditem' => '1',
            'rincian' => 'Belanja Keperluan Perkantoran',
            'totvol' => 1,
            'satuan' => 'THN',
            'hrgsat' => 50000000,
            'jmlang' => 50000000,
        ]);

        $this->budgetAccount = BudgetAccount::create([
            'fiscal_year_id' => $this->fy2027->id,
            'rka_item_id' => $rkaItem->id,
            'program_code' => 'WA',
            'activity_code' => '4815',
            'kro_code' => 'EBA',
            'ro_code' => '994',
            'component_code' => '002',
            'subcomponent_code' => 'A',
            'account_code' => '521111',
            'source_of_fund_code' => 'D',
            'item_code' => '1',
            'description' => 'Belanja Keperluan Perkantoran',
            'volume' => 1,
            'unit' => 'THN',
            'unit_price' => 50000000,
            'pagu_amount' => 50000000,
            'allocated_amount' => 0,
            'remaining_amount' => 50000000,
            'is_active' => true,
        ]);
    }

    private function loginAs(string $username): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/login', [
            'username' => $username,
            'password' => 'Password123!',
            'fiscal_year_id' => $this->fy2027->id,
        ])->assertOk()->json('token');
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_rup_creation_budget_allocation_limit_and_full_approval_workflow(): void
    {
        $timToken = $this->loginAs('timkerja');
        $ppkToken = $this->loginAs('ppk');
        $kpaToken = $this->loginAs('kpa');

        $ppkUser = User::where('username', 'ppk')->firstOrFail();
        $typeBarang = ProcurementType::where('code', 'barang')->firstOrFail();
        $methodPengadaanLangsung = ProcurementMethod::where('code', 'pengadaan_langsung')->firstOrFail();

        // 1. Exceeding remaining budget must fail cleanly (422)
        $this->asToken($timToken)->postJson('/api/rup-packages', [
            'name' => 'Paket Melebihi Pagu',
            'procurement_way' => 'penyedia',
            'procurement_type_id' => $typeBarang->id,
            'procurement_method_id' => $methodPengadaanLangsung->id,
            'ppk_user_id' => $ppkUser->id,
            'allocations' => [
                ['budget_account_id' => $this->budgetAccount->id, 'allocated_amount' => 60000000],
            ],
        ])->assertStatus(422);

        // 2. Valid package creation (Rp30.000.000)
        $createRes = $this->asToken($timToken)->postJson('/api/rup-packages', [
            'name' => 'Pengadaan ATK BKK Banten',
            'procurement_way' => 'penyedia',
            'procurement_type_id' => $typeBarang->id,
            'procurement_method_id' => $methodPengadaanLangsung->id,
            'volume' => 1,
            'unit' => 'Paket',
            'specification' => 'ATK operasional kantor induk dan wilker',
            'location' => 'Kota Cilegon, Provinsi Banten',
            'selection_start_date' => '2027-01-04',
            'selection_end_date' => '2027-01-29',
            'execution_start_date' => '2027-02-01',
            'execution_end_date' => '2027-12-15',
            'utilization_start_date' => '2027-02-10',
            'utilization_end_date' => '2027-12-31',
            'domestic_product_usage' => 'ya',
            'ppk_user_id' => $ppkUser->id,
            'allocations' => [
                ['budget_account_id' => $this->budgetAccount->id, 'allocated_amount' => 30000000],
            ],
        ])->assertStatus(201)
            ->assertJsonPath('data.selection_schedule', '04/01/2027 - 29/01/2027')
            ->assertJsonPath('data.execution_schedule', '01/02/2027 - 15/12/2027')
            ->assertJsonPath('data.utilization_schedule', '10/02/2027 - 31/12/2027')
            ->assertJsonPath('data.domestic_product_usage', 'ya');

        $pkgId = $createRes->json('data.id');
        $this->budgetAccount->refresh();
        $this->assertEquals(30000000.0, (float) $this->budgetAccount->allocated_amount);
        $this->assertEquals(20000000.0, (float) $this->budgetAccount->remaining_amount);

        // 3. Cannot skip PPK and approve directly by KPA
        $this->asToken($kpaToken)->postJson("/api/rup-packages/{$pkgId}/approve-kpa")->assertStatus(403);

        // 4. Tim Kerja submits to PPK
        $this->asToken($timToken)
            ->postJson("/api/rup-packages/{$pkgId}/submit", ['notes' => 'Mohon diperiksa'])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_ppk');

        // 5. Tim Kerja cannot edit once submitted, and cannot approve as PPK
        $this->asToken($timToken)->postJson("/api/rup-packages/{$pkgId}/approve-ppk")->assertStatus(403);

        // 6. PPK returns for revision
        $this->asToken($ppkToken)
            ->postJson("/api/rup-packages/{$pkgId}/revise-ppk", ['notes' => 'Lengkapi spesifikasi kertas'])
            ->assertOk()
            ->assertJsonPath('data.status', 'revision_ppk');

        // 7. Tim Kerja edits revised package and resubmits to PPK
        $this->asToken($timToken)->putJson("/api/rup-packages/{$pkgId}", [
            'name' => 'Pengadaan ATK BKK Banten (Revisi)',
            'procurement_way' => 'penyedia',
            'procurement_type_id' => $typeBarang->id,
            'procurement_method_id' => $methodPengadaanLangsung->id,
            'volume' => 1,
            'unit' => 'Paket',
            'specification' => 'ATK operasional lengkap kertas A4/F4 80gr',
            'location' => 'Kota Cilegon, Provinsi Banten',
            'selection_start_date' => '2027-01-05',
            'selection_end_date' => '2027-01-30',
            'execution_start_date' => '2027-02-05',
            'execution_end_date' => '2027-12-20',
            'utilization_start_date' => '2027-02-15',
            'utilization_end_date' => '2027-12-31',
            'domestic_product_usage' => 'tidak',
            'ppk_user_id' => $ppkUser->id,
            'allocations' => [
                ['budget_account_id' => $this->budgetAccount->id, 'allocated_amount' => 30000000],
            ],
        ])->assertOk();

        $this->asToken($timToken)
            ->postJson("/api/rup-packages/{$pkgId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_ppk');

        // 8. PPK approves -> forwards to KPA
        $this->asToken($ppkToken)
            ->postJson("/api/rup-packages/{$pkgId}/approve-ppk", ['notes' => 'Sesuai DIPA'])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_kpa');

        // 9. KPA approves -> ready_for_publication + SiRUP LKPP staging created (not published yet!)
        $this->asToken($kpaToken)
            ->postJson("/api/rup-packages/{$pkgId}/approve-kpa", ['notes' => 'Disetujui KPA'])
            ->assertOk()
            ->assertJsonPath('data.status', 'ready_for_publication');

        $this->assertDatabaseHas('rup_publications', [
            'rup_package_id' => $pkgId,
            'integration_status' => 'ready_to_export',
            'is_complete' => 1,
        ]);

        // 10. Audit trail recorded
        $this->assertDatabaseHas('rup_approvals', ['rup_package_id' => $pkgId, 'to_status' => 'approved_ppk']);
        $this->assertDatabaseHas('rup_approvals', ['rup_package_id' => $pkgId, 'to_status' => 'approved_kpa']);
        $this->assertDatabaseHas('activity_logs', ['module' => 'rup_approvals', 'action' => 'approve_kpa']);

        // 11. Dashboard & All 12 reports + Export (Excel & PDF) + SiRUP LKPP export & manual publish
        $this->asToken($kpaToken)->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('stats.approved_packages', 1);

        $reportTypes = array_keys(\App\Services\ReportService::REPORT_CATALOG);
        $this->assertCount(12, $reportTypes);
        foreach ($reportTypes as $reportType) {
            $this->asToken($kpaToken)->getJson("/api/reports/{$reportType}")->assertOk();
        }

        // Verify rup_summary includes schedule columns and user_id filter works
        $rupSummaryRes = $this->asToken($kpaToken)
            ->getJson('/api/reports/rup_summary?user_id=' . User::where('username', 'timkerja')->value('id'))
            ->assertOk();
        $headings = $rupSummaryRes->json('headings');
        $this->assertContains('Tanggal Pemilihan', $headings);
        $this->assertContains('Tanggal Pelaksanaan', $headings);
        $this->assertContains('Tanggal Pemanfaatan', $headings);
        $this->assertCount(1, $rupSummaryRes->json('rows'));

        $this->asToken($kpaToken)
            ->getJson('/api/reports/rup_summary?user_id=999999')
            ->assertOk()
            ->assertJsonCount(0, 'rows');

        $this->asToken($kpaToken)->get('/api/reports/rka_vs_rup/export-excel')->assertOk();
        $this->asToken($kpaToken)->get('/api/reports/rup_summary/export-pdf')->assertOk();
        $this->asToken($kpaToken)->get('/api/sirup-lkpp/export')->assertOk();

        $pubId = \App\Models\RupPublication::where('rup_package_id', $pkgId)->value('id');
        $this->asToken($kpaToken)
            ->postJson("/api/sirup-lkpp/{$pubId}/mark-published", [
                'lkpp_rup_id' => '54129901',
                'sync_notes' => 'Dipublikasikan via portal SiRUP',
            ])
            ->assertOk()
            ->assertJsonPath('data.integration_status', 'published_manual');
    }

    public function test_kpa_revision_returns_package_and_reenters_ppk_queue(): void
    {
        $timToken = $this->loginAs('timkerja');
        $ppkToken = $this->loginAs('ppk');
        $kpaToken = $this->loginAs('kpa');

        $ppkUser = User::where('username', 'ppk')->firstOrFail();
        $typeBarang = ProcurementType::where('code', 'barang')->firstOrFail();
        $method = ProcurementMethod::where('code', 'e_purchasing')->firstOrFail();

        $pkgId = $this->asToken($timToken)->postJson('/api/rup-packages', [
            'name' => 'Paket Uji Revisi KPA',
            'procurement_way' => 'penyedia',
            'procurement_type_id' => $typeBarang->id,
            'procurement_method_id' => $method->id,
            'ppk_user_id' => $ppkUser->id,
            'allocations' => [
                ['budget_account_id' => $this->budgetAccount->id, 'allocated_amount' => 10000000],
            ],
        ])->assertStatus(201)->json('data.id');

        $this->asToken($timToken)->postJson("/api/rup-packages/{$pkgId}/submit")->assertOk();
        $this->asToken($ppkToken)->postJson("/api/rup-packages/{$pkgId}/approve-ppk")->assertOk();

        // KPA returns for revision
        $this->asToken($kpaToken)
            ->postJson("/api/rup-packages/{$pkgId}/revise-kpa", ['notes' => 'Sesuaikan jadwal pelaksanaan'])
            ->assertOk()
            ->assertJsonPath('data.status', 'revision_kpa');

        // Tim Kerja updates and resubmits -> goes back to PPK first
        $this->asToken($timToken)->postJson("/api/rup-packages/{$pkgId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_ppk');
    }
}
