<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Illuminate\Support\Facades\DB;

/** Keeps the domains of the links a person gave, for the next turns (column web_fetch_domains). */
trait KeepsWebFetchDomains
{
    /** @param  list<string>  $domains */
    public function keepWebFetchDomains(array $domains): void
    {
        if (array_diff($domains, $this->web_fetch_domains ?? []) === []) {
            return;
        }

        DB::transaction(function () use ($domains): void {
            $row = static::query()->lockForUpdate()->find($this->getKey());
            $row->update(['web_fetch_domains' => array_values(array_unique([...($row->web_fetch_domains ?? []), ...$domains]))]);
        });
        $this->refresh();
    }
}
