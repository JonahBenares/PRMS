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
        Schema::create('signatories_head', function (Blueprint $table) {
            $table->id();
            $table->integer('company_id')->default(0);
            $table->integer('company_location_id')->default(0);
            $table->integer('order_no')->default(0);
            $table->string('signatory_name')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('signatories_head');
    }
};
