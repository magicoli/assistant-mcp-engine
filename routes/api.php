<?php

use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarConnectionController;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarIgnoredPersonController;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarMessageController;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarToolsController;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarViewerController;
use Magicoli\AssistantMcpEngine\Http\Controllers\CameraViewerController;
use Magicoli\AssistantMcpEngine\Http\Controllers\GridNoticeController;
use Magicoli\AssistantMcpEngine\Http\Controllers\MailAttachmentUploadController;
use Magicoli\AssistantMcpEngine\Http\Controllers\TalkWebhookController;
use Magicoli\AssistantMcpEngine\Support\MailAttachmentStore;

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

// Someone who asked not to be listened to wrote to the avatar.
Route::post('/api/assistants/{assistant:slug}/avatars/{avatar}/ignored-people', AvatarIgnoredPersonController::class)
    ->middleware(['api', 'auth:sanctum'])
    ->scopeBindings()
    ->name('assistant-mcp-engine.avatars.ignored-people');

// What a grid tells of its do-not-follow list, signed with its secret.
Route::post('/api/grids/{grid}/do-not-follow', GridNoticeController::class)
    ->middleware(['api'])
    ->name('assistant-mcp-engine.grids.notices');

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
