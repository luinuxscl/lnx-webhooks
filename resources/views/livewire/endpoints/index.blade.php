<section class="w-full space-y-6">
    <x-lnx-ui::page-header :title="__('lnx-webhooks::webhooks.endpoints.title')" :subtitle="__('lnx-webhooks::webhooks.endpoints.subtitle')" icon="bolt">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="openCreate">
                {{ __('lnx-webhooks::webhooks.endpoints.create') }}
            </flux:button>
        </x-slot:actions>
    </x-lnx-ui::page-header>

    <flux:navbar class="border-b border-zinc-200 dark:border-white/10">
        <flux:navbar.item :href="route('lnx-webhooks.endpoints')" :current="request()->routeIs('lnx-webhooks.endpoints')" wire:navigate>
            {{ __('lnx-webhooks::webhooks.tabs.outbound') }}
        </flux:navbar.item>
        <flux:navbar.item :href="route('lnx-webhooks.sources')" :current="request()->routeIs('lnx-webhooks.sources')" wire:navigate>
            {{ __('lnx-webhooks::webhooks.tabs.inbound') }}
        </flux:navbar.item>
    </flux:navbar>

    <div class="space-y-4">
        @forelse ($endpoints as $endpoint)
            <div
                class="rounded-lg border border-zinc-200 p-4 dark:border-white/10"
                data-webhook="{{ $endpoint->id }}"
                wire:key="webhook-{{ $endpoint->id }}"
                x-data="{ copied: false, revealed: false }"
            >
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading size="sm">
                                <span class="break-all">{{ $endpoint->url }}</span>
                            </flux:heading>

                            @if ($endpoint->is_active)
                                <flux:badge color="emerald" size="sm">{{ __('lnx-webhooks::webhooks.endpoints.status.active') }}</flux:badge>
                            @else
                                <flux:badge color="zinc" size="sm">{{ __('lnx-webhooks::webhooks.endpoints.status.inactive') }}</flux:badge>
                            @endif
                        </div>

                        @if ($endpoint->description !== null && $endpoint->description !== '')
                            <flux:text class="mt-1 block text-sm text-zinc-600 dark:text-zinc-300">
                                {{ $endpoint->description }}
                            </flux:text>
                        @endif

                        <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                            {{ __('lnx-webhooks::webhooks.endpoints.events', [
                                'count' => count($endpoint->events ?? []),
                                'events' => collect($endpoint->events ?? [])->implode(', '),
                            ]) }}
                        </flux:text>

                        <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                            @if ($endpoint->last_delivered_at !== null)
                                {{ __('lnx-webhooks::webhooks.endpoints.last_delivery', ['date' => $endpoint->last_delivered_at->isoFormat('L LT')]) }}
                            @else
                                {{ __('lnx-webhooks::webhooks.endpoints.never_delivered') }}
                            @endif
                        </flux:text>

                        @if ($endpoint->disabled_at !== null)
                            <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                                {{ __('lnx-webhooks::webhooks.endpoints.disabled_at', ['date' => $endpoint->disabled_at->isoFormat('L LT')]) }}
                            </flux:text>
                        @endif

                        @if ($endpoint->last_error !== null)
                            <flux:text class="mt-1 block text-sm text-red-600 dark:text-red-400">
                                {{ __('lnx-webhooks::webhooks.endpoints.last_error', ['error' => $endpoint->last_error]) }}
                            </flux:text>
                        @endif
                    </div>
                </div>

                <div class="mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('lnx-webhooks::webhooks.endpoints.secret') }}</flux:text>

                    <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
                        <code class="break-all font-mono text-xs text-zinc-700 dark:text-zinc-300">
                            <span x-show="revealed" x-cloak>{{ $endpoint->secret }}</span>
                            <span x-show="! revealed">••••••••••••••••</span>
                        </code>

                        <div class="flex items-center gap-3">
                            <button
                                type="button"
                                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                                x-on:click="revealed = ! revealed"
                            >
                                <span x-show="! revealed">{{ __('lnx-webhooks::webhooks.endpoints.reveal') }}</span>
                                <span x-show="revealed" x-cloak>{{ __('lnx-webhooks::webhooks.endpoints.hide') }}</span>
                            </button>

                            <button
                                type="button"
                                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                                x-on:click="navigator.clipboard?.writeText(@js($endpoint->secret)).then(() => { copied = true; setTimeout(() => copied = false, 1500); })"
                            >
                                <span x-show="! copied">{{ __('lnx-webhooks::webhooks.endpoints.copy') }}</span>
                                <span x-show="copied" x-cloak>{{ __('lnx-webhooks::webhooks.endpoints.copied') }}</span>
                            </button>

                            <flux:button size="sm" variant="danger" wire:click="confirmRotateSecret({{ $endpoint->id }})">
                                {{ __('lnx-webhooks::webhooks.endpoints.rotate') }}
                            </flux:button>
                        </div>
                    </div>

                    <flux:text class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('lnx-webhooks::webhooks.endpoints.secret_hint') }}
                    </flux:text>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <flux:button size="sm" variant="ghost" wire:click="openEdit({{ $endpoint->id }})">
                        {{ __('lnx-webhooks::webhooks.endpoints.actions.edit') }}
                    </flux:button>

                    <flux:button size="sm" variant="ghost" wire:click="ping({{ $endpoint->id }})">
                        {{ __('lnx-webhooks::webhooks.endpoints.ping') }}
                    </flux:button>

                    <flux:button size="sm" variant="ghost" wire:click="openLog({{ $endpoint->id }})">
                        {{ __('lnx-webhooks::webhooks.endpoints.log') }}
                    </flux:button>

                    <flux:button size="sm" variant="ghost" wire:click="toggleActive({{ $endpoint->id }})">
                        {{ $endpoint->is_active ? __('lnx-webhooks::webhooks.endpoints.deactivate') : __('lnx-webhooks::webhooks.endpoints.activate') }}
                    </flux:button>
                </div>
            </div>
        @empty
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                <flux:text class="font-medium">{{ __('lnx-webhooks::webhooks.endpoints.empty') }}</flux:text>
                <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('lnx-webhooks::webhooks.endpoints.empty_help') }}
                </flux:text>
            </div>
        @endforelse
    </div>

    <flux:modal name="webhook-endpoint-form" class="md:max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">
                {{ $editingId !== null ? __('lnx-webhooks::webhooks.endpoints.edit_title') : __('lnx-webhooks::webhooks.endpoints.create_title') }}
            </flux:heading>

            <flux:callout icon="exclamation-triangle">
                <flux:callout.text>{{ __('lnx-webhooks::webhooks.endpoints.instance_warning') }}</flux:callout.text>
            </flux:callout>

            <flux:input wire:model="url" :label="__('lnx-webhooks::webhooks.endpoints.fields.url')" type="url" placeholder="https://" required />

            <flux:input wire:model="description" :label="__('lnx-webhooks::webhooks.endpoints.fields.description')" :placeholder="__('lnx-webhooks::webhooks.endpoints.fields.description_placeholder')" />

            <div class="space-y-4">
                <flux:heading size="sm">{{ __('lnx-webhooks::webhooks.endpoints.fields.events') }}</flux:heading>

                @foreach ($eventGroups as $package => $events)
                    <div>
                        <flux:text class="text-sm font-medium">{{ ucfirst($package) }}</flux:text>

                        <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @foreach ($events as $type => $definition)
                                <flux:checkbox wire:key="event-{{ $type }}" wire:model="selectedEvents" value="{{ $type }}" :label="__($definition['label'])" />
                            @endforeach
                        </div>
                    </div>
                @endforeach

                @error('selectedEvents')
                    <flux:text class="text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
                @enderror
            </div>

            <flux:checkbox wire:model="isActive" :label="__('lnx-webhooks::webhooks.endpoints.fields.active')" />

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="cancelForm">
                    {{ __('lnx-webhooks::webhooks.endpoints.actions.cancel') }}
                </flux:button>
                <flux:button type="submit" variant="primary">
                    {{ __('lnx-webhooks::webhooks.endpoints.actions.save') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="webhook-endpoint-rotate" class="md:max-w-md">
        <form wire:submit="rotateSecret" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('lnx-webhooks::webhooks.endpoints.rotate_title') }}</flux:heading>
                <flux:text class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('lnx-webhooks::webhooks.endpoints.rotate_description') }}
                </flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="cancelRotateSecret">
                    {{ __('lnx-webhooks::webhooks.endpoints.actions.cancel') }}
                </flux:button>
                <flux:button type="submit" variant="danger">
                    {{ __('lnx-webhooks::webhooks.endpoints.rotate_confirm') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="webhook-endpoint-log" class="md:max-w-lg">
        @if ($logEndpoint !== null)
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('lnx-webhooks::webhooks.endpoints.log_title') }}</flux:heading>
                    <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                        <span class="break-all">{{ $logEndpoint->url }}</span>
                    </flux:text>
                </div>

                @if ($deliveries->isEmpty())
                    <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('lnx-webhooks::webhooks.endpoints.log_empty') }}</flux:text>
                @else
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ __('lnx-webhooks::webhooks.endpoints.log_columns.delivery') }}</flux:table.column>
                            <flux:table.column>{{ __('lnx-webhooks::webhooks.endpoints.log_columns.status') }}</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($deliveries as $delivery)
                                <flux:table.row :key="$delivery->id">
                                    <flux:table.cell>
                                        <div class="space-y-1">
                                            <span class="block break-all font-mono text-xs">{{ $delivery->type }}</span>

                                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">
                                                {{ $delivery->created_at?->isoFormat('L LT') }}
                                                @if ($delivery->response_code !== null)
                                                    · HTTP {{ $delivery->response_code }}
                                                @endif
                                                @if ($delivery->duration_ms !== null)
                                                    · {{ __('lnx-webhooks::webhooks.endpoints.duration', ['ms' => $delivery->duration_ms]) }}
                                                @endif
                                            </span>

                                            @if ($delivery->last_error !== null)
                                                <span class="block break-all text-xs text-red-600 dark:text-red-400">
                                                    {{ $delivery->last_error }}
                                                </span>
                                            @endif
                                        </div>
                                    </flux:table.cell>

                                    <flux:table.cell>
                                        <div class="flex flex-col items-start gap-2">
                                            <flux:badge :color="$this->deliveryStatusColor($delivery->status)" size="sm">
                                                {{ __('lnx-webhooks::webhooks.endpoints.status.'.$delivery->status->value) }}
                                            </flux:badge>

                                            @if ($delivery->status === \Luinuxscl\LnxWebhooks\Enums\DeliveryStatus::Failed)
                                                <flux:button size="sm" variant="ghost" wire:click="retryDelivery({{ $delivery->id }})">
                                                    {{ __('lnx-webhooks::webhooks.endpoints.retry') }}
                                                </flux:button>
                                            @endif
                                        </div>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif

                <div class="flex justify-end">
                    <flux:button variant="ghost" wire:click="closeLog">{{ __('lnx-webhooks::webhooks.endpoints.actions.close') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
