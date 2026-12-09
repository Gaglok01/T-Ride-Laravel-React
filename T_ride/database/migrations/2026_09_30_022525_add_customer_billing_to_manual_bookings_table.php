<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            /*
             * CUSTOMER / AGENCY BILLING
             *
             * Completely independent from driver payout.
             * A driver may be approved and paid ASAP while
             * T-Ride waits for the customer under NET terms.
             */
            $table->unsignedSmallInteger('payment_terms_days')
                ->default(30)
                ->after('fare');

            $table->string('invoice_status', 30)
                ->default('not_invoiced')
                ->after('payment_terms_days');

            $table->string('invoice_number', 100)
                ->nullable()
                ->after('invoice_status');

            $table->timestamp('invoiced_at')
                ->nullable()
                ->after('invoice_number');

            $table->timestamp('payment_due_at')
                ->nullable()
                ->after('invoiced_at');

            $table->decimal('customer_amount_received', 10, 2)
                ->default(0)
                ->after('payment_due_at');

            $table->timestamp('customer_paid_at')
                ->nullable()
                ->after('customer_amount_received');

            $table->index('invoice_status');
            $table->index('payment_due_at');
            $table->index('invoice_number');
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropIndex(['invoice_status']);
            $table->dropIndex(['payment_due_at']);
            $table->dropIndex(['invoice_number']);

            $table->dropColumn([
                'payment_terms_days',
                'invoice_status',
                'invoice_number',
                'invoiced_at',
                'payment_due_at',
                'customer_amount_received',
                'customer_paid_at',
            ]);
        });
    }
};
