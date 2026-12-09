<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualBooking extends Model
{
    /*
    |--------------------------------------------------------------------------
    | Manual Booking V2 statuses
    |--------------------------------------------------------------------------
    */

    public const STATUS_PENDING = 'pending';
    public const STATUS_ASSIGNED = 'assigned';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_EN_ROUTE = 'en_route';
    public const STATUS_ARRIVED_PICKUP = 'arrived_pickup';
    public const STATUS_PASSENGER_ONBOARD = 'passenger_onboard';
    public const STATUS_ARRIVED_DESTINATION = 'arrived_destination';
    public const STATUS_WAITING = 'waiting';
    public const STATUS_WAIT_ENDED = 'wait_ended';
    public const STATUS_RETURN_STARTED = 'return_started';
    public const STATUS_FINAL_DROPOFF = 'final_dropoff';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_PENDING_ADMIN_APPROVAL = 'pending_admin_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_NO_SHOW = 'no_show';

    public const PAYOUT_NOT_PAYABLE = 'not_payable';
    public const PAYOUT_PENDING_APPROVAL = 'pending_approval';
    public const PAYOUT_PAYABLE = 'payable';
    public const PAYOUT_POSTED = 'posted';

    /*
    |--------------------------------------------------------------------------
    | Customer / agency billing statuses
    |--------------------------------------------------------------------------
    |
    | Billing is deliberately independent from driver payout.
    |
    */
    public const INVOICE_NOT_INVOICED = 'not_invoiced';
    public const INVOICE_OUTSTANDING = 'outstanding';
    public const INVOICE_PARTIALLY_PAID = 'partially_paid';
    public const INVOICE_PAID = 'paid';
    public const INVOICE_VOID = 'void';

    protected $fillable = [
        'booking_id',
        'type',
        'trip_type',

        'customer_name',
        'customer_phone',
        'customer_email',

        'pickup_address',
        'pickup_lat',
        'pickup_lng',

        'dropoff_address',
        'dropoff_lat',
        'dropoff_lng',

        'assigned_driver_id',
        'external_driver_id',

        'external_driver_name',
        'external_driver_phone',
        'external_driver_email',

        'fare',

        // Customer / agency billing (independent from driver payout)
        'payment_terms_days',
        'invoice_status',
        'invoice_number',
        'invoiced_at',
        'payment_due_at',
        'customer_amount_received',
        'customer_paid_at',

        'driver_pay',
        'wait_rate',
        'wait_amount',
        'driver_total_pay',
        'reference_number',

        'notes',
        'status',

        'scheduled_at',
        'appointment_at',
        'scheduled_return_at',
        'timezone',

        'assigned_at',
        'confirmation_token',
        'confirmation_token_expires_at',
        'accepted_at',
        'declined_at',

        'en_route_at',
        'arrived_pickup_at',
        'no_show_at',
        'passenger_onboard_at',
        'arrived_destination_at',
        'wait_started_at',
        'wait_ended_at',
        'wait_duration_seconds',
        'return_started_at',
        'final_dropoff_at',

        'completed_at',

        'admin_approved_at',
        'admin_approved_by',
        'admin_review_notes',

        'payout_status',
        'earnings_posted_at',

        'assignment_notified_at',
        'customer_arrival_notified_at',
        'reminder_24h_sent_at',
        'reminder_24h_claimed_at',
        'reminder_2h_sent_at',
        'reminder_2h_claimed_at',
        'reminder_30m_sent_at',
    ];

    protected $casts = [
        'fare' => 'decimal:2',
        'customer_amount_received' => 'decimal:2',
        'payment_terms_days' => 'integer',

        'driver_pay' => 'decimal:2',
        'wait_rate' => 'decimal:2',
        'wait_amount' => 'decimal:2',
        'driver_total_pay' => 'decimal:2',

        'pickup_lat' => 'decimal:8',
        'pickup_lng' => 'decimal:8',
        'dropoff_lat' => 'decimal:8',
        'dropoff_lng' => 'decimal:8',

        'invoiced_at' => 'datetime',
        'payment_due_at' => 'datetime',
        'customer_paid_at' => 'datetime',

        'scheduled_at' => 'datetime',
        'appointment_at' => 'datetime',
        'scheduled_return_at' => 'datetime',

        'assigned_at' => 'datetime',
        'confirmation_token_expires_at' => 'datetime',
        'accepted_at' => 'datetime',
        'declined_at' => 'datetime',

        'en_route_at' => 'datetime',
        'arrived_pickup_at' => 'datetime',
        'no_show_at' => 'datetime',
        'passenger_onboard_at' => 'datetime',
        'arrived_destination_at' => 'datetime',
        'wait_started_at' => 'datetime',
        'wait_ended_at' => 'datetime',
        'wait_duration_seconds' => 'integer',
        'return_started_at' => 'datetime',
        'final_dropoff_at' => 'datetime',

        'completed_at' => 'datetime',

        'admin_approved_at' => 'datetime',
        'earnings_posted_at' => 'datetime',

        'assignment_notified_at' => 'datetime',
        'customer_arrival_notified_at' => 'datetime',
        'reminder_24h_sent_at' => 'datetime',
        'reminder_24h_claimed_at' => 'datetime',
        'reminder_2h_sent_at' => 'datetime',
        'reminder_2h_claimed_at' => 'datetime',
        'reminder_30m_sent_at' => 'datetime',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'assigned_driver_id');
    }

    public function externalDriver(): BelongsTo
    {
        return $this->belongsTo(
            ExternalDriver::class,
            'external_driver_id'
        );
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_approved_by');
    }

    public function isExternalDriver(): bool
    {
        return $this->assigned_driver_id === null
            && !empty($this->external_driver_name);
    }

    public function isRegisteredDriver(): bool
    {
        return $this->assigned_driver_id !== null;
    }

    public function requiresReturn(): bool
    {
        return in_array($this->trip_type, [
            'round_trip',
            'wait_and_return',
        ], true);
    }
}
