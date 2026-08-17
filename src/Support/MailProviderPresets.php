<?php

namespace Magicoli\AssistantMcpEngine\Support;

/**
 * A best-effort auto-fill, always overridable — not real autoconfiguration. Genuine discovery
 * (Mozilla's ISPDB, Microsoft Autodiscover, RFC 6186 DNS SRV records) means an outbound call to
 * a third party per email address typed, or a DNS lookup with its own failure modes, for a value
 * every one of these fields already lets someone correct by hand. This table covers the handful
 * of major providers whose real settings don't already match the imap.{domain}/smtp.{domain}
 * convention MailAccountForm falls back to for everything else — worth having, not worth a
 * network dependency.
 */
class MailProviderPresets
{
    /**
     * @return array{imap_host: string, imap_port: int, imap_encryption: string, smtp_host: string, smtp_port: int, smtp_encryption: string}|null
     */
    public static function forDomain(string $domain): ?array
    {
        return static::presets()[strtolower($domain)] ?? null;
    }

    /**
     * @return array<string, array{imap_host: string, imap_port: int, imap_encryption: string, smtp_host: string, smtp_port: int, smtp_encryption: string}>
     */
    protected static function presets(): array
    {
        $gmail = [
            'imap_host' => 'imap.gmail.com', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
        ];

        $outlook = [
            'imap_host' => 'outlook.office365.com', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.office365.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
        ];

        $yahoo = [
            'imap_host' => 'imap.mail.yahoo.com', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.mail.yahoo.com', 'smtp_port' => 465, 'smtp_encryption' => 'ssl',
        ];

        $icloud = [
            'imap_host' => 'imap.mail.me.com', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.mail.me.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
        ];

        $fastmail = [
            'imap_host' => 'imap.fastmail.com', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.fastmail.com', 'smtp_port' => 465, 'smtp_encryption' => 'ssl',
        ];

        return [
            'gmail.com' => $gmail,
            'googlemail.com' => $gmail,
            'outlook.com' => $outlook,
            'hotmail.com' => $outlook,
            'live.com' => $outlook,
            'yahoo.com' => $yahoo,
            'icloud.com' => $icloud,
            'me.com' => $icloud,
            'fastmail.com' => $fastmail,
        ];
    }
}
