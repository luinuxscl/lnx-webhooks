<?php

namespace Luinuxscl\LnxWebhooks\Livewire\Endpoints;

use App\Models\User;
use Closure;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;
use Luinuxscl\LnxWebhooks\Jobs\DeliverWebhook;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;
use Luinuxscl\LnxWebhooks\Security\WebhookUrlGuard;
use Luinuxscl\LnxWebhooks\Security\WebhookUrlRejected;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;
use Luinuxscl\LnxWebhooks\Support\WebhookActor;
use Luinuxscl\LnxWebhooks\Webhooks;

/**
 * Outbound webhook endpoint administration screen.
 *
 * Endpoints are instance-wide — every record of their subscribed events
 * without an owner filter — so the screen sits behind `lnx-webhooks.manage`,
 * re-checked on mount, on every render, and on every action.
 */
#[Title('lnx-webhooks::webhooks.endpoints.title')]
class Index extends Component
{
    public const FORM_MODAL = 'webhook-endpoint-form';

    public const ROTATE_MODAL = 'webhook-endpoint-rotate';

    public const LOG_MODAL = 'webhook-endpoint-log';

    public ?int $editingId = null;

    public string $url = '';

    public string $description = '';

    /** @var list<string> */
    public array $selectedEvents = [];

    public bool $isActive = true;

    #[Locked]
    public ?int $rotatingId = null;

    #[Locked]
    public ?int $logEndpointId = null;

    public function mount(): void
    {
        $this->guard();
    }

    public function render(): View
    {
        $this->guard();

        $logEndpoint = $this->logEndpointId !== null
            ? WebhookEndpoint::query()->find($this->logEndpointId)
            : null;

        return view('lnx-webhooks::livewire.endpoints.index', [
            'endpoints' => WebhookEndpoint::query()->orderBy('id')->get(),
            'eventGroups' => self::eventGroups(),
            'logEndpoint' => $logEndpoint,
            'deliveries' => $logEndpoint !== null
                ? $logEndpoint->deliveries()->orderByDesc('id')->limit(50)->get()
                : collect(),
        ]);
    }

    /**
     * Subscribable events grouped by package, for the form checkboxes.
     *
     * @return array<string, array<string, array{package: string, label: string, description: ?string}>>
     */
    public static function eventGroups(): array
    {
        $groups = [];

        foreach (self::selectableEvents() as $type => $definition) {
            $groups[$definition['package']][$type] = $definition;
        }

        return $groups;
    }

    /**
     * Registered events that endpoints may subscribe to (excludes `webhook.ping`).
     *
     * @return array<string, array{package: string, label: string, description: ?string}>
     */
    public static function selectableEvents(): array
    {
        return app(WebhookEventRegistry::class)->subscribable();
    }

    public function deliveryStatusColor(DeliveryStatus $status): string
    {
        return match ($status) {
            DeliveryStatus::Succeeded => 'emerald',
            DeliveryStatus::Pending => 'zinc',
            DeliveryStatus::Failed => 'rose',
        };
    }

    public function openCreate(): void
    {
        $this->guard();

        $this->resetForm();
        $this->resetErrorBag();

        Flux::modal(self::FORM_MODAL)->show();
    }

    public function openEdit(int $endpointId): void
    {
        $this->guard();

        $endpoint = $this->manageableEndpoint($endpointId);

        $this->resetErrorBag();
        $this->editingId = $endpoint->getKey();
        $this->url = $endpoint->url;
        $this->description = (string) ($endpoint->description ?? '');
        $this->selectedEvents = $endpoint->events ?? [];
        $this->isActive = (bool) $endpoint->is_active;

        Flux::modal(self::FORM_MODAL)->show();
    }

    public function cancelForm(): void
    {
        $this->resetForm();
        $this->resetErrorBag();

        Flux::modal(self::FORM_MODAL)->close();
    }

    public function save(): void
    {
        $this->guard();

        $selectableKeys = array_keys(self::selectableEvents());

        $this->validate([
            'url' => ['required', 'string', 'max:255', 'url'],
            'description' => ['nullable', 'string', 'max:255'],
            'selectedEvents' => [
                'required',
                'array',
                'min:1',
                function (string $attribute, mixed $value, Closure $fail) use ($selectableKeys): void {
                    if (! is_array($value)) {
                        return;
                    }

                    foreach ($value as $event) {
                        if (! is_string($event) || ! in_array($event, $selectableKeys, true)) {
                            $fail(__('lnx-webhooks::webhooks.endpoints.errors.events_invalid'));

                            return;
                        }
                    }
                },
            ],
        ], [
            'url.required' => __('lnx-webhooks::webhooks.endpoints.errors.url_required'),
            'url.url' => __('lnx-webhooks::webhooks.endpoints.errors.url_required'),
            'url.max' => __('lnx-webhooks::webhooks.endpoints.errors.url_required'),
            'selectedEvents.required' => __('lnx-webhooks::webhooks.endpoints.errors.events_required'),
            'selectedEvents.min' => __('lnx-webhooks::webhooks.endpoints.errors.events_required'),
        ]);

        try {
            app(WebhookUrlGuard::class)->ensure($this->url);
        } catch (WebhookUrlRejected) {
            $this->addError('url', __('lnx-webhooks::webhooks.endpoints.errors.url_rejected'));

            return;
        }

        $description = trim($this->description);
        $description = $description !== '' ? $description : null;
        $events = array_values(array_unique($this->selectedEvents));

        if ($this->editingId !== null) {
            $endpoint = $this->manageableEndpoint($this->editingId);

            $endpoint->forceFill([
                'url' => $this->url,
                'description' => $description,
                'events' => $events,
            ])->save();

            $this->applyActive($endpoint, $this->isActive);

            Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.endpoints.toast.updated'));
        } else {
            WebhookEndpoint::query()->create([
                'url' => $this->url,
                'description' => $description,
                'secret' => app(StandardWebhookSigner::class)->generateSecret(),
                'events' => $events,
                'is_active' => $this->isActive,
                'disabled_at' => $this->isActive ? null : now(),
                'created_by' => Auth::id(),
            ]);

            Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.endpoints.toast.created'));
        }

        $this->cancelForm();
    }

    public function toggleActive(int $endpointId): void
    {
        $this->guard();

        $endpoint = $this->manageableEndpoint($endpointId);

        $this->applyActive($endpoint, ! $endpoint->is_active);

        Flux::toast(
            variant: 'success',
            text: $endpoint->is_active
                ? __('lnx-webhooks::webhooks.endpoints.toast.activated')
                : __('lnx-webhooks::webhooks.endpoints.toast.deactivated'),
        );
    }

    public function confirmRotateSecret(int $endpointId): void
    {
        $this->guard();

        $this->manageableEndpoint($endpointId);

        $this->rotatingId = $endpointId;

        Flux::modal(self::ROTATE_MODAL)->show();
    }

    public function cancelRotateSecret(): void
    {
        $this->rotatingId = null;

        Flux::modal(self::ROTATE_MODAL)->close();
    }

    public function rotateSecret(): void
    {
        $this->guard();

        $endpoint = $this->rotatingId !== null
            ? WebhookEndpoint::query()->find($this->rotatingId)
            : null;

        $this->rotatingId = null;

        if ($endpoint === null) {
            Flux::modal(self::ROTATE_MODAL)->close();

            return;
        }

        $this->authorize('update', $endpoint);

        $endpoint->forceFill([
            'secret' => app(StandardWebhookSigner::class)->generateSecret(),
        ])->save();

        Flux::modal(self::ROTATE_MODAL)->close();
        Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.endpoints.toast.rotated'));
    }

    public function ping(int $endpointId): void
    {
        $this->guard();

        $endpoint = $this->manageableEndpoint($endpointId);
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        app(Webhooks::class)->ping($endpoint, WebhookActor::user($user->id, $user->name));

        Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.endpoints.toast.ping_queued'));
    }

    public function openLog(int $endpointId): void
    {
        $this->guard();

        $endpoint = $this->manageableEndpoint($endpointId);

        $this->logEndpointId = $endpoint->getKey();

        Flux::modal(self::LOG_MODAL)->show();
    }

    public function closeLog(): void
    {
        $this->logEndpointId = null;

        Flux::modal(self::LOG_MODAL)->close();
    }

    public function retryDelivery(int $deliveryId): void
    {
        $this->guard();

        $delivery = WebhookDelivery::query()
            ->where('status', DeliveryStatus::Failed->value)
            ->find($deliveryId);

        if ($delivery === null) {
            return;
        }

        $endpoint = $delivery->endpoint;

        if ($endpoint === null) {
            return;
        }

        $this->authorize('update', $endpoint);

        $delivery->forceFill([
            'status' => DeliveryStatus::Pending,
            'attempts' => 0,
            'response_code' => null,
            'last_error' => null,
            'duration_ms' => null,
        ])->save();

        DeliverWebhook::dispatch($delivery->getKey());

        Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.endpoints.toast.retry_queued'));
    }

    private function guard(): void
    {
        $this->authorize('viewAny', WebhookEndpoint::class);
    }

    private function manageableEndpoint(int $endpointId): WebhookEndpoint
    {
        $endpoint = WebhookEndpoint::query()->findOrFail($endpointId);

        $this->authorize('update', $endpoint);

        return $endpoint;
    }

    private function applyActive(WebhookEndpoint $endpoint, bool $isActive): void
    {
        if ((bool) $endpoint->is_active === $isActive) {
            return;
        }

        if ($isActive) {
            $endpoint->forceFill([
                'is_active' => true,
                'consecutive_failures' => 0,
                'disabled_at' => null,
                'last_error' => null,
            ]);
        } else {
            $endpoint->forceFill([
                'is_active' => false,
                'disabled_at' => now(),
            ]);
        }

        $endpoint->save();
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->url = '';
        $this->description = '';
        $this->selectedEvents = [];
        $this->isActive = true;
    }
}
