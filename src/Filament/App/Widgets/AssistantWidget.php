<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Widgets;

use Filament\Widgets\Widget;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * The App panel's replacement for Filament's AccountWidget: shows the current Assistant (see
 * Assistant::current()) and how to connect an AI client to it (see Assistant::help()).
 */
class AssistantWidget extends Widget
{
    // protected static ?int $sort = -3;

    protected static bool $isLazy = false;

    protected string $view = 'filament.app.widgets.assistant-widget';

    public static function canView(): bool
    {
        return Assistant::current() !== null;
    }

    /** Always resolvable when canView() has already gated the widget onto the page. */
    public function getAssistant(): Assistant
    {
        return Assistant::current();
    }
}
