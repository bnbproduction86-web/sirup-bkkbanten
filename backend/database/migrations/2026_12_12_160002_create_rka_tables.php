<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rka_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('import_code', 40)->unique();
            $table->string('filename', 255);
            $table->string('stored_path', 255)->nullable();
            $table->string('sheet_name', 120)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->char('file_hash', 64)->nullable()->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->string('status', 30)->default('preview')->index(); // preview, completed, failed, rolled_back
            $table->json('validation_summary')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->foreignId('rolled_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['fiscal_year_id', 'status']);
        });

        Schema::create('rka_import_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rka_import_id')->constrained('rka_imports')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->char('row_hash', 64)->nullable()->index();
            $table->string('status', 20)->index(); // valid, invalid, duplicate
            $table->json('error_messages')->nullable();
            $table->json('raw_data')->nullable();
            $table->timestamps();

            $table->index(['rka_import_id', 'status']);
        });

        Schema::create('rka_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $table->foreignId('rka_import_id')->constrained('rka_imports')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->boolean('is_header')->default(false)->index();
            $table->char('row_hash', 64);

            // 44 original Excel columns preserved verbatim
            $table->string('thang', 10)->index();
            $table->string('kdsatker', 20)->index();
            $table->string('kdkl', 10)->nullable();
            $table->string('kdes', 10)->nullable();
            $table->string('kdprog', 20)->index();
            $table->string('kdkeg', 20)->index();
            $table->string('kdkro', 20)->index();
            $table->string('kdro', 20)->index();
            $table->string('kdkomponen', 20)->index();
            $table->string('kdsubkomponen', 20)->nullable()->index();
            $table->string('kdakun', 20)->index();
            $table->string('kdsd', 10)->nullable()->index();
            $table->string('header1', 20)->nullable();
            $table->string('header2', 20)->nullable();
            $table->string('header3', 20)->nullable();
            $table->string('header4', 20)->nullable();
            $table->string('header5', 20)->nullable();
            $table->string('header6', 20)->nullable();
            $table->string('kditem', 20)->nullable();
            $table->text('rincian');
            $table->decimal('vol1', 18, 2)->default(0);
            $table->string('sat1', 30)->nullable();
            $table->decimal('vol2', 18, 2)->default(0);
            $table->string('sat2', 30)->nullable();
            $table->decimal('vol3', 18, 2)->default(0);
            $table->string('sat3', 30)->nullable();
            $table->decimal('vol4', 18, 2)->default(0);
            $table->string('sat4', 30)->nullable();
            $table->decimal('totvol', 18, 2)->default(0);
            $table->string('satuan', 30)->nullable();
            $table->decimal('hrgsat', 18, 2)->default(0);
            $table->decimal('jmlang', 18, 2)->default(0);
            $table->decimal('pok1', 18, 2)->default(0);
            $table->decimal('pok2', 18, 2)->default(0);
            $table->decimal('pok3', 18, 2)->default(0);
            $table->decimal('pok4', 18, 2)->default(0);
            $table->decimal('pok5', 18, 2)->default(0);
            $table->decimal('pok6', 18, 2)->default(0);
            $table->decimal('pok7', 18, 2)->default(0);
            $table->decimal('pok8', 18, 2)->default(0);
            $table->decimal('pok9', 18, 2)->default(0);
            $table->decimal('pok10', 18, 2)->default(0);
            $table->decimal('pok11', 18, 2)->default(0);
            $table->decimal('pok12', 18, 2)->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['fiscal_year_id', 'row_hash'], 'uq_rka_fy_row_hash');
            $table->index(['fiscal_year_id', 'kdprog', 'kdkeg', 'kdakun'], 'idx_rka_fy_codes');
        });

        Schema::create('budget_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $table->foreignId('rka_item_id')->unique()->constrained('rka_items')->cascadeOnDelete();
            $table->string('program_code', 20)->index();
            $table->string('activity_code', 20)->index();
            $table->string('kro_code', 20)->index();
            $table->string('ro_code', 20)->index();
            $table->string('component_code', 20)->index();
            $table->string('subcomponent_code', 20)->nullable()->index();
            $table->string('account_code', 20)->index();
            $table->string('source_of_fund_code', 10)->nullable()->index();
            $table->string('item_code', 20)->nullable();
            $table->text('description');
            $table->decimal('volume', 18, 2)->default(0);
            $table->string('unit', 30)->nullable();
            $table->decimal('unit_price', 18, 2)->default(0);
            $table->decimal('pagu_amount', 18, 2)->default(0);
            $table->decimal('allocated_amount', 18, 2)->default(0);
            $table->decimal('remaining_amount', 18, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['fiscal_year_id', 'program_code', 'activity_code', 'account_code'], 'idx_ba_fy_codes');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_accounts');
        Schema::dropIfExists('rka_items');
        Schema::dropIfExists('rka_import_details');
        Schema::dropIfExists('rka_imports');
    }
};
