<?php

declare(strict_types=1);

namespace Genie\Shared\Support;

use DOMCdataSection;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

/**
 * Allowlist HTML sanitizer for owner-written rich text (e.g. policy pages made
 * in the portal's editor) that is later shown to customers in the mini program.
 *
 * - Only basic formatting tags survive; unknown tags are unwrapped (text kept).
 * - Dangerous elements (script, style, iframe, form, ...) are removed entirely.
 * - All attributes are dropped except: `href` on <a> (http/https/mailto/tel
 *   only), `class` limited to the editor's `ql-*` classes, and `data-list` on <li>.
 * - Links open in a new tab with rel="noopener noreferrer nofollow".
 *
 * Run it on save AND before output (defense in depth).
 */
final class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike',
        'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'a', 'blockquote',
        'pre', 'code', 'span', 'sub', 'sup', 'hr',
    ];

    private const DROP_TAGS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
        'form', 'input', 'textarea', 'select', 'option', 'button', 'svg', 'math',
        'template', 'noscript', 'head', 'title', 'meta', 'link', 'base',
        'img', 'video', 'audio', 'source', 'picture', 'canvas',
    ];

    private const LIST_VALUES = ['bullet', 'ordered', 'checked', 'unchecked'];

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="UTF-8"?><!DOCTYPE html><html><body><div id="genie-sanitize-root">'.$html.'</div></body></html>',
            LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = (new DOMXPath($doc))->query('//div[@id="genie-sanitize-root"]')->item(0);
        if (! $root instanceof DOMElement) {
            return '';
        }

        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        $out = trim($out);

        // An empty editor ("<p><br></p>") counts as no content.
        if (trim(html_entity_decode(strip_tags($out), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{A0}") === ''
            && ! str_contains($out, '<hr')) {
            return '';
        }

        return $out;
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if (in_array($tag, self::DROP_TAGS, true)) {
                    $node->removeChild($child);
                    continue;
                }

                self::walk($child);

                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    // Unwrap: keep the (already cleaned) children, drop the tag.
                    while ($child->firstChild !== null) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }

                self::cleanAttributes($child, $tag);
                continue;
            }

            // Keep plain text only (no comments, CDATA, processing instructions).
            if (! $child instanceof DOMText || $child instanceof DOMCdataSection) {
                $node->removeChild($child);
            }
        }
    }

    private static function cleanAttributes(DOMElement $el, string $tag): void
    {
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->name);
            $value = trim($attr->value);

            if ($name === 'href' && $tag === 'a' && preg_match('#^(https?:|mailto:|tel:)#i', $value)) {
                continue;
            }

            if ($name === 'class') {
                $classes = array_filter(
                    preg_split('/\s+/', $value) ?: [],
                    static fn ($c) => (bool) preg_match('/^ql-[a-z0-9-]+$/', $c),
                );
                if ($classes) {
                    $el->setAttribute('class', implode(' ', $classes));
                    continue;
                }
            }

            if ($name === 'data-list' && $tag === 'li' && in_array($value, self::LIST_VALUES, true)) {
                continue;
            }

            $el->removeAttribute($attr->name);
        }

        if ($tag === 'a' && $el->hasAttribute('href')) {
            $el->setAttribute('target', '_blank');
            $el->setAttribute('rel', 'noopener noreferrer nofollow');
        }
    }
}
