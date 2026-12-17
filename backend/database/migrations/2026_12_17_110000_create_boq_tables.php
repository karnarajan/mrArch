<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('item_no', 40)->nullable();
            $table->string('section')->nullable();
            $table->text('description');
            $table->string('unit', 20);
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('rate', 15, 2)->default(0);
            $table->timestamps();
            $table->index(['project_id', 'sort_order']);
        });

        // Quantity of a BOQ item done on a day, entered with the daily report.
        Schema::create('daily_report_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('daily_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('boq_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['daily_report_id', 'boq_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_report_progress');
        Schema::dropIfExists('boq_items');
    }
};
