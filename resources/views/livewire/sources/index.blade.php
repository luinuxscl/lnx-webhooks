<section class="w-full space-y-6">
    <x-lnx-ui::page-header :title="__('lnx-webhooks::webhooks.sources.title')" :subtitle="__('lnx-webhooks::webhooks.sources.subtitle')" icon="bolt">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="openCreate">
                {{ __('lnx-webhooks::webhooks.sources.create') }}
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
        @forelse ($sources as $source)
            @php($receiveUrl = route('lnx-webhooks.receive', $source->slug))
            <div
                class="rounded-lg border border-zinc-200 p-4 dark:border-white/10"
                data-webhook-source="{{ $source->id }}"
                wire:key="webhook-source-{{ $source->id }}"
                x-data="{ copiedSecret: false, copiedUrl: false, revealed: false }"
            >
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading size="sm">
                                {{ $source->name }}
                            </flux:heading>

                            <flux:badge color="zinc" size="sm">{{ $source->slug }}</flux:badge>

                            @if ($source->is_active)
                                <flux:badge color="emerald" size="sm">{{ __('lnx-webhooks::webhooks.sources.status.active') }}</flux:badge>
                            @else
                                <flux:badge color="zinc" size="sm">{{ __('lnx-webhooks::webhooks.sources.status.inactive') }}</flux:badge>
                            @endif
                        </div>

                        <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                            {{ __('lnx-webhooks::webhooks.sources.events', [
                                'count' => count($source->events ?? []),
                                'events' => collect($source->events ?? [])->implode(', '),
                            ]) }}
                        </flux:text>

                        <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                            @if ($source->last_received_at !== null)
                                {{ __('lnx-webhooks::webhooks.sources.last_received', ['date' => $source->last_received_at->isoFormat('L LT')]) }}
                            @else
                                {{ __('lnx-webhooks::webhooks.sources.never_received') }}
                            @endif
                        </flux:text>
                    </div>
                </div>

                <div class="mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('lnx-webhooks::webhooks.sources.receive_url') }}</flux:text>

                    <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
                        <code class="break-all font-mono text-xs text-zinc-700 dark:text-zinc-300">{{ $receiveUrl }}</code>

                        <button
                            type="button"
                            class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                            x-on:click="navigator.clipboard?.writeText(@js($receiveUrl)).then(() => { copiedUrl = true; setTimeout(() => copiedUrl = false, 1500); })"
                        >
                            <span x-show="! copiedUrl">{{ __('lnx-webhooks::webhooks.sources.copy') }}</span>
                            <span x-show="copiedUrl" x-cloak>{{ __('lnx-webhooks::webhooks.sources.copied') }}</span>
                        </button>
                    </div>
                </div>

                <div class="mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('lnx-webhooks::webhooks.sources.secret') }}</flux:text>

                    <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
                        <code class="break-all font-mono text-xs text-zinc-700 dark:text-zinc-300">
                            <span x-show="revealed" x-cloak>{{ $source->secret }}</span>
                            <span x-show="! revealed">••••••••••••••••</span>
                        </code>

                        <div class="flex items-center gap-3">
                            <button
                                type="button"
                                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                                x-on:click="revealed = ! revealed"
                            >
                                <span x-show="! revealed">{{ __('lnx-webhooks::webhooks.sources.reveal') }}</span>
                                <span x-show="revealed" x-cloak>{{ __('lnx-webhooks::webhooks.sources.hide') }}</span>
                            </button>

                            <button
                                type="button"
                                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                                x-on:click="navigator.clipboard?.writeText(@js($source->secret)).then(() => { copiedSecret = true; setTimeout(() => copiedSecret = false, 1500); })"
                            >
                                <span x-show="! copiedSecret">{{ __('lnx-webhooks::webhooks.sources.copy') }}</span>
                                <span x-show="copiedSecret" x-cloak>{{ __('lnx-webhooks::webhooks.sources.copied') }}</span>
                            </button>

                            <flux:button size="sm" variant="danger" wire:click="confirmRotateSecret({{ $source->id }})">
                                {{ __('lnx-webhooks::webhooks.sources.rotate') }}
                            </flux:button>
                        </div>
                    </div>

                    <flux:text class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('lnx-webhooks::webhooks.sources.secret_hint') }}
                    </flux:text>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <flux:button size="sm" variant="ghost" wire:click="openEdit({{ $source->id }})">
                        {{ __('lnx-webhooks::webhooks.sources.actions.edit') }}
                    </flux:button>

                    <flux:button size="sm" variant="ghost" wire:click="openLog({{ $source->id }})">
                        {{ __('lnx-webhooks::webhooks.sources.log') }}
                    </flux:button>

                    <flux:button size="sm" variant="ghost" wire:click="toggleActive({{ $source->id }})">
                        {{ $source->is_active ? __('lnx-webhooks::webhooks.sources.deactivate') : __('lnx-webhooks::webhooks.sources.activate') }}
                    </flux:button>
                </div>
            </div>
        @empty
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                <flux:text class="font-medium">{{ __('lnx-webhooks::webhooks.sources.empty') }}</flux:text>
                <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('lnx-webhooks::webhooks.sources.empty_help') }}
                </flux:text>
            </div>
        @endforelse
    </div>

    <flux:modal name="webhook-source-form" class="md:max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">
                {{ $editingId !== null ? __('lnx-webhooks::webhooks.sources.edit_title') : __('lnx-webhooks::webhooks.sources.create_title') }}
            </flux:heading>

            <flux:input
                wire:model.live="name"
                :label="__('lnx-webhooks::webhooks.sources.fields.name')"
                :placeholder="__('lnx-webhooks::webhooks.sources.fields.name_placeholder')"
                required
            />

            <div>
                <flux:input
                    wire:model="slug"
                    :label="__('lnx-webhooks::webhooks.sources.fields.slug')"
                    required
                />
                <flux:text class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('lnx-webhooks::webhooks.sources.fields.slug_hint') }}
                </flux:text>
            </div>

            <div>
                <flux:textarea
                    wire:model="eventsInput"
                    :label="__('lnx-webhooks::webhooks.sources.fields.events')"
                    :placeholder="__('lnx-webhooks::webhooks.sources.fields.events_placeholder')"
                    rows="3"
                    required
                />
                <flux:text class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('lnx-webhooks::webhooks.sources.fields.events_hint') }}
                </flux:text>
            </div>

            @if ($editingId === null)
                <div>
                    <flux:input
                        wire:model="secretInput"
                        :label="__('lnx-webhooks::webhooks.sources.fields.secret')"
                        :placeholder="__('lnx-webhooks::webhooks.sources.fields.secret_placeholder')"
                    />
                    <flux:text class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('lnx-webhooks::webhooks.sources.fields.secret_hint') }}
                    </flux:text>
                </div>
            @endif

            <flux:checkbox wire:model="isActive" :label="__('lnx-webhooks::webhooks.sources.fields.active')" />

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="cancelForm">
                    {{ __('lnx-webhooks::webhooks.sources.actions.cancel') }}
                </flux:button>
                <flux:button type="submit" variant="primary">
                    {{ __('lnx-webhooks::webhooks.sources.actions.save') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="webhook-source-rotate" class="md:max-w-md">
        <form wire:submit="rotateSecret" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('lnx-webhooks::webhooks.sources.rotate_title') }}</flux:heading>
                <flux:text class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('lnx-webhooks::webhooks.sources.rotate_description') }}
                </flux:text>
            </div>

            <flux:input
                wire:model="rotateSecretInput"
                :label="__('lnx-webhooks::webhooks.sources.rotate_secret_label')"
                :placeholder="__('lnx-webhooks::webhooks.sources.rotate_secret_placeholder')"
            />

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="cancelRotateSecret">
                    {{ __('lnx-webhooks::webhooks.sources.actions.cancel') }}
                </flux:button>
                <flux:button type="submit" variant="danger">
                    {{ __('lnx-webhooks::webhooks.sources.rotate_confirm') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="webhook-source-log" class="md:max-w-lg">
        @if ($logSource !== null)
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('lnx-webhooks::webhooks.sources.log_title') }}</flux:heading>
                    <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $logSource->name }} ({{ $logSource->slug }})
                    </flux:text>
                </div>

                @if ($receipts->isEmpty())
                    <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('lnx-webhooks::webhooks.sources.log_empty') }}</flux:text>
                @else
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ __('lnx-webhooks::webhooks.sources.log_columns.receipt') }}</flux:table.column>
                            <flux:table.column>{{ __('lnx-webhooks::webhooks.sources.log_columns.status') }}</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($receipts as $receipt)
                                <flux:table.row :key="$receipt->id">
                                    <flux:table.cell>
                                        <div class="space-y-1">
                                            <span class="block break-all font-mono text-xs">{{ $receipt->type }}</span>
                                            <span class="block break-all font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $receipt->message_id }}</span>

                                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">
                                                {{ $receipt->created_at?->isoFormat('L LT') }}
                                                · {{ __('lnx-webhooks::webhooks.sources.attempts', ['count' => $receipt->attempts]) }}
                                                @if ($receipt->processed_at !== null)
                                                    · {{ __('lnx-webhooks::webhooks.sources.processed_at', ['date' => $receipt->processed_at->isoFormat('L LT')]) }}
                                                @endif
                                            </span>

                                            @if ($receipt->last_error !== null)
                                                <span class="block break-all text-xs text-red-600 dark:text-red-400">
                                                    {{ $receipt->last_error }}
                                                </span>
                                            @endif
                                        </div>
                                    </flux:table.cell>

                                    <flux:table.cell>
                                        <div class="flex flex-col items-start gap-2">
                                            <flux:badge :color="$this->receiptStatusColor($receipt->status)" size="sm">
                                                {{ __('lnx-webhooks::webhooks.sources.status.'.$receipt->status->value) }}
                                            </flux:badge>

                                            @if (in_array($receipt->status, [\Luinuxscl\LnxWebhooks\Enums\ReceiptStatus::Failed, \Luinuxscl\LnxWebhooks\Enums\ReceiptStatus::Unhandled], true))
                                                <flux:button size="sm" variant="ghost" wire:click="retryReceipt({{ $receipt->id }})">
                                                    {{ __('lnx-webhooks::webhooks.sources.retry') }}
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
                    <flux:button variant="ghost" wire:click="closeLog">{{ __('lnx-webhooks::webhooks.sources.actions.close') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
