<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualBookingImport extends Model
{
    public const SOURCE_ADMIN_UPLOAD = 'admin_upload';
    public const SOURCE_EMAIL = 'email';

    public const STATUS_UPLOADED = 'uploaded';
    public const STATUS_PARSING = 'parsing';
    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'source',
        'status',

        'original_filename',
        'stored_path',
        'mime_type',
        'file_size',
        'sha256',

        'email_message_id',
        'email_from',
        'email_subject',
        'email_received_at',

        'reference_number',

        'parsed_data',
        'parse_confidence',
        'parse_warnings',
        'parse_error',
        'parsed_at',

        'detected_timezone',

        'pickup_lat',
        'pickup_lng',
        'dropoff_lat',
        'dropoff_lng',

        'manual_booking_id',

        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected $casts = [
        'file_size' => 'integer',

        'email_received_at' => 'datetime',

        'parsed_data' => 'array',
        'parse_confidence' => 'array',
        'parse_warnings' => 'array',
        'parsed_at' => 'datetime',

        'pickup_lat' => 'decimal:8',
        'pickup_lng' => 'decimal:8',
        'dropoff_lat' => 'decimal:8',
        'dropoff_lng' => 'decimal:8',

        'reviewed_at' => 'datetime',
    ];

    public function manualBooking(): BelongsTo
    {
        return $this->belongsTo(ManualBooking::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPendingReview(): bool
    {
        return $this->status === self::STATUS_PENDING_REVIEW;
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
        ], true);
    }
}
