<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

/**
 * Shared by every mail tool that operates on one account: resolves it scoped to the
 * authenticated user, so a stray/foreign mail_account_id comes back as an ordinary tool
 * error the calling model can react to, rather than a 403 or another user's data.
 */
trait ResolvesMailAccount
{
    protected function resolveMailAccount(Request $request): ?AssistantMailAccount
    {
        return $this->user->mailAccounts()->find($request->integer('mail_account_id'));
    }
}
