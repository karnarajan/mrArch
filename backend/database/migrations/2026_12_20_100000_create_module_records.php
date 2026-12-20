<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->json('modules')->nullable(); // keys of the optional modules switched on
        });

        // One table for the records of every optional module (see config/modules.php).
        Schema::create('module_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('module', 40);
            $table->string('type', 40);
            $table->string('title')->nullable();
            $table->string('status', 40)->nullable();
            $table->date('record_date')->nullable();
            $table->decimal('amount', 16, 2)->nullable();
            $table->json('data');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organisation_id', 'module', 'type']);
            $table->index(['project_id', 'type', 'record_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_records');
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn('modules');
        });
    }
};
