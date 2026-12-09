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
             * Customer / trip information
             */
            $table->string('customer_email')->nullable()->after('customer_phone');

            $table->string('trip_type', 30)
                ->default('one_way')
                ->after('type');

            $table->timestamp('scheduled_return_at')
                ->nullable()
                ->after('scheduled_at');

            /*
             * External / temporary driver.
             *
             * assigned_driver_id continues to represent a registered
             * T-Ride driver. These fields are used only when the driver
             * does not yet have a T-Ride account.
             */
            $table->string('external_driver_name')->nullable()
                ->after('assigned_driver_id');

            $table->string('external_driver_phone', 30)->nullable()
                ->after('external_driver_name');

            $table->string('external_driver_email')->nullable()
                ->after('external_driver_phone');

            /*
             * Contract / driver compensation
             */
            $table->decimal('driver_pay', 10, 2)->nullable()
                ->after('fare');

            $table->decimal('wait_rate', 10, 2)->nullable()
                ->after('driver_pay');

            $table->string('reference_number')->nullable()
                ->after('wait_rate');

            /*
             * Assignment confirmation
             */
            $table->string('confirmation_token', 100)->nullable()->unique()
                ->after('assigned_at');

            $table->timestamp('accepted_at')->nullable()
                ->after('confirmation_token');

            $table->timestamp('declined_at')->nullable()
                ->after('accepted_at');

            /*
             * Operational trip timeline
             */
            $table->timestamp('en_route_at')->nullable()
                ->after('declined_at');

            $table->timestamp('arrived_pickup_at')->nullable()
                ->after('en_route_at');

            $table->timestamp('passenger_onboard_at')->nullable()
                ->after('arrived_pickup_at');

            $table->timestamp('arrived_destination_at')->nullable()
                ->after('passenger_onboard_at');

            $table->timestamp('wait_started_at')->nullable()
                ->after('arrived_destination_at');

            $table->timestamp('return_started_at')->nullable()
                ->after('wait_started_at');

            $table->timestamp('final_dropoff_at')->nullable()
                ->after('return_started_at');

            /*
             * Admin validation before earnings become payable
             */
            $table->timestamp('admin_approved_at')->nullable()
                ->after('completed_at');

            $table->foreignId('admin_approved_by')
                ->nullable()
                ->after('admin_approved_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->text('admin_review_notes')->nullable()
                ->after('admin_approved_by');

            /*
             * Earnings state.
             *
             * No cashout is created directly from this table.
             * After approval we will credit the existing authoritative
             * wallet ledger for registered drivers.
             */
            $table->string('payout_status', 30)
                ->default('not_payable')
                ->after('admin_review_notes');

            $table->timestamp('earnings_posted_at')->nullable()
                ->after('payout_status');

            /*
             * Notification tracking
             */
            $table->timestamp('assignment_notified_at')->nullable();
            $table->timestamp('reminder_24h_sent_at')->nullable();
            $table->timestamp('reminder_2h_sent_at')->nullable();
            $table->timestamp('reminder_30m_sent_at')->nullable();

            $table->index('scheduled_at');
            $table->index('scheduled_return_at');
            $table->index('payout_status');
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {

            $table->dropIndex(['scheduled_at']);
            $table->dropIndex(['scheduled_return_at']);
            $table->dropIndex(['payout_status']);

            $table->dropForeign(['admin_approved_by']);

            $table->dropColumn([
                'customer_email',
                'trip_type',
                'scheduled_return_at',

                'external_driver_name',
                'external_driver_phone',
                'external_driver_email',

                'driver_pay',
                'wait_rate',
                'reference_number',

                'confirmation_token',
                'accepted_at',
                'declined_at',

                'en_route_at',
                'arrived_pickup_at',
                'passenger_onboard_at',
                'arrived_destination_at',
                'wait_started_at',
                'return_started_at',
                'final_dropoff_at',

                'admin_approved_at',
                'admin_approved_by',
                'admin_review_notes',

                'payout_status',
                'earnings_posted_at',

                'assignment_notified_at',
                'reminder_24h_sent_at',
                'reminder_2h_sent_at',
                'reminder_30m_sent_at',
            ]);
        });
    }
};
