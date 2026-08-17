<?php

namespace Magicoli\AssistantMcpEngine\Support;

class TimezoneOptions
{
    /**
     * Every IANA timezone identifier PHP knows about, for a timezone Select field.
     *
     * @return array<string, string> identifier => label
     */
    public static function options(): array
    {
        return collect(\DateTimeZone::listIdentifiers())
            ->mapWithKeys(fn (string $id): array => [$id => str_replace('_', ' ', $id)])
            ->all();
    }
}
