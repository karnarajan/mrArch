<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A company's own prices for materials, labour and equipment (defaults live in config/rate_analysis.php).
        Schema::create('resource_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('resource_key', 40);
            $table->decimal('rate', 14, 2);
            $table->timestamps();
            $table->unique(['organisation_id', 'resource_key']);
        });

        Schema::table('boq_items', function (Blueprint $table) {
            // null = pick automatically; 'none' = do not estimate; otherwise a template key.
            $table->string('analysis_key', 40)->nullable()->after('rate');
        });
    }

    public function down(): void
    {
        Schema::table('boq_items', fn (Blueprint $table) => $table->dropColumn('analysis_key'));
        Schema::dropIfExists('resource_rates');
    }
};
