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
        Schema::create('pr_signatories', function (Blueprint $table) {
            $table->id();
            $table->integer('pr_head_id')->default(0);
            $table->integer('order_no')->default(0);
            $table->string('signatory_name')->nullable();
            $table->integer('employee_id')->default(0);
            $table->string('employee_name')->nullable();
            $table->string('employee_position')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pr_signatories');
    }
};
