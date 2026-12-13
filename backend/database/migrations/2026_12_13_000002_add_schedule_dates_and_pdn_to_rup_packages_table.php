<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rup_packages', function (Blueprint $table) {
            $table->date('selection_start_date')->nullable()->after('selection_schedule');
            $table->date('selection_end_date')->nullable()->after('selection_start_date');
            $table->date('execution_start_date')->nullable()->after('execution_schedule');
            $table->date('execution_end_date')->nullable()->after('execution_start_date');
            $table->string('utilization_schedule', 100)->nullable()->after('execution_end_date');
            $table->date('utilization_start_date')->nullable()->after('utilization_schedule');
            $table->date('utilization_end_date')->nullable()->after('utilization_start_date');
            $table->string('domestic_product_usage', 20)->default('ya')->after('utilization_end_date');
        });
    }

    public function down(): void
    {
        Schema::table('rup_packages', function (Blueprint $table) {
            $table->dropColumn([
                'selection_start_date',
                'selection_end_date',
                'execution_start_date',
                'execution_end_date',
                'utilization_schedule',
                'utilization_start_date',
                'utilization_end_date',
                'domestic_product_usage',
            ]);
        });
    }
};
