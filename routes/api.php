<?php

use Illuminate\Support\Facades\Route;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarMessageController;

// An avatar's connector forwards what the avatar hears in-world and gets the reply back. Only a
// connector token of that very avatar is accepted (see AvatarMessageController).
Route::post('/api/assistants/{assistant:slug}/avatars/{avatar}/messages', AvatarMessageController::class)
    ->middleware(['api', 'auth:sanctum'])
    ->scopeBindings()
    ->name('assistant-mcp-engine.avatars.messages');
