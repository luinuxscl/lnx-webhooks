<?php

use Illuminate\Support\Facades\Route;
use Luinuxscl\LnxWebhooks\Livewire\Endpoints\Index as EndpointsIndex;
use Luinuxscl\LnxWebhooks\Livewire\Sources\Index as SourcesIndex;

Route::middleware(['web', 'auth', 'can:lnx-webhooks.manage'])->prefix('webhooks')->name('lnx-webhooks.')->group(function (): void {
    Route::livewire('/', EndpointsIndex::class)->name('endpoints')->menu([
        'label' => 'lnx-webhooks::webhooks.menu.webhooks',
        'icon' => 'bolt',
        'audiences' => ['root', 'admin'],
        'auto' => true,
    ]);

    Route::livewire('sources', SourcesIndex::class)->name('sources');
});
