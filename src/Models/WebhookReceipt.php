<?php

namespace Luinuxscl\LnxWebhooks\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Luinuxscl\LnxWebhooks\Database\Factories\WebhookReceiptFactory;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;

/**
 * One verified inbound webhook receipt from an external source.
 *
 * @property int $id
 * @property int $source_id
 * @property string $message_id
 * @property string $type
 * @property array<string, mixed> $payload
 * @property ReceiptStatus $status
 * @property int $attempts
 * @property string|null $last_error
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read WebhookSource|null $source
 */
class WebhookReceipt extends Model
{
    /** @use HasFactory<WebhookReceiptFactory> */
    use HasFactory;

    protected $table = 'webhook_receipts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'source_id',
        'message_id',
        'type',
        'payload',
        'status',
        'attempts',
        'last_error',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => ReceiptStatus::class,
            'attempts' => 'integer',
            'processed_at' => 'datetime',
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
     * The source that sent this webhook.
     *
     * @return BelongsTo<WebhookSource, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(WebhookSource::class, 'source_id');
    }

    protected static function newFactory(): WebhookReceiptFactory
    {
        return WebhookReceiptFactory::new();
    }
}
