<?php

namespace Magicoli\AssistantMcpEngine\Tests\Fixtures;

/**
 * Stands in for the host app's spatie settings class: settings() reads its properties with
 * data_get(), and blank ones fall through to config().
 */
class GeneralSettings
{
    public array $ai = [];

    public ?string $timezone = null;
}
