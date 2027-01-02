<?php

namespace Magicoli\AssistantMcpEngine\Support;

use DateTimeImmutable;
use Illuminate\Support\Str;
use League\HTMLToMarkdown\HtmlConverter;
use SimpleXMLElement;
use Throwable;

/** A news feed (RSS, RDF or Atom) as a text to read: every entry with its title, its date and its link. */
final class WebFeed
{
    private const MAX_ENTRIES = 50;

    /**
     * The text of a feed, its entries sharing the room evenly so that none is left out by the long ones
     * before it; null when this is no feed.
     */
    public static function text(string $xml, int $room): ?string
    {
        $errors = libxml_use_internal_errors(true);

        try {
            $feed = simplexml_load_string(trim($xml), SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } catch (Throwable) {
            $feed = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }

        // By local name: the formats differ by their namespaces.
        if ($feed === false || ! in_array(strtolower($feed->getName()), ['rss', 'rdf', 'feed'], true)) {
            return null;
        }

        $title = self::plain((string) ($feed->xpath('/*/*[local-name()="title"] | /*/*[local-name()="channel"]/*[local-name()="title"]')[0] ?? ''));
        $entries = array_slice($feed->xpath('//*[local-name()="item"] | /*/*[local-name()="entry"]') ?: [], 0, self::MAX_ENTRIES);
        $head = '# '.($title ?: 'Feed')."\n\n";
        $each = intdiv($room - mb_strlen($head), max(1, count($entries))) - 2;

        return $head.implode("\n\n", array_map(fn (SimpleXMLElement $entry): string => self::entry($entry, $each), $entries));
    }

    private static function entry(SimpleXMLElement $entry, int $room): string
    {
        $link = (string) ($entry->xpath('*[local-name()="link"][@rel="alternate"]/@href | *[local-name()="link"][not(@rel)]/@href')[0] ?? '') ?: self::first($entry, 'link');
        $date = self::first($entry, 'published', 'pubDate', 'date', 'updated');
        $day = rescue(fn (): string => $date === '' ? '' : (new DateTimeImmutable($date))->format('Y-m-d'), $date, report: false);
        $head = '## '.(self::plain(self::first($entry, 'title')) ?: '(no title)')."\n".implode(' — ', array_filter([$day, $link]));
        $text = self::plain(self::first($entry, 'encoded', 'content', 'description', 'summary'));
        $left = $room - mb_strlen($head) - 2;

        if (mb_strlen($text) > $left) {
            $more = ' […] (open the link for the rest)';
            $text = $left > mb_strlen($more) + 80 ? rtrim(mb_substr($text, 0, $left - mb_strlen($more))).$more : '';
        }

        return Str::limit($head, max(1, $room), '').($text === '' ? '' : "\n\n".$text);
    }

    /** The first of these elements that holds something. */
    private static function first(SimpleXMLElement $entry, string ...$names): string
    {
        foreach ($names as $name) {
            $value = trim((string) ($entry->xpath("*[local-name()=\"{$name}\"]")[0] ?? ''));

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /** The words of a piece of HTML, without its links and pictures: the entry has its own link. */
    private static function plain(string $html): string
    {
        $text = (new HtmlConverter(['strip_tags' => true, 'suppress_errors' => true, 'remove_nodes' => 'script style iframe img figure']))->convert($html === '' ? ' ' : $html);
        $text = preg_replace('~!?\[([^\[\]]*)\]\([^()]*\)~', '$1', $text);

        return trim(preg_replace("/\n\s*\n\s*\n+/", "\n\n", html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
    }
}
