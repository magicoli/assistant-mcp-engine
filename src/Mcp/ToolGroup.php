<?php

namespace Magicoli\AssistantMcpEngine\Mcp;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Support\Facades\Route;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\MailAccountResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\MemoryResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\SkillResource;

/**
 * Purely display metadata for the ToolsWidget — a label and, where one exists, a link
 * to go fix whatever's making the group inactive. The actual condition lives on each
 * tool itself via HasDependency::depends(), not here: a future tool depending on "the
 * mail tool" being active checks that tool's own isActive() directly (any object with
 * HasDependency exposes it), it doesn't need this enum to know the condition too.
 */
enum ToolGroup: string
{
    case Base = 'base';
    case Mail = 'mail';
    case Skill = 'skill';
    case Memory = 'memory';

    public function label(): string
    {
        return __("tools.groups.{$this->value}.label");
    }

    /**
     * A static caption shown under the group's own label, always — unlike a tool's own
     * unmetReason() (dynamic, only surfaced once a dependency actually isn't met), this
     * names the structural requirement regardless of current state.
     */
    public function requirement(): ?string
    {
        return match ($this) {
            self::Base, self::Skill, self::Memory => null,
            self::Mail => __('tools.groups.mail.requirement'),
        };
    }

    /**
     * No tenant on the Admin dashboard (an admin isn't necessarily scoped to one
     * Assistant), and MailAccountResource only exists on the App panel — both must be
     * guarded explicitly, not left to getUrl()'s own "current panel" default, which
     * resolves to whichever panel is currently rendering and would throw on Admin.
     *
     * Also guarded against the resource simply not being registered on that panel: a host
     * app's App panel discovers its own Filament/Resources directory, not this package's -
     * these three only exist there if the host also registers them itself. Skipping the
     * link (rather than crashing with "Route [...] not defined") lets a host adopt this
     * engine's tools incrementally, one Filament resource at a time.
     */
    public function configUrl(): ?string
    {
        if (! Filament::getTenant()) {
            return null;
        }

        $panel = Filament::getPanel('app');
        $resource = match ($this) {
            self::Base => null,
            self::Mail => MailAccountResource::class,
            self::Skill => SkillResource::class,
            self::Memory => MemoryResource::class,
        };

        if (! $resource || ! Route::has($resource::getRouteBaseName($panel).'.index')) {
            return null;
        }

        /** @var class-string<Resource> $resource */
        return $resource::getUrl(panel: 'app', tenant: Filament::getTenant());
    }
}
