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
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('item_code')->nullable()->unique();
            $table->integer('category_id')->default(0);
            $table->string('category_name')->nullable();
            $table->integer('sub_cat_id')->default(0)->index();
            $table->string('sub_cat_name')->nullable();
            $table->string('item_description')->nullable()->unique();

            // approval (0 = pending, 1 = approved, 2 = declined)
            $table->tinyInteger('is_approved')->default(0)->index();
            $table->foreignId('approved_by')->nullable()->index();   // employees.id of the approver
            $table->timestamp('approved_date')->nullable();
            $table->text('remarks')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
