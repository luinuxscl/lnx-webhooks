<?php

namespace Luinuxscl\LnxWebhooks\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Luinuxscl\LnxWebhooks\Database\Factories\WebhookEndpointFactory;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;

/**
 * An outbound webhook destination subscribed to a list of catalog events.
 *
 * @property int $id
 * @property string $url
 * @property string|null $description
 * @property string $secret
 * @property list<string> $events
 * @property bool $is_active
 * @property int $consecutive_failures
 * @property string|null $last_error
 * @property Carbon|null $last_delivered_at
 * @property Carbon|null $disabled_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WebhookEndpoint extends Model
{
    /** @use HasFactory<WebhookEndpointFactory> */
    use HasFactory;

    protected $table = 'webhook_endpoints';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'url',
        'description',
        'secret',
        'events',
        'is_active',
        'consecutive_failures',
        'last_error',
        'last_delivered_at',
        'disabled_at',
        'created_by',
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
            'consecutive_failures' => 'integer',
            'last_delivered_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }

    /**
     * The deliveries queued and attempted for this endpoint.
     *
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'endpoint_id');
    }

    /**
     * The user who registered the endpoint.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Only active endpoints eligible to receive deliveries.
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
        static::creating(function (WebhookEndpoint $endpoint): void {
            if (blank($endpoint->getAttribute('secret'))) {
                $endpoint->secret = app(StandardWebhookSigner::class)->generateSecret();
            }
        });
    }

    protected static function newFactory(): WebhookEndpointFactory
    {
        return WebhookEndpointFactory::new();
    }
}
