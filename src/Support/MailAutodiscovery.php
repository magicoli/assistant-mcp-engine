<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;

/**
 * Real per-domain discovery — unlike MailProviderPresets' static table, this actually
 * asks the domain. Two mechanisms, tried in order:
 *
 * 1. RFC 6186 DNS SRV records (_imaps._tcp.<domain>, _submission._tcp.<domain>) — what
 *    mailcow and most self-hosted stacks publish alongside their MX records.
 * 2. Mozilla/Thunderbird autoconfig XML, at the two URLs the standard defines
 *    (autoconfig.<domain>, then <domain>/.well-known/autoconfig/...) — also served out
 *    of the box by mailcow and most self-hosted webmail stacks.
 *
 * Both are genuine network lookups with their own latency and failure modes, which is
 * exactly why MailAccountForm only reaches this after MailProviderPresets' offline
 * table comes up empty, and why every result here still only fills fields that are
 * still blank — a wrong guess is always one keystroke away from being overwritten by
 * hand, on either path.
 */
class MailAutodiscovery
{
    /**
     * @return array{imap_host: string, imap_port: int, imap_encryption: string, smtp_host: string, smtp_port: int, smtp_encryption: string}|null
     */
    public function forDomain(string $domain): ?array
    {
        return $this->fromDns($domain) ?? $this->fromAutoconfig($domain);
    }

    /**
     * @return array{imap_host: string, imap_port: int, imap_encryption: string, smtp_host: string, smtp_port: int, smtp_encryption: string}|null
     */
    protected function fromDns(string $domain): ?array
    {
        $imap = $this->srv("_imaps._tcp.{$domain}");
        $smtp = $this->srv("_submission._tcp.{$domain}");

        if (! $imap && ! $smtp) {
            return null;
        }

        return [
            'imap_host' => $imap['target'] ?? "imap.{$domain}",
            'imap_port' => $imap['port'] ?? 993,
            // Protocol convention tied to the SRV service name itself, not a guess:
            // _imaps implies implicit TLS, _submission (RFC 6186) implies STARTTLS.
            'imap_encryption' => 'ssl',
            'smtp_host' => $smtp['target'] ?? "smtp.{$domain}",
            'smtp_port' => $smtp['port'] ?? 587,
            'smtp_encryption' => 'tls',
        ];
    }

    /**
     * @return array{target: string, port: int}|null
     */
    protected function srv(string $recordName): ?array
    {
        try {
            $records = @dns_get_record($recordName, DNS_SRV);
        } catch (Throwable) {
            return null;
        }

        $record = collect($records ?: [])->sortBy('pri')->first();

        if (! $record || blank($record['target'] ?? null)) {
            return null;
        }

        return [
            'target' => rtrim($record['target'], '.'),
            'port' => (int) ($record['port'] ?? 0) ?: null,
        ];
    }

    /**
     * @return array{imap_host: string, imap_port: int, imap_encryption: string, smtp_host: string, smtp_port: int, smtp_encryption: string}|null
     */
    protected function fromAutoconfig(string $domain): ?array
    {
        foreach ([
            "https://autoconfig.{$domain}/mail/config-v1.1.xml",
            "https://{$domain}/.well-known/autoconfig/mail/config-v1.1.xml",
        ] as $url) {
            try {
                $response = Http::timeout(3)->get($url);
            } catch (Throwable) {
                continue;
            }

            if (! $response->ok()) {
                continue;
            }

            if ($settings = $this->parseAutoconfigXml($response->body())) {
                return $settings;
            }
        }

        return null;
    }

    /**
     * @return array{imap_host: string, imap_port: int, imap_encryption: string, smtp_host: string, smtp_port: int, smtp_encryption: string}|null
     */
    protected function parseAutoconfigXml(string $xml): ?array
    {
        try {
            $config = new SimpleXMLElement($xml);
        } catch (Throwable) {
            return null;
        }

        $incoming = collect($config->emailProvider->incomingServer ?? [])
            ->first(fn (SimpleXMLElement $server): bool => (string) $server['type'] === 'imap');

        $outgoing = collect($config->emailProvider->outgoingServer ?? [])
            ->first(fn (SimpleXMLElement $server): bool => (string) $server['type'] === 'smtp');

        if (! $incoming || ! $outgoing) {
            return null;
        }

        return [
            'imap_host' => (string) $incoming->hostname,
            'imap_port' => (int) $incoming->port,
            'imap_encryption' => $this->encryptionFromSocketType((string) $incoming->socketType),
            'smtp_host' => (string) $outgoing->hostname,
            'smtp_port' => (int) $outgoing->port,
            'smtp_encryption' => $this->encryptionFromSocketType((string) $outgoing->socketType),
        ];
    }

    protected function encryptionFromSocketType(string $socketType): string
    {
        return match (strtoupper($socketType)) {
            'SSL' => 'ssl',
            'STARTTLS' => 'tls',
            default => '',
        };
    }
}
