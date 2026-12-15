<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

/**
 * Shared by every mail tool: only the user's accounts shared with the current assistant
 * exist for it, so any other mail_account_id comes back as an ordinary tool error.
 */
trait ResolvesMailAccount
{
    /** @return Builder<AssistantMailAccount> */
    protected function availableMailAccounts(): Builder
    {
        return AssistantMailAccount::forContext($this->user, $this->assistant);
    }

    protected function resolveMailAccount(Request $request): ?AssistantMailAccount
    {
        return $this->availableMailAccounts()->find($request->integer('mail_account_id'));
    }

    protected function unknownMailAccount(Request $request): Response
    {
        return Response::error("No mail account with id {$request->integer('mail_account_id')} is available to this assistant. Use an id from list_mail_accounts.");
    }
}
