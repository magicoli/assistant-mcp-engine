<?php

namespace Magicoli\AssistantMcpEngine\Mcp;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Support\Facades\Route;
use Magicoli\AssistantMcpEngine\Contracts\AssistantToolGroup;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\MailAccountResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\MemoryResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\SkillResource;

/**
 * Display metadata for the ToolsWidget: a label and, where one exists, a link to fix whatever makes
 * the group inactive. The activation condition lives on each tool (HasDependency::depends()), not here.
 */
enum ToolGroup: string implements AssistantToolGroup
{
    case Base = 'base';
    case Mail = 'mail';
    case Skill = 'skill';
    case Memory = 'memory';
    case Files = 'files';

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
            self::Files => __('tools.groups.files.requirement'),
            self::Mail => __('tools.groups.mail.requirement'),
        };
    }

    /**
     * The link to this group's resource on the App panel. Null when there is no tenant (Admin
     * dashboard) or when the host has not registered the resource on its App panel.
     */
    public function configUrl(): ?string
    {
        if (! Filament::getTenant()) {
            return null;
        }

        $panel = Filament::getPanel('app');

        // The Nextcloud account is set on the assistant's own profile page.
        if ($this === self::Files) {
            return $panel->getTenantProfileUrl(['tenant' => Filament::getTenant()]);
        }

        $resource = match ($this) {
            self::Base, self::Files => null,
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
