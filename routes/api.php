<?php

use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarConnectionController;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarMessageController;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarToolsController;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarViewerController;
use Magicoli\AssistantMcpEngine\Http\Controllers\CameraViewerController;
use Magicoli\AssistantMcpEngine\Http\Controllers\MailAttachmentUploadController;
use Magicoli\AssistantMcpEngine\Http\Controllers\TalkWebhookController;
use Magicoli\AssistantMcpEngine\Support\MailAttachmentStore;
use Magicoli\AssistantMcpEngine\Http\Controllers\Hermes\HermesController;
use Magicoli\AssistantMcpEngine\Http\Middleware\ExpectsJson;
use Magicoli\AssistantMcpEngine\Http\Middleware\HermesAccess;

// An avatar's connector forwards what the avatar hears in-world and gets the reply back. Only a
// connector token of that very avatar is accepted (see AvatarMessageController).
Route::post('/api/assistants/{assistant:slug}/avatars/{avatar}/messages', AvatarMessageController::class)
    ->middleware(['api', 'auth:sanctum'])
    ->scopeBindings()
    ->name('assistant-mcp-engine.avatars.messages');

// The avatar's login and in-world settings, read by its connector at start.
Route::get('/api/assistants/{assistant:slug}/avatars/{avatar}/connection', AvatarConnectionController::class)
    ->middleware(['api', 'auth:sanctum'])
    ->scopeBindings()
    ->name('assistant-mcp-engine.avatars.connection');

// The tools the avatar's connector offers, from the assistant's roles, read by the connector at start
// and on reload; with a POST, the connector also lists every tool it has.
Route::match(['get', 'post'], '/api/assistants/{assistant:slug}/avatars/{avatar}/tools', AvatarToolsController::class)
    ->middleware(['api', 'auth:sanctum'])
    ->scopeBindings()
    ->name('assistant-mcp-engine.avatars.tools');

// The avatar's viewer says it is there and what it offers (live view, HUD door, commands), at start and
// every few minutes, with the same connector token.
Route::put('/api/assistants/{assistant:slug}/avatars/{avatar}/viewer', AvatarViewerController::class)
    ->middleware(['api', 'auth:sanctum'])
    ->scopeBindings()
    ->name('assistant-mcp-engine.avatars.viewer');

// The same for a shared camera, with its own announce token.
Route::put('/api/cameras/{camera}/viewer', CameraViewerController::class)
    ->middleware(['api', 'auth:sanctum'])
    ->name('assistant-mcp-engine.cameras.viewer');

// The content of a file to attach to a mail, PUT to the signed URL request_mail_attachment_upload
// gave: the signature is the only credential, so an agent's shell can upload with plain curl.
Route::put('/api/mail-attachments/{upload}', MailAttachmentUploadController::class)
    ->middleware(['api', ValidateSignature::class])
    ->name(MailAttachmentStore::ROUTE);

// Nextcloud Talk webhook bot of an assistant: signed by Talk with the bot's secret (TalkBot).
Route::post('/api/talk/{assistant}', TalkWebhookController::class)
    ->middleware('api')
    ->name('talk.webhook');

// A chat app (Conduit's Hermes connection) talking to one assistant: base URL /api/hermes/{assistant}, with a
// person's own token. Off unless the assistant switches it on (see HermesAccess, HermesController).
Route::prefix('/api/hermes/{assistant:slug}')
    ->middleware(['api', ExpectsJson::class, 'auth:sanctum', HermesAccess::class])
    ->controller(HermesController::class)
    ->name('assistant-mcp-engine.hermes.')
    ->group(function (): void {
        Route::get('/health', 'health')->name('health');
        Route::get('/v1/capabilities', 'capabilities')->name('capabilities');
        Route::get('/v1/toolsets', 'emptyList')->name('toolsets');
        Route::get('/v1/skills', 'emptyList')->name('skills');
        Route::get('/v1/models', 'models')->name('models');
        Route::get('/api/sessions', 'sessions')->name('sessions');
        Route::post('/api/sessions', 'createSession')->name('sessions.create');
        Route::get('/api/sessions/{session}', 'session')->name('sessions.show');
        Route::patch('/api/sessions/{session}', 'updateSession')->name('sessions.update');
        Route::delete('/api/sessions/{session}', 'deleteSession')->name('sessions.delete');
        Route::get('/api/sessions/{session}/messages', 'messages')->name('sessions.messages');
        Route::post('/v1/runs', 'startRun')->name('runs.create');
        Route::get('/v1/runs/{run}', 'run')->name('runs.show');
        Route::get('/v1/runs/{run}/events', 'events')->name('runs.events');
        Route::post('/v1/runs/{run}/stop', 'stopRun')->name('runs.stop');
        Route::post('/v1/responses', 'responses')->name('responses');
    });
