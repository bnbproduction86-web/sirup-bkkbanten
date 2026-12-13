<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rup_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $table->string('package_code', 50);
            $table->string('name', 255);
            $table->string('program_code', 20)->index();
            $table->string('activity_code', 20)->index();
            $table->string('kro_code', 20)->nullable();
            $table->string('ro_code', 20)->nullable();
            $table->string('component_code', 20)->nullable();
            $table->string('subcomponent_code', 20)->nullable();
            $table->string('account_code', 20)->index();
            $table->string('source_of_fund', 50)->nullable();

            $table->string('procurement_way', 20)->index(); // penyedia, swakelola
            $table->foreignId('procurement_type_id')->constrained('procurement_types')->restrictOnDelete();
            $table->foreignId('procurement_method_id')->constrained('procurement_methods')->restrictOnDelete();
            $table->foreignId('self_managed_type_id')->nullable()->constrained('self_managed_types')->nullOnDelete();

            $table->decimal('total_pagu', 18, 2)->default(0);
            $table->decimal('volume', 18, 2)->default(1);
            $table->string('unit', 50)->nullable();
            $table->text('specification')->nullable();
            $table->string('location', 255)->nullable();
            $table->string('selection_schedule', 100)->nullable();
            $table->string('execution_schedule', 100)->nullable();

            $table->foreignId('ppk_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('kpa_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('status', 35)->default('draft')->index();
            // draft, submitted_to_ppk, revision_ppk, approved_ppk, submitted_to_kpa, revision_kpa, approved_kpa, ready_for_publication
            $table->text('notes')->nullable();
            $table->text('revision_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_ppk_at')->nullable();
            $table->timestamp('approved_kpa_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['fiscal_year_id', 'package_code'], 'uq_rup_fy_code');
            $table->index(['fiscal_year_id', 'status']);
            $table->index(['fiscal_year_id', 'ppk_user_id']);
        });

        Schema::create('rup_package_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rup_package_id')->constrained('rup_packages')->cascadeOnDelete();
            $table->foreignId('budget_account_id')->constrained('budget_accounts')->restrictOnDelete();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $table->decimal('allocated_amount', 18, 2);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['rup_package_id', 'budget_account_id'], 'uq_pkg_budget_account');
            $table->index(['fiscal_year_id', 'budget_account_id']);
        });

        Schema::create('rup_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rup_package_id')->constrained('rup_packages')->cascadeOnDelete();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role_name', 50);
            $table->string('action', 30); // submit, approve, reject_revision, resubmit
            $table->string('from_status', 35);
            $table->string('to_status', 35);
            $table->text('notes')->nullable();
            $table->timestamp('acted_at');
            $table->timestamps();

            $table->index(['rup_package_id', 'acted_at']);
        });

        Schema::create('rup_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rup_package_id')->constrained('rup_packages')->cascadeOnDelete();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('change_type', 40);
            $table->json('snapshot_before')->nullable();
            $table->json('snapshot_after')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['rup_package_id', 'version']);
        });

        Schema::create('rup_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rup_package_id')->unique()->constrained('rup_packages')->cascadeOnDelete();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $table->string('batch_code', 50)->nullable()->index();
            $table->string('lkpp_rup_id', 80)->nullable()->index();
            $table->string('integration_status', 30)->default('not_synced')->index();
            // not_synced, ready_to_export, exported, published_manual, sync_failed
            $table->boolean('is_complete')->default(false);
            $table->json('validation_errors')->nullable();
            $table->json('mapped_payload')->nullable();
            $table->foreignId('exported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('exported_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->text('sync_notes')->nullable();
            $table->timestamps();

            $table->index(['fiscal_year_id', 'integration_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rup_publications');
        Schema::dropIfExists('rup_histories');
        Schema::dropIfExists('rup_approvals');
        Schema::dropIfExists('rup_package_budgets');
        Schema::dropIfExists('rup_packages');
    }
};
