<?php

namespace Luinuxscl\LnxWebhooks\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Luinuxscl\LnxWebhooks\Database\Factories\WebhookDeliveryFactory;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;

/**
 * One outbound delivery of one event to one webhook endpoint.
 *
 * @property int $id
 * @property int $endpoint_id
 * @property string $uuid
 * @property string $type
 * @property array<string, mixed> $payload
 * @property DeliveryStatus $status
 * @property int $attempts
 * @property int|null $response_code
 * @property string|null $last_error
 * @property int|null $duration_ms
 * @property Carbon|null $delivered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WebhookDelivery extends Model
{
    /** @use HasFactory<WebhookDeliveryFactory> */
    use HasFactory;

    protected $table = 'webhook_deliveries';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'endpoint_id',
        'uuid',
        'type',
        'payload',
        'status',
        'attempts',
        'response_code',
        'last_error',
        'duration_ms',
        'delivered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => DeliveryStatus::class,
            'attempts' => 'integer',
            'response_code' => 'integer',
            'duration_ms' => 'integer',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * The last error is kept short for the log: at most 1000 characters.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function lastError(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : Str::limit($value, 1000, ''),
        );
    }

    /**
     * The destination this delivery belongs to.
     *
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'endpoint_id');
    }

    /**
     * Give every delivery its public tracking id; an explicit uuid is kept.
     */
    protected static function booted(): void
    {
        static::creating(function (WebhookDelivery $delivery): void {
            $delivery->uuid ??= Str::uuid()->toString();
        });
    }

    protected static function newFactory(): WebhookDeliveryFactory
    {
        return WebhookDeliveryFactory::new();
    }
}
