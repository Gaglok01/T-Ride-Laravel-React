<?php

namespace App\Services;

use App\Models\ManualBooking;
use Illuminate\Support\Collection;

class PartnerOperationsDataService
{
    /**
     * Return partner-safe operational rows.
     *
     * Deliberately excluded:
     * - customer phone/email
     * - driver phone/email
     * - exact pickup/dropoff addresses
     * - GPS coordinates
     * - internal/admin notes
     * - confirmation tokens
     */
    public function rows(): Collection
    {
        return ManualBooking::query()
            // Partner workbook contains operational bookings only.
            ->whereNotNull('scheduled_at')
            ->whereRaw("UPPER(booking_id) NOT LIKE ?", ['%TEST%'])
            ->whereRaw("UPPER(booking_id) NOT LIKE ?", ['%REMINDER%'])
            ->with([
                'driver:id,name',
                'externalDriver:id,name',
            ])
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ManualBooking $booking) => $this->mapBooking($booking));
    }

    public function mapBooking(ManualBooking $booking): array
    {
        $driverName = $booking->driver?->name
            ?? $booking->externalDriver?->name
            ?? $booking->external_driver_name
            ?? '';

        $waitMinutes = $booking->wait_duration_seconds !== null
            ? round($booking->wait_duration_seconds / 60, 2)
            : null;

        $fare = $booking->fare !== null
            ? (float) $booking->fare
            : null;

        $collectedRevenue = $booking->customer_amount_received !== null
            ? (float) $booking->customer_amount_received
            : 0.0;

        $driverBasePay = $booking->driver_pay !== null
            ? (float) $booking->driver_pay
            : null;

        $waitAmount = $booking->wait_amount !== null
            ? (float) $booking->wait_amount
            : null;

        // Final driver pay must come from the authoritative finalized field.
        // Never synthesize a final payout from the base pay.
        $driverTotalPay = $booking->driver_total_pay !== null
            ? (float) $booking->driver_total_pay
            : null;

        // Projection is useful before settlement, but remains explicitly
        // separate from finalized financial results.
        $projectedDriverPay = $driverBasePay !== null
            ? round($driverBasePay + ($waitAmount ?? 0), 2)
            : null;

        $projectedMargin = ($fare !== null && $projectedDriverPay !== null)
            ? round($fare - $projectedDriverPay, 2)
            : null;

        $finalMargin = ($fare !== null && $driverTotalPay !== null)
            ? round($fare - $driverTotalPay, 2)
            : null;

        return [
            'date' => $booking->scheduled_at?->toDateString(),
            'booking_id' => $booking->booking_id,
            'partner_customer' => '',

            'service' => $booking->type,
            'trip_type' => $booking->trip_type,

            // Exact passenger addresses deliberately excluded.
            'city_route' => '',

            'driver' => $driverName,
            'status' => $booking->status,

            'scheduled_at' => $booking->scheduled_at?->toIso8601String(),
            'completed_at' => $booking->completed_at?->toIso8601String(),

            // No authoritative mileage field currently exists on ManualBooking.
            'miles' => null,

            'wait_minutes' => $waitMinutes,

            // Booked/billable revenue and actually collected cash
            // are deliberately reported separately.
            'trip_revenue' => $fare,
            'collected_revenue' => $collectedRevenue,

            'driver_base_pay' => $driverBasePay,
            'wait_amount' => $waitAmount,

            'projected_driver_pay' => $projectedDriverPay,
            'projected_margin' => $projectedMargin,

            'driver_total_pay' => $driverTotalPay,
            'final_margin' => $finalMargin,

            'invoice_status' => $booking->invoice_status,
            'payout_status' => $booking->payout_status,
            'payment_due_at' => $booking->payment_due_at?->toDateString(),

            'reference' => $booking->reference_number,

            // Never export internal notes automatically.
            'notes' => '',
        ];
    }
}
