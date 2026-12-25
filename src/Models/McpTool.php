<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Magicoli\AssistantMcpEngine\Database\Factories\McpToolFactory;

/**
 * A tool an MCP server offers (the OpenSim connector, "opensim", for now), with its family. Roles give
 * tools to assistants; an "always" tool goes to every assistant. A tool no role has goes to nobody.
 */
class McpTool extends Model
{
    /** @use HasFactory<McpToolFactory> */
    use HasFactory;

    /** The server of the tools of an avatar's connector. */
    public const OPENSIM = 'opensim';

    /** Stands for "no family" where a family name is a key. */
    public const NO_FAMILY = '_none';

    protected $fillable = ['server', 'name', 'family', 'description', 'always', 'for_visitors'];

    protected static function newFactory(): McpToolFactory
    {
        return McpToolFactory::new();
    }

    protected function casts(): array
    {
        return ['always' => 'boolean', 'for_visitors' => 'boolean'];
    }

    /** The family's name in the current language; null: tools of no family. */
    public static function familyLabel(?string $family): string
    {
        $key = 'mcp_tools.families.'.($family === null || $family === self::NO_FAMILY ? 'none' : $family);

        return __($key) === $key ? (string) $family : __($key);
    }

    /**
     * The families in use, by name in the current language.
     *
     * @return array<string, string>
     */
    public static function families(): array
    {
        return static::query()->whereNotNull('family')->distinct()->orderBy('family')->pluck('family')
            ->mapWithKeys(fn (string $family): array => [$family => static::familyLabel($family)])
            ->all();
    }

    /**
     * The names of the tools of $server a visitor's message may use (see PersonalAssistant::tools()).
     *
     * @return list<string>
     */
    public static function forVisitors(string $server = self::OPENSIM): array
    {
        return static::query()->where('server', $server)->where('for_visitors', true)->orderBy('name')->pluck('name')->all();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AssistantRole::class)->withTimestamps();
    }
}
