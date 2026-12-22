<?php

use Illuminate\Support\Facades\Route;
use Magicoli\AssistantMcpEngine\Http\Controllers\ViewerEyesAuthController;

// The web server asks here before it serves a viewer's live view to the browser.
Route::get('/eyes-auth', ViewerEyesAuthController::class)
    ->middleware('web')
    ->name('assistant-mcp-engine.eyes.auth');
