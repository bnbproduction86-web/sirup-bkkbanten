<?php

namespace Tests\Feature;

use App\Models\FiscalYear;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class RkaImportAndBudgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function loginAsSuperadmin(int $year = 2027): string
    {
        $fy = FiscalYear::where('year', $year)->firstOrFail();
        $res = $this->postJson('/api/auth/login', [
            'username' => 'superadmin',
            'password' => 'Password123!',
            'fiscal_year_id' => $fy->id,
        ])->assertOk();

        return $res->json('token');
    }

    public function test_real_data_mentah_2027_excel_import_validates_totals_and_prevents_duplicates(): void
    {
        $sourceExcel = base_path('../data_mentah_2027.xlsx');
        $this->assertFileExists($sourceExcel);

        $tmpCopy = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_data_mentah_2027.xlsx';
        copy($sourceExcel, $tmpCopy);

        $token = $this->loginAsSuperadmin(2027);

        // 1. Preview real Excel
        $upload = new UploadedFile(
            $tmpCopy,
            'data_mentah_2027.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $previewRes = $this->withToken($token)
            ->postJson('/api/rka-imports/preview', ['file' => $upload])
            ->assertOk();

        $previewRes->assertJsonPath('header_valid', true)
            ->assertJsonPath('import.sheet_name', 'm_item02405004159502')
            ->assertJsonPath('import.total_rows', 316)
            ->assertJsonPath('import.valid_rows', 316)
            ->assertJsonPath('import.invalid_rows', 0)
            ->assertJsonPath('import.duplicate_rows', 0);

        $this->assertEquals(14026713000.0, (float) $previewRes->json('import.total_amount'));

        $importId = $previewRes->json('import.id');

        // 2. Commit import to MySQL
        $commitRes = $this->withToken($token)
            ->postJson("/api/rka-imports/{$importId}/commit")
            ->assertOk();

        $commitRes->assertJsonPath('import.status', 'completed');
        $this->assertDatabaseCount('rka_items', 316);
        $this->assertDatabaseCount('budget_accounts', 272);

        // 3. Verify total pagu calculation on Data Anggaran API
        $budgetRes = $this->withToken($token)
            ->getJson('/api/budget-accounts')
            ->assertOk();

        $this->assertEquals(14026713000.0, (float) $budgetRes->json('summary.total_pagu'));
        $this->assertEquals(272, (int) $budgetRes->json('summary.total_rows'));

        // 3b. Verify hierarchical budget endpoint returns multi-level tree without double-counting
        $hierRes = $this->withToken($token)
            ->getJson('/api/budget-accounts/hierarchy')
            ->assertOk()
            ->assertJsonStructure(['tree', 'summary', 'filters']);

        $tree = $hierRes->json('tree');
        $this->assertCount(2, $tree); // DZ and WA
        $rootSum = array_sum(array_column($tree, 'pagu_amount'));
        $this->assertEquals(14026713000.0, (float) $rootSum);
        $this->assertEquals('program', $tree[0]['level']);
        $this->assertEquals('kegiatan', $tree[0]['children'][0]['level']);

        // 3c. Verify header packaging_mode toggle (per_item <-> merge_header)
        $firstKelompok = $tree[0]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0];
        $this->assertTrue($firstKelompok['can_merge']);
        $this->assertEquals('per_item', $firstKelompok['packaging_mode']);
        $itemIds = $firstKelompok['direct_item_ids'];
        $this->assertGreaterThanOrEqual(2, count($itemIds));

        $this->withToken($token)
            ->postJson('/api/budget-accounts/packaging-mode', [
                'budget_account_ids' => $itemIds,
                'packaging_mode' => 'merge_header',
            ])
            ->assertOk()
            ->assertJsonPath('packaging_mode', 'merge_header');

        $hierAfter = $this->withToken($token)
            ->getJson('/api/budget-accounts/hierarchy')
            ->assertOk()
            ->json('tree');
        $kelompokAfter = $hierAfter[0]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0];
        $this->assertEquals('merge_header', $kelompokAfter['packaging_mode']);

        // 3d. Verify subkomponen-level merge option (merge_subcomponent)
        $subkomponenNode = $hierAfter[0]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0];
        $this->assertEquals('subkomponen', $subkomponenNode['level']);
        $this->assertTrue($subkomponenNode['can_merge']);
        $this->assertEquals('merge_subcomponent', $subkomponenNode['merge_target_mode']);
        $subkItemIds = $subkomponenNode['direct_item_ids'];
        $this->assertGreaterThanOrEqual(3, count($subkItemIds));

        $this->withToken($token)
            ->postJson('/api/budget-accounts/packaging-mode', [
                'budget_account_ids' => $subkItemIds,
                'packaging_mode' => 'merge_subcomponent',
            ])
            ->assertOk()
            ->assertJsonPath('packaging_mode', 'merge_subcomponent');

        $hierSubkAfter = $this->withToken($token)
            ->getJson('/api/budget-accounts/hierarchy')
            ->assertOk()
            ->json('tree');
        $subkAfterNode = $hierSubkAfter[0]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0];
        $this->assertEquals('merge_subcomponent', $subkAfterNode['packaging_mode']);

        // 4. Duplicate detection when importing the same file again
        $tmpCopy2 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_data_mentah_2027_dup.xlsx';
        copy($sourceExcel, $tmpCopy2);
        $upload2 = new UploadedFile(
            $tmpCopy2,
            'data_mentah_2027.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $dupPreview = $this->withToken($token)
            ->postJson('/api/rka-imports/preview', ['file' => $upload2])
            ->assertOk();

        $dupPreview->assertJsonPath('import.duplicate_rows', 316)
            ->assertJsonPath('import.valid_rows', 0);

        // 5. Export Data Anggaran & Download import result Excel
        $this->withToken($token)->get('/api/budget-accounts/export')->assertOk();
        $this->withToken($token)->get("/api/rka-imports/{$importId}/download")->assertOk();

        // 6. Rollback import cleanly when not yet allocated to RUP
        $this->withToken($token)
            ->postJson("/api/rka-imports/{$importId}/rollback", ['reason' => 'Uji rollback'])
            ->assertOk()
            ->assertJsonPath('import.status', 'rolled_back');

        $this->assertDatabaseCount('rka_items', 0);
        $this->assertDatabaseCount('budget_accounts', 0);
    }

    public function test_invalid_excel_header_is_rejected(): void
    {
        $token = $this->loginAsSuperadmin(2027);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['kolom_salah_1', 'kolom_salah_2', 'jmlang'],
            ['2027', '415950', '1000000'],
        ]);

        $badPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bad_headers.xlsx';
        (new Xlsx($spreadsheet))->save($badPath);

        $file = new UploadedFile(
            $badPath,
            'bad_headers.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->withToken($token)
            ->postJson('/api/rka-imports/preview', ['file' => $file])
            ->assertStatus(422)
            ->assertJsonPath('header_valid', false);
    }
}
