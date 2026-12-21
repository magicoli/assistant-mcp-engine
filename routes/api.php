<?php

use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarConnectionController;
use Magicoli\AssistantMcpEngine\Http\Controllers\AvatarMessageController;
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

// The content of a file to attach to a mail, PUT to the signed URL request_mail_attachment_upload
// gave: the signature is the only credential, so an agent's shell can upload with plain curl.
Route::put('/api/mail-attachments/{upload}', MailAttachmentUploadController::class)
    ->middleware(['api', ValidateSignature::class])
    ->name(MailAttachmentStore::ROUTE);

// Nextcloud Talk webhook bot of an assistant: signed by Talk with the bot's secret (TalkBot).
Route::post('/api/talk/{assistant}', TalkWebhookController::class)
    ->middleware('api')
    ->name('talk.webhook');
