<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_digital_infrastructure', function (Blueprint $table) {
            $table->id();
            $table->string('schoolId')->unique();
            $table->foreign('schoolId')->references('id')->on('school')->cascadeOnDelete();
            $table->date('surveyDate');
            $table->string('reporterName', 191);
            $table->unsignedInteger('secondaryStudents')->nullable();
            $table->unsignedInteger('grade6Students')->nullable();
            $table->json('inventory');
            $table->string('deviceSufficiency', 20);
            $table->string('labStatus', 20);
            $table->boolean('labNeeded');
            $table->string('labSpace', 20);
            $table->decimal('repairCost', 14, 2)->nullable();
            $table->unsignedInteger('workingSmartClassrooms')->default(0);
            $table->unsignedInteger('faultySmartClassrooms')->default(0);
            $table->string('ideaHubStatus', 20);
            $table->unsignedInteger('maintenanceWorkshopsThisYear')->default(0);
            $table->date('lastMaintenanceDate')->nullable();
            $table->string('internetStatus', 20);
            $table->json('connections')->nullable();
            $table->string('lanStatus', 20);
            $table->string('wifiStatus', 20);
            $table->text('priorityNeeds')->nullable();
            $table->text('notes')->nullable();
            $table->string('updatedBy')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_digital_infrastructure');
    }
};
