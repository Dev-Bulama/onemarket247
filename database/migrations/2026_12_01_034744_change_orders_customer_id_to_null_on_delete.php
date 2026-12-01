<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * orders.customer_id was created with restrictOnDelete(), which blocks
     * deleting a customer's User row outright (a hard FOREIGN KEY
     * constraint failure) the moment they have ever placed an order —
     * i.e. any real customer. Every shipping/financial detail an order
     * needs is already snapshotted directly onto the row (see
     * create_orders_table's "snapshot, don't reference" comment), so the
     * order loses nothing by outliving the customer link: it just becomes
     * an orphaned record, the same shape as a guest order minus the
     * guest_* fields. nullOnDelete lets an admin actually remove a
     * customer without losing their order history.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('customer_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('customer_id')->references('id')->on('users')->restrictOnDelete();
        });
    }
};
