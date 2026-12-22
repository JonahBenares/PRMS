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
        Schema::create('item_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->default(0)->index();
            $table->string('variant_item_code')->nullable()->unique();
            $table->string('part_no')->nullable();
            $table->string('part_no_semt')->nullable();
            $table->string('part_no_nkk')->nullable();
            $table->string('part_no_niigata')->nullable();
            $table->string('type')->nullable();
            $table->string('model')->nullable();
            $table->string('size')->nullable();
            $table->string('color')->nullable();
            $table->string('material')->nullable();
            $table->string('rating')->nullable();
            $table->text('other_specs')->nullable();
            $table->string('img1')->nullable();
            $table->string('img2')->nullable();
            $table->string('img3')->nullable();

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
        Schema::dropIfExists('item_variants');
    }
};
