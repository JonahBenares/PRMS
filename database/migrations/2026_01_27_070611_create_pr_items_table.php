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
        Schema::create('pr_items', function (Blueprint $table) {
            $table->id();
            $table->integer('pr_head_id')->default(0);
            $table->integer('item_id')->default(0);
            $table->integer('item_variant_id')->default(0);
            $table->text('item_description')->nullable();
            $table->string('qty')->nullable();
            $table->string('uom')->nullable();
            $table->string('type')->nullable();
            $table->string('model')->nullable();
            $table->string('part_no')->nullable();
            $table->string('part_no_semt')->nullable();
            $table->string('part_no_nkk')->nullable();
            $table->string('part_no_niigata')->nullable();
            $table->string('size')->nullable();
            $table->string('color')->nullable();
            $table->string('material')->nullable();
            $table->string('rating')->nullable();
            $table->text('other_specs')->nullable();
            $table->text('other_description')->nullable();
            $table->integer('wh_stocks')->default(0);
            $table->string('date_needed')->nullable();
            $table->string('img1')->nullable();
            $table->string('img2')->nullable();
            $table->string('img3')->nullable();
            $table->string('status')->nullable();
            $table->integer('cancelled_by')->default(0);
            $table->string('cancelled_date')->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pr_items');
    }
};
