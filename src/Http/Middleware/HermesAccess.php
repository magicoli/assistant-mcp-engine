<?php

namespace Magicoli\AssistantMcpEngine\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Symfony\Component\HttpFoundation\Response;

/**
 * A chat app's way in to one assistant (see HermesController): the assistant has it switched on, the token
 * is a person's own (never an avatar connector's), and that person owns or shares the assistant. Anything
 * else is "not found", so the app learns nothing of what exists.
 */
class HermesAccess
{
    public const OPTION = 'chat_app.enabled';

    public function handle(Request $request, Closure $next): Response
    {
        // Bound only for the actions that take it: the others get it here.
        $assistant = $request->route('assistant');

        if (is_string($assistant)) {
            $assistant = Assistant::query()->where('slug', $assistant)->first();
            $request->route()->setParameter('assistant', $assistant);
        }

        $user = $request->user();
        $abilities = (array) ($user?->currentAccessToken()?->abilities ?? []);

        if (! $assistant instanceof Assistant || ! $user || ! $assistant->option(self::OPTION)
            || in_array(AssistantAvatar::CONNECTOR_ABILITY, $abilities, true)
            || ! ($assistant->isOwnedBy($user) || $user->canAccessTenant($assistant))) {
            return self::error(404, 'not_found', 'No such assistant here.');
        }

        return $next($request);
    }

    /** The error shape chat apps read. */
    public static function error(int $status, string $code, string $message): Response
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
