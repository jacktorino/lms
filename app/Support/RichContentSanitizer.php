<?php

namespace App\Support;

class RichContentSanitizer
{
    public static function sanitize(string $content): string
    {
        $allowedTags = [
            'a', 'b', 'blockquote', 'br', 'code', 'del', 'div', 'em', 'font',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'li', 'ol', 'p',
            'pre', 's', 'span', 'strike', 'strong', 'sub', 'sup', 'table',
            'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
        ];
        $removedTags = ['audio', 'embed', 'iframe', 'object', 'script', 'style', 'svg', 'video'];
        $previousErrorSetting = libxml_use_internal_errors(true);
        $document = new \DOMDocument('1.0', 'UTF-8');

        try {
            $document->loadHTML(
                '<?xml encoding="UTF-8"><!doctype html><html><body><div id="rich-content">'.$content.'</div></body></html>',
                LIBXML_NONET | LIBXML_HTML_NODEFDTD,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorSetting);
        }

        $nodes = (new \DOMXPath($document))->query('//*[@id="rich-content"]');
        if ($nodes === false) {
            return '';
        }
        $container = $nodes->item(0);
        if (! ($container instanceof \DOMElement)) {
            return '';
        }

        $sanitizeChildren = function (\DOMNode $parent) use (&$sanitizeChildren, $allowedTags, $removedTags): void {
            foreach (iterator_to_array($parent->childNodes) as $child) {
                if (! ($child instanceof \DOMElement)) {
                    continue;
                }

                $tag = strtolower($child->tagName);
                if (in_array($tag, $removedTags, true)) {
                    $parent->removeChild($child);

                    continue;
                }

                $sanitizeChildren($child);
                if (! in_array($tag, $allowedTags, true)) {
                    while ($child->firstChild) {
                        $parent->insertBefore($child->firstChild, $child);
                    }
                    $parent->removeChild($child);

                    continue;
                }

                foreach (iterator_to_array($child->attributes) as $attribute) {
                    $name = strtolower($attribute->name);
                    $value = trim($attribute->value);
                    $keep = false;

                    if ($name === 'href' && $tag === 'a') {
                        $scheme = parse_url($value, PHP_URL_SCHEME);
                        $keep = $value !== ''
                            && ! str_starts_with($value, '//')
                            && ($scheme === null || (is_string($scheme) && in_array(strtolower($scheme), ['http', 'https', 'mailto'], true)));
                    } elseif ($name === 'title') {
                        $keep = true;
                    } elseif ($name === 'face' && $tag === 'font') {
                        $keep = preg_match('/^[a-z0-9 ,_-]{1,100}$/i', $value) === 1;
                    } elseif ($name === 'size' && $tag === 'font') {
                        $keep = preg_match('/^[1-7]$/', $value) === 1;
                    } elseif (in_array($name, ['colspan', 'rowspan'], true) && in_array($tag, ['td', 'th'], true)) {
                        $keep = preg_match('/^[1-9][0-9]{0,2}$/', $value) === 1;
                    } elseif ($name === 'style') {
                        $safeStyles = [];
                        foreach (explode(';', $value) as $declaration) {
                            if (! str_contains($declaration, ':')) {
                                continue;
                            }

                            [$property, $styleValue] = array_map('trim', explode(':', $declaration, 2));
                            $property = strtolower($property);
                            $styleValue = strtolower($styleValue);
                            if ($property === 'text-align' && in_array($styleValue, ['left', 'center', 'right', 'justify'], true)) {
                                $safeStyles[] = "{$property}: {$styleValue}";
                            } elseif (in_array($property, ['color', 'background-color'], true)
                                && preg_match('/^(#[0-9a-f]{3,8}|[a-z]{3,20}|rgba?\([0-9\s.,%]+\))$/i', $styleValue) === 1) {
                                $safeStyles[] = "{$property}: {$styleValue}";
                            } elseif ($property === 'font-size'
                                && preg_match('/^[0-9.]{1,6}(px|pt|em|rem|%)$/', $styleValue) === 1) {
                                $safeStyles[] = "{$property}: {$styleValue}";
                            } elseif ($property === 'font-family'
                                && preg_match('/^[a-z0-9 ,_"\'-]{1,100}$/i', $styleValue) === 1) {
                                $safeStyles[] = "{$property}: {$styleValue}";
                            }
                        }
                        if ($safeStyles !== []) {
                            $child->setAttribute('style', implode('; ', $safeStyles));
                            continue;
                        }
                    }

                    if (! $keep) {
                        $child->removeAttribute($attribute->name);
                    }
                }
            }
        };
        $sanitizeChildren($container);

        $html = '';
        foreach (iterator_to_array($container->childNodes) as $child) {
            $html .= $document->saveHTML($child);
        }

        return $html;
    }
}
