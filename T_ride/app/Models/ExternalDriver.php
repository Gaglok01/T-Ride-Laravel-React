<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalDriver extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'name',
        'phone',
        'phone_normalized',
        'email',
        'email_normalized',

        // Operational profile
        'address',
        'address_line2',
        'city',
        'state',
        'postal_code',

        // Vehicle
        'vehicle_make',
        'vehicle_model',
        'vehicle_year',
        'vehicle_color',
        'license_plate',
        'plate_state',

        // Driver license
        'drivers_license_number',
        'drivers_license_state',
        'drivers_license_expiration',

        // Insurance
        'insurance_company',
        'insurance_policy_number',
        'insurance_expiration',

        'stripe_account_id',
        'stripe_details_submitted',
        'stripe_charges_enabled',
        'stripe_payouts_enabled',
        'stripe_onboarding_completed_at',

        'stripe_live_account_id',
        'stripe_live_details_submitted',
        'stripe_live_charges_enabled',
        'stripe_live_payouts_enabled',
        'stripe_live_onboarding_completed_at',

        'status',
    ];

    protected $casts = [
        'vehicle_year' => 'integer',
        'drivers_license_expiration' => 'date',
        'insurance_expiration' => 'date',

        'stripe_details_submitted' => 'boolean',
        'stripe_charges_enabled' => 'boolean',
        'stripe_payouts_enabled' => 'boolean',
        'stripe_onboarding_completed_at' => 'datetime',

        'stripe_live_details_submitted' => 'boolean',
        'stripe_live_charges_enabled' => 'boolean',
        'stripe_live_payouts_enabled' => 'boolean',
        'stripe_live_onboarding_completed_at' => 'datetime',
    ];

    /**
     * Fields required before a registered external driver may
     * accept a T-Ride assignment.
     *
     * address_line2 is intentionally optional.
     */
    public function requiredProfileFields(): array
    {
        return [
            'address',
            'city',
            'state',
            'postal_code',

            'vehicle_make',
            'vehicle_model',
            'vehicle_year',
            'vehicle_color',
            'license_plate',
            'plate_state',

            'drivers_license_number',
            'drivers_license_state',
            'drivers_license_expiration',

            'insurance_company',
            'insurance_policy_number',
            'insurance_expiration',
        ];
    }

    /**
     * Return the profile fields that still need to be completed.
     */
    public function missingProfileFields(): array
    {
        return array_values(
            array_filter(
                $this->requiredProfileFields(),
                function (string $field): bool {
                    $value = $this->{$field};

                    if ($value === null) {
                        return true;
                    }

                    if (is_string($value)) {
                        return trim($value) === '';
                    }

                    return false;
                }
            )
        );
    }

    public function profileComplete(): bool
    {
        return $this->missingProfileFields() === [];
    }

    public function manualBookings(): HasMany
    {
        return $this->hasMany(
            ManualBooking::class,
            'external_driver_id'
        );
    }

    public function stripeConnectMode(): string
    {
        $mode = strtolower(
            (string) config('services.stripe.connect_mode', 'test')
        );

        return $mode === 'live' ? 'live' : 'test';
    }

    public function activeStripeAccountId(): ?string
    {
        return $this->stripeConnectMode() === 'live'
            ? $this->stripe_live_account_id
            : $this->stripe_account_id;
    }

    public function activeStripeDetailsSubmitted(): bool
    {
        return $this->stripeConnectMode() === 'live'
            ? (bool) $this->stripe_live_details_submitted
            : (bool) $this->stripe_details_submitted;
    }

    public function activeStripeChargesEnabled(): bool
    {
        return $this->stripeConnectMode() === 'live'
            ? (bool) $this->stripe_live_charges_enabled
            : (bool) $this->stripe_charges_enabled;
    }

    public function activeStripePayoutsEnabled(): bool
    {
        return $this->stripeConnectMode() === 'live'
            ? (bool) $this->stripe_live_payouts_enabled
            : (bool) $this->stripe_payouts_enabled;
    }

    public function activeStripeOnboardingCompletedAt()
    {
        return $this->stripeConnectMode() === 'live'
            ? $this->stripe_live_onboarding_completed_at
            : $this->stripe_onboarding_completed_at;
    }

    public function payoutReady(): bool
    {
        return !empty($this->activeStripeAccountId())
            && $this->activeStripeDetailsSubmitted()
            && $this->activeStripePayoutsEnabled();
    }
}
