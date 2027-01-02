<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Magicoli\AssistantMcpEngine\Models\AssistantGrid;
use StandardWebhooks\Exception\WebhookSigningException;
use StandardWebhooks\Exception\WebhookVerificationException;
use StandardWebhooks\Webhook;

/**
 * POST /api/grids/{grid}/do-not-follow: what a grid tells of its do-not-follow list, signed as Standard Webhooks
 * asks with the secret the grid gave (see AssistantGrid). Anything else than 2xx, and the grid says it again later.
 */
class GridNoticeController
{
    public function __invoke(Request $request, string $grid): Response
    {
        $grid = AssistantGrid::query()->where('slug', $grid)->first();

        abort_unless($grid, 404);

        try {
            $notice = (new Webhook($grid->secret))->verify($request->getContent(), [
                'webhook-id' => (string) $request->header('webhook-id'),
                'webhook-timestamp' => (string) $request->header('webhook-timestamp'),
                'webhook-signature' => (string) $request->header('webhook-signature'),
            ]);
        } catch (WebhookVerificationException|WebhookSigningException) {
            abort(401);
        }

        $grid->notice((string) ($notice['type'] ?? ''), (array) ($notice['data'] ?? []), Carbon::parse($notice['timestamp'] ?? 'now'));

        return response()->noContent();
    }
}
