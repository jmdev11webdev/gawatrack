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
        Schema::create('job_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->char('tracking_code', 6)->unique();
            $table->string('customer_name');
            $table->string('customer_contact');
            $table->string('item_category', 32);
            $table->string('item_model');
            $table->string('serial_or_plate')->nullable()->index();
            $table->text('reported_issue');
            $table->string('status', 32)->default('diagnosing');
            $table->unsignedBigInteger('estimated_amount_cents')->nullable();
            $table->timestamp('estimate_approved_at')->nullable();
            $table->unsignedSmallInteger('warranty_days')->default(0);
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'created_at']);
            $table->index(['branch_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('job_orders');
    }
};
