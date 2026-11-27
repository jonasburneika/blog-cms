<?php

namespace BlogCms\Support;

/**
 * Cleans post body HTML coming from content pipelines (API, AutoSEO, MCP,
 * pasted drafts). Seen in production (2026-11-27):
 *
 *  - the body wrapped in <![CDATA[ … ]]>: browsers read "<![CDATA[" as a bogus
 *    comment that ends at the first ">", so a following <script> tag is
 *    swallowed and its JSON-LD shows up as page text;
 *  - an embedded <script type="application/ld+json"> block (often with a
 *    wrong @id URL) duplicating the Article/FAQ schema the package already
 *    builds from the post (SchemaBuilder);
 *  - an <h1> repeating the post title, so the page has two H1s.
 *
 * This is COSMETIC cleanup, not an XSS filter: other scripts and markup are
 * left alone, and trusted (admin/API/MCP) content keeps its scripts. Never run
 * clean() on HTML that already went through the allowlist HtmlSanitizer and
 * keep the result — regex edits can shift what is markup and what is attribute
 * text. Untrusted HTML goes through cleanUntrusted(), which ends with
 * HtmlSanitizer and is a fixpoint of clean(), so later passes (the saving
 * observer, renderedContent()) leave it untouched.
 */
class PostContentSanitizer
{
    protected const JSON_LD = '#<script\b[^>]*type\s*=\s*["\']?application/ld\+json["\']?[^>]*>(.*?)</script>#is';

    public static function clean(?string $html, ?string $title = null): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // 1. CDATA wrapper — never valid in HTML body content.
        $html = str_replace(['<![CDATA[', ']]>'], '', $html);

        // 2. Embedded JSON-LD — structured data comes from the post's fields.
        $html = preg_replace(self::JSON_LD, '', $html) ?? $html;

        // 3. H1s: drop the first one repeating the title, demote the rest to
        //    H2 (the theme owns the page's single H1).
        $titleKey = $title !== null && trim($title) !== '' ? self::normalize($title) : null;
        $html = preg_replace_callback('#<h1\b([^>]*)>(.*?)</h1>#is', function ($m) use (&$titleKey) {
            // Only drop a span that cannot end inside an attribute value: cutting
            // e.g. <h1>T<a title="</h1><img onerror=…>"> at that </h1> would turn
            // the rest of the attribute into live markup. libxml double-quotes
            // every attribute, so a match is safe when the h1's own attributes
            // have balanced quotes and its inner HTML has none; anything else is
            // only renamed in place (harmless even inside an attribute).
            $crossesAttribute = substr_count($m[1], '"') % 2 === 1 || str_contains($m[2], '"');

            if ($titleKey !== null && ! $crossesAttribute && self::normalize(strip_tags($m[2])) === $titleKey) {
                $titleKey = null;

                return '';
            }

            return '<h2'.$m[1].'>'.$m[2].'</h2>';
        }, $html) ?? $html;

        return trim($html);
    }

    /**
     * clean() for untrusted (e.g. guest-submitted) HTML: cosmetic cleanup
     * FIRST, then the allowlist HtmlSanitizer, repeated until clean() changes
     * nothing — so the result is HtmlSanitizer output and a fixpoint of
     * clean(), and nothing ever post-processes sanitized HTML.
     */
    public static function cleanUntrusted(?string $html, ?string $title = null, ?array $allowedTags = null): string
    {
        $html = HtmlSanitizer::clean(self::clean($html, $title), $allowedTags);

        for ($i = 0; $i < 5; $i++) {
            $again = self::clean($html, $title);
            if ($again === trim($html)) {
                return $html;
            }
            $html = HtmlSanitizer::clean($again, $allowedTags);
        }

        // No fixpoint (pathological input): keep the text, drop the markup.
        return e(trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** Whether clean() would change this HTML. */
    public static function isDirty(?string $html, ?string $title = null): bool
    {
        return trim((string) $html) !== self::clean($html, $title);
    }

    /**
     * Question/answer pairs from FAQPage JSON-LD embedded in the HTML (also
     * inside a CDATA wrapper or an @graph), so they can become real FAQ rows
     * before the block is stripped.
     *
     * @return list<array{question: string, answer: string}>
     */
    public static function embeddedFaqs(?string $html): array
    {
        if ($html === null || ! preg_match_all(self::JSON_LD, str_replace(['<![CDATA[', ']]>'], '', $html), $matches)) {
            return [];
        }

        $faqs = [];
        foreach ($matches[1] as $json) {
            $data = json_decode(trim($json), true);
            if (! is_array($data)) {
                continue;
            }

            foreach (self::nodes($data) as $node) {
                $types = (array) ($node['@type'] ?? []);
                if (! in_array('FAQPage', $types, true)) {
                    continue;
                }
                foreach ((array) ($node['mainEntity'] ?? []) as $question) {
                    $q = trim((string) ($question['name'] ?? ''));
                    $answer = $question['acceptedAnswer'] ?? [];
                    $a = trim((string) (is_array($answer) ? ($answer['text'] ?? ($answer[0]['text'] ?? '')) : $answer));
                    if ($q !== '' && $a !== '') {
                        $faqs[] = ['question' => mb_substr($q, 0, 500), 'answer' => $a];
                    }
                }
            }
        }

        return $faqs;
    }

    /** @return list<array<string, mixed>> top-level node, its @graph entries, or list items */
    protected static function nodes(array $data): array
    {
        if (array_is_list($data)) {
            return array_values(array_filter($data, 'is_array'));
        }

        $nodes = [$data];
        foreach ((array) ($data['@graph'] ?? []) as $node) {
            if (is_array($node)) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    protected static function normalize(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? $text));
    }
}
