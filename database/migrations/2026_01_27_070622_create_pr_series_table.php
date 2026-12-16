<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pr_series', function (Blueprint $table) {
            $table->id();
            $table->string('series')->nullable();
            $table->string('year')->nullable();
            $table->integer('company_id')->default(0);
            $table->integer('company_location_id')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pr_pr_series');
    }
};
