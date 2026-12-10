<?php

namespace Luinuxscl\LnxWebhooks\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Luinuxscl\LnxWebhooks\Database\Factories\WebhookSourceFactory;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;

/**
 * An inbound webhook source authorized to send signed events.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $secret
 * @property list<string> $events
 * @property bool $is_active
 * @property Carbon|null $last_received_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WebhookSource extends Model
{
    /** @use HasFactory<WebhookSourceFactory> */
    use HasFactory;

    protected $table = 'webhook_sources';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'secret',
        'events',
        'is_active',
        'last_received_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'is_active' => 'boolean',
            'last_received_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The receipts recorded from this source.
     *
     * @return HasMany<WebhookReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(WebhookReceipt::class, 'source_id');
    }

    /**
     * Only active sources eligible to accept inbound webhooks.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    protected static function booted(): void
    {
        static::creating(function (WebhookSource $source): void {
            if (blank($source->getAttribute('secret'))) {
                $source->secret = app(StandardWebhookSigner::class)->generateSecret();
            }
        });
    }

    protected static function newFactory(): WebhookSourceFactory
    {
        return WebhookSourceFactory::new();
    }
}
