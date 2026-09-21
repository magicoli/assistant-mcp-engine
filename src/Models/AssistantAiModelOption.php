<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantAiModelOptionFactory;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;

/**
 * One named provider/model pair an admin curated for the app to pick from: the list is the app's AI
 * configuration. Exactly one row is the app default and exactly one the app failover; both stay
 * pickable regardless of 'is_available', which only governs the other rows.
 */
class AssistantAiModelOption extends Model
{
    /** @use HasFactory<AssistantAiModelOptionFactory> */
    use HasFactory;

    protected $fillable = ['label', 'provider', 'model', 'is_available'];

    protected static function newFactory(): AssistantAiModelOptionFactory
    {
        return AssistantAiModelOptionFactory::new();
    }

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_failover' => 'boolean',
            'is_available' => 'boolean',
        ];
    }

    protected function displayLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->label ?: "{$this->providerLabel()} / {$this->model}",
        );
    }

    private function providerLabel(): string
    {
        return AiProviderOptions::options()[$this->provider] ?? $this->provider;
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first();
    }

    public static function failoverOption(): ?self
    {
        return static::where('is_failover', true)->first();
    }

    /**
     * Every row an assistant/user can pick as their OWN override — is_available, plus the
     * default/failover rows even when an admin left them out of that flag.
     */
    public static function availableForAssistants(): Builder
    {
        return static::where('is_available', true)
            ->orWhere('is_default', true)
            ->orWhere('is_failover', true);
    }

    /**
     * Unsets any other row's is_default first, in a transaction, so the table never holds zero defaults or
     * two. forceFill() because is_default is not mass-assignable: this is the one place allowed to set it.
     */
    public function markAsDefault(): void
    {
        DB::transaction(function (): void {
            static::where('id', '!=', $this->id)->where('is_default', true)->update(['is_default' => false]);
            $this->forceFill(['is_default' => true])->save();
        });
    }

    public function markAsFailover(): void
    {
        DB::transaction(function (): void {
            static::where('id', '!=', $this->id)->where('is_failover', true)->update(['is_failover' => false]);
            $this->forceFill(['is_failover' => true])->save();
        });
    }
}
