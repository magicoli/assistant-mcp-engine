<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantAvatarFactory;

/**
 * An OpenSim avatar of an Assistant: its grid login, the connector that keeps it connected, and how
 * it shows and behaves in-world.
 */
class AssistantAvatar extends Model
{
    /** @use HasFactory<AssistantAvatarFactory> */
    use HasFactory;

    protected $fillable = ['assistant_id', 'login_uri', 'first_name', 'last_name', 'password', 'start_location',
        'connector_url', 'connector_token', 'group_tag', 'hover_text',
        'wake_on_first_name', 'follow_up_seconds', 'spending_cap', 'enabled'];

    protected $hidden = ['password', 'connector_token'];

    protected static function newFactory(): AssistantAvatarFactory
    {
        return AssistantAvatarFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'connector_token' => 'encrypted',
            'wake_on_first_name' => 'boolean',
            'follow_up_seconds' => 'integer',
            'spending_cap' => 'decimal:2',
            'enabled' => 'boolean',
        ];
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class);
    }

    /** "First Last", the avatar's name in-world. */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }
}
