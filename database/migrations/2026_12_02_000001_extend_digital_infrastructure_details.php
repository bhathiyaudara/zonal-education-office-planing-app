<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_digital_infrastructure', function (Blueprint $table) {
            // Existing reports have not collected these answers yet.
            $table->unsignedInteger('maintenanceWorkshopsBefore')->nullable();
            $table->unsignedInteger('teachingClassrooms')->nullable();
            $table->unsignedInteger('learningClassrooms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('school_digital_infrastructure', function (Blueprint $table) {
            $table->dropColumn(['maintenanceWorkshopsBefore', 'teachingClassrooms', 'learningClassrooms']);
        });
    }
};
