<?php

namespace Luinuxscl\LnxWebhooks\Livewire\Sources;

use Closure;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;
use Luinuxscl\LnxWebhooks\Jobs\ProcessWebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;

/**
 * Inbound webhook source administration screen.
 *
 * Sources are instance-wide — every verified event routes into module handlers
 * without an owner filter — so the screen sits behind `lnx-webhooks.manage`,
 * re-checked on mount, on every render, and on every action.
 */
#[Title('lnx-webhooks::webhooks.sources.title')]
class Index extends Component
{
    public const FORM_MODAL = 'webhook-source-form';

    public const ROTATE_MODAL = 'webhook-source-rotate';

    public const LOG_MODAL = 'webhook-source-log';

    private const EVENT_TYPE_PATTERN = '/^[a-z0-9_]+(\.[a-z0-9_]+)+\z/';

    private const SECRET_PATTERN = '/^whsec_[A-Za-z0-9+\/=]+\z/';

    public ?int $editingId = null;

    public string $name = '';

    public string $slug = '';

    public bool $slugManuallyEdited = false;

    public string $eventsInput = '';

    public string $secretInput = '';

    public bool $isActive = true;

    #[Locked]
    public ?int $rotatingId = null;

    public string $rotateSecretInput = '';

    #[Locked]
    public ?int $logSourceId = null;

    public function mount(): void
    {
        $this->guard();
    }

    public function render(): View
    {
        $this->guard();

        $logSource = $this->logSourceId !== null
            ? WebhookSource::query()->find($this->logSourceId)
            : null;

        return view('lnx-webhooks::livewire.sources.index', [
            'sources' => WebhookSource::query()->orderBy('id')->get(),
            'logSource' => $logSource,
            'receipts' => $logSource !== null
                ? $logSource->receipts()->orderByDesc('id')->limit(50)->get()
                : collect(),
        ]);
    }

    public function updatedName(string $value): void
    {
        if ($this->editingId === null && ! $this->slugManuallyEdited) {
            $this->slug = Str::slug($value);
        }
    }

    public function updatedSlug(): void
    {
        $this->slugManuallyEdited = true;
    }

    public function receiptStatusColor(ReceiptStatus $status): string
    {
        return match ($status) {
            ReceiptStatus::Processed => 'emerald',
            ReceiptStatus::Received => 'zinc',
            ReceiptStatus::Failed => 'rose',
            ReceiptStatus::Unhandled => 'amber',
        };
    }

    public function openCreate(): void
    {
        $this->guard();

        $this->resetForm();
        $this->resetErrorBag();

        Flux::modal(self::FORM_MODAL)->show();
    }

    public function openEdit(int $sourceId): void
    {
        $this->guard();

        $source = $this->manageableSource($sourceId);

        $this->resetErrorBag();
        $this->editingId = $source->getKey();
        $this->name = $source->name;
        $this->slug = $source->slug;
        $this->slugManuallyEdited = true;
        $this->eventsInput = implode("\n", $source->events ?? []);
        $this->secretInput = '';
        $this->isActive = (bool) $source->is_active;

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

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'alpha_dash',
                'max:100',
                Rule::unique('webhook_sources', 'slug')->ignore($this->editingId),
            ],
            'eventsInput' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $events = $this->parseEvents(is_string($value) ? $value : '');

                    if ($events === []) {
                        $fail(__('lnx-webhooks::webhooks.sources.errors.events_required'));

                        return;
                    }

                    foreach ($events as $event) {
                        if (preg_match(self::EVENT_TYPE_PATTERN, $event) !== 1) {
                            $fail(__('lnx-webhooks::webhooks.sources.errors.events_invalid'));

                            return;
                        }
                    }
                },
            ],
        ];

        if ($this->editingId === null) {
            $rules['secretInput'] = [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $trimmed = is_string($value) ? trim($value) : '';

                    if ($trimmed !== '' && preg_match(self::SECRET_PATTERN, $trimmed) !== 1) {
                        $fail(__('lnx-webhooks::webhooks.sources.errors.secret_invalid'));
                    }
                },
            ];
        }

        $this->validate($rules, [
            'name.required' => __('lnx-webhooks::webhooks.sources.errors.name_required'),
            'name.max' => __('lnx-webhooks::webhooks.sources.errors.name_required'),
            'slug.required' => __('lnx-webhooks::webhooks.sources.errors.slug_required'),
            'slug.alpha_dash' => __('lnx-webhooks::webhooks.sources.errors.slug_required'),
            'slug.max' => __('lnx-webhooks::webhooks.sources.errors.slug_required'),
            'slug.unique' => __('lnx-webhooks::webhooks.sources.errors.slug_unique'),
            'eventsInput.required' => __('lnx-webhooks::webhooks.sources.errors.events_required'),
        ]);

        $events = $this->parseEvents($this->eventsInput);

        if ($this->editingId !== null) {
            $source = $this->manageableSource($this->editingId);

            $source->forceFill([
                'name' => trim($this->name),
                'slug' => trim($this->slug),
                'events' => $events,
                'is_active' => $this->isActive,
            ])->save();

            Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.sources.toast.updated'));
        } else {
            $trimmedSecret = trim($this->secretInput);
            $secret = $trimmedSecret !== ''
                ? $trimmedSecret
                : app(StandardWebhookSigner::class)->generateSecret();

            WebhookSource::query()->create([
                'name' => trim($this->name),
                'slug' => trim($this->slug),
                'secret' => $secret,
                'events' => $events,
                'is_active' => $this->isActive,
            ]);

            Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.sources.toast.created'));
        }

        $this->cancelForm();
    }

    public function toggleActive(int $sourceId): void
    {
        $this->guard();

        $source = $this->manageableSource($sourceId);

        $source->forceFill([
            'is_active' => ! $source->is_active,
        ])->save();

        Flux::toast(
            variant: 'success',
            text: $source->is_active
                ? __('lnx-webhooks::webhooks.sources.toast.activated')
                : __('lnx-webhooks::webhooks.sources.toast.deactivated'),
        );
    }

    public function confirmRotateSecret(int $sourceId): void
    {
        $this->guard();

        $this->manageableSource($sourceId);

        $this->resetErrorBag();
        $this->rotateSecretInput = '';
        $this->rotatingId = $sourceId;

        Flux::modal(self::ROTATE_MODAL)->show();
    }

    public function cancelRotateSecret(): void
    {
        $this->rotatingId = null;
        $this->rotateSecretInput = '';
        $this->resetErrorBag();

        Flux::modal(self::ROTATE_MODAL)->close();
    }

    public function rotateSecret(): void
    {
        $this->guard();

        $this->validate([
            'rotateSecretInput' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $trimmed = is_string($value) ? trim($value) : '';

                    if ($trimmed !== '' && preg_match(self::SECRET_PATTERN, $trimmed) !== 1) {
                        $fail(__('lnx-webhooks::webhooks.sources.errors.secret_invalid'));
                    }
                },
            ],
        ]);

        $source = $this->rotatingId !== null
            ? WebhookSource::query()->find($this->rotatingId)
            : null;

        $trimmedSecret = trim($this->rotateSecretInput);
        $this->rotatingId = null;
        $this->rotateSecretInput = '';

        if ($source === null) {
            Flux::modal(self::ROTATE_MODAL)->close();

            return;
        }

        $this->authorize('update', $source);

        $source->forceFill([
            'secret' => $trimmedSecret !== ''
                ? $trimmedSecret
                : app(StandardWebhookSigner::class)->generateSecret(),
        ])->save();

        Flux::modal(self::ROTATE_MODAL)->close();
        Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.sources.toast.rotated'));
    }

    public function openLog(int $sourceId): void
    {
        $this->guard();

        $source = $this->manageableSource($sourceId);

        $this->logSourceId = $source->getKey();

        Flux::modal(self::LOG_MODAL)->show();
    }

    public function closeLog(): void
    {
        $this->logSourceId = null;

        Flux::modal(self::LOG_MODAL)->close();
    }

    public function retryReceipt(int $receiptId): void
    {
        $this->guard();

        $receipt = WebhookReceipt::query()
            ->whereIn('status', [ReceiptStatus::Failed->value, ReceiptStatus::Unhandled->value])
            ->find($receiptId);

        if ($receipt === null) {
            return;
        }

        $source = $receipt->source;

        if ($source === null) {
            return;
        }

        $this->authorize('update', $source);

        $receipt->forceFill([
            'status' => ReceiptStatus::Received,
            'attempts' => 0,
            'last_error' => null,
            'processed_at' => null,
        ])->save();

        ProcessWebhookReceipt::dispatch($receipt->getKey());

        Flux::toast(variant: 'success', text: __('lnx-webhooks::webhooks.sources.toast.retry_queued'));
    }

    /**
     * @return list<string>
     */
    private function parseEvents(string $input): array
    {
        $parts = preg_split('/[\r\n,]+/', $input) ?: [];

        $cleaned = array_filter(
            array_map(static fn (string $part): string => trim($part), $parts),
            static fn (string $part): bool => $part !== '',
        );

        return array_values(array_unique($cleaned));
    }

    private function guard(): void
    {
        $this->authorize('viewAny', WebhookSource::class);
    }

    private function manageableSource(int $sourceId): WebhookSource
    {
        $source = WebhookSource::query()->findOrFail($sourceId);

        $this->authorize('update', $source);

        return $source;
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->slug = '';
        $this->slugManuallyEdited = false;
        $this->eventsInput = '';
        $this->secretInput = '';
        $this->isActive = true;
    }
}
