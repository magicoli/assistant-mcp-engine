<?php

namespace Magicoli\AssistantMcpEngine\Filament\Contracts;

/**
 * Opts a Filament page out of the panel's usual "{page title} - {brand name}" <title> tag
 * composition, replacing it outright — see the layout.base override in
 * resources/views/vendor/filament-panels for where this is read.
 */
interface HasFullPageTitle
{
    public function getFullPageTitle(): string;
}
