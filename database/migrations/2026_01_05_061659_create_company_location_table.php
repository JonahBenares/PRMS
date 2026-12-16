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
        Schema::create('company_location', function (Blueprint $table) {
            $table->id();
            $table->integer('company_id')->default(0);
            $table->string('location_code')->nullable();
            $table->string('location')->nullable();
            $table->string('address')->nullable();
            $table->string('telephone')->nullable();
            $table->string('telefax')->nullable();
            $table->integer('is_default')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_location');
    }
};
