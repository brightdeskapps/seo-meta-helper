<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use brightdesk\seometa\fields\SeoMetaField;
use Craft;
use craft\base\ElementInterface;
use craft\elements\Asset;
use craft\elements\db\AssetQuery;
use craft\helpers\Html;
use Twig\Markup;

/** Works out the final tags for an element and prints them. */
final class Meta
{
    public const DESCRIPTION_MAX = 160;

    public static function fieldFor(?ElementInterface $element): ?SeoMetaField
    {
        $layout = $element?->getFieldLayout();
        if (!$layout) {
            return null;
        }
        foreach ($layout->getCustomFields() as $field) {
            if ($field instanceof SeoMetaField) {
                return $field;
            }
        }
        return null;
    }

    /** @return array{title:string,description:string,image:?string,url:?string,noindex:bool,siteName:string,type:string}|null */
    public static function resolve(?ElementInterface $element): ?array
    {
        $field = self::fieldFor($element);
        if (!$field || !$element) {
            return null;
        }
        $value = $element->getFieldValue($field->handle);
        $value = $value instanceof MetaValue ? $value : new MetaValue();
        $site = $element->getSite();
        $settings = Plugin::getInstance()->getSettings();

        $title = $value->title !== '' ? $value->title : trim((string)($element->title ?? ''));
        $suffix = str_replace('{siteName}', $site->getName(), $settings->titleSuffix);
        if ($suffix !== '' && $title !== '' && !str_ends_with($title, trim($suffix))) {
            $title .= $suffix;
        }

        $description = $value->description;
        if ($description === '' && $field->descriptionSource !== '') {
            $description = self::plain($element, $field->descriptionSource);
        }

        return [
            'title' => $title,
            'description' => self::cut($description, self::DESCRIPTION_MAX),
            'image' => self::image($element, $field->imageSource),
            'url' => $element->getUrl(),
            'noindex' => $value->noindex,
            'siteName' => $site->getName(),
            'type' => $field->ogType,
        ];
    }

    public static function tags(?ElementInterface $element): Markup
    {
        $m = self::resolve($element);
        return new Markup($m ? self::html($m) : '', 'UTF-8');
    }

    public static function html(array $m): string
    {
        $out = [];
        if ($m['title'] !== '') {
            $out[] = Html::tag('title', Html::encode($m['title']));
            $out[] = Html::tag('meta', '', ['property' => 'og:title', 'content' => $m['title']]);
        }
        if ($m['description'] !== '') {
            $out[] = Html::tag('meta', '', ['name' => 'description', 'content' => $m['description']]);
            $out[] = Html::tag('meta', '', ['property' => 'og:description', 'content' => $m['description']]);
        }
        if ($m['url']) {
            $out[] = Html::tag('link', '', ['rel' => 'canonical', 'href' => $m['url']]);
            $out[] = Html::tag('meta', '', ['property' => 'og:url', 'content' => $m['url']]);
        }
        $out[] = Html::tag('meta', '', ['property' => 'og:type', 'content' => $m['type']]);
        $out[] = Html::tag('meta', '', ['property' => 'og:site_name', 'content' => $m['siteName']]);
        if ($m['image']) {
            $out[] = Html::tag('meta', '', ['property' => 'og:image', 'content' => $m['image']]);
        }
        $out[] = Html::tag('meta', '', ['name' => 'twitter:card', 'content' => $m['image'] ? 'summary_large_image' : 'summary']);
        $robots = $m['robots'] ?? [];
        if ($m['noindex']) {
            $robots = array_values(array_unique(['noindex', ...array_filter($robots, static fn(string $rule): bool => !in_array(strtolower($rule), ['index', 'all', 'noindex'], true))]));
        }
        if ($robots !== []) {
            $out[] = Html::tag('meta', '', ['name' => 'robots', 'content' => implode(', ', $robots)]);
        }
        return implode("\n", $out) . "\n";
    }

    /** Counts supported tags in a complete page head. */
    public static function count(string $html): ?array
    {
        $head = self::head($html);
        if ($head === null) {
            return null;
        }
        $counts = array_fill_keys(['title', 'description', 'robots', 'canonical', 'og:title', 'og:description', 'og:url', 'og:image', 'twitter'], 0);
        foreach ($head['tags'] as [$kind]) {
            if (isset($counts[$kind])) {
                $counts[$kind]++;
            }
        }
        return $counts;
    }

    /** Puts one set of tags at the top of the head while preserving the rest of the original HTML. */
    public static function inject(string $html, array $m, bool $replace): string
    {
        $head = self::head($html);
        if ($head === null) {
            return $html;
        }
        if ($replace) {
            $rules = [];
            $parts = [];
            $offset = 0;
            foreach ($head['tags'] as [$kind, $start, $end, $value]) {
                if ($kind === 'robots') {
                    array_push($rules, ...array_map('trim', explode(',', $value)));
                }
                $parts[] = substr($html, $offset, $start - $offset);
                $offset = $end;
            }
            $parts[] = substr($html, $offset);
            $html = implode('', $parts);
            $m['robots'] = array_values(array_unique(array_filter($rules, 'strlen')));
        }
        return substr_replace($html, "\n" . self::html($m), $head['insert'], 0);
    }

    /**
     * Finds actual head tags and their byte ranges. Keep comments, raw text and template contents
     * out of both the counts and replacements, and leave unrelated markup byte-for-byte intact.
     */
    private static function head(string $html): ?array
    {
        $pattern = <<<'REGEX'
~<!--.*?(?:--!?\>|\z)|<![^>]*>|<(/?)([a-z][^\s/>]*)(?=[\s/>])((?:[^<>"']|"[^"]*"|'[^']*')*)>~is
REGEX;
        $offset = 0;
        $insert = null;
        $tags = [];
        $templates = 0;
        while (preg_match($pattern, $html, $token, PREG_OFFSET_CAPTURE, $offset)) {
            [$markup, $start] = $token[0];
            $offset = $start + strlen($markup);
            if (!isset($token[2])) {
                continue;
            }
            $name = strtolower($token[2][0]);
            $closing = $token[1][0] !== '';
            if ($name === 'template') {
                $templates = max(0, $templates + ($closing ? -1 : 1));
                continue;
            }
            if (!$closing && in_array($name, ['script', 'style', 'title', 'noscript', 'textarea', 'xmp', 'iframe', 'noembed', 'noframes'], true)) {
                if (!preg_match('~</' . $name . '\s*>~i', $html, $end, PREG_OFFSET_CAPTURE, $offset)) {
                    return null;
                }
                $offset = $end[0][1] + strlen($end[0][0]);
            }
            if ($templates !== 0) {
                continue;
            }
            if ($name === 'head') {
                if ($closing) {
                    return $insert === null ? null : ['insert' => $insert, 'tags' => $tags];
                }
                $insert ??= $offset;
                continue;
            }
            if ($name === 'body') {
                return null;
            }
            if ($insert === null || $closing || !in_array($name, ['title', 'meta', 'link'], true)) {
                continue;
            }
            $attrs = self::attributes($token[3][0]);
            if ($name === 'meta' && isset($attrs['charset']) && trim(substr($html, $insert, $start - $insert)) === '') {
                $insert = $offset;
            }
            $kind = match ($name) {
                'title' => 'title',
                'link' => strtolower($attrs['rel'] ?? '') === 'canonical' ? 'canonical' : '',
                'meta' => match (strtolower($attrs['name'] ?? '')) {
                    'robots', 'description' => strtolower($attrs['name']),
                    'twitter:card' => 'twitter',
                    default => strtolower($attrs['property'] ?? ''),
                },
            };
            if (in_array($kind, ['title', 'description', 'robots', 'canonical', 'twitter', 'og:title', 'og:description', 'og:url', 'og:image', 'og:type', 'og:site_name'], true)) {
                $tags[] = [$kind, $start, $offset, $attrs['content'] ?? ''];
            }
        }
        return null;
    }

    private static function attributes(string $text): array
    {
        $pattern = <<<'REGEX'
~([^\s/="'<>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'=<>`]+)))?~
REGEX;
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $attrs = [];
        foreach ($matches as [, $name, $double, $single, $bare]) {
            $attrs[strtolower($name)] ??= html_entity_decode($double ?? $single ?? $bare ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $attrs;
    }

    /** Shortens text at a word boundary so it fits $max characters, ellipsis included. */
    public static function cut(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $short = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($short, ' ');
        return rtrim($space !== false && $space > $max / 2 ? mb_substr($short, 0, $space) : $short, " ,.;:") . '…';
    }

    /** Removes HTML tags and nothing else. strip_tags() would also drop all text after "kids <3 years". */
    public static function withoutTags(string $text): string
    {
        return preg_replace('~</?[a-z](?:"[^"]*"|\'[^\']*\'|[^<>"\'])*>|</?[a-z][^<>]*>|<!--.*?-->~is', '', $text) ?? $text;
    }

    private static function plain(ElementInterface $element, string $handle): string
    {
        try {
            $raw = $element->getFieldValue($handle);
        } catch (\Throwable) {
            return '';
        }
        $text = html_entity_decode($raw instanceof Markup ? strip_tags((string)$raw) : self::withoutTags((string)$raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private static function image(ElementInterface $element, string $handle): ?string
    {
        if ($handle === '') {
            return null;
        }
        try {
            $query = $element->getFieldValue($handle);
        } catch (\Throwable) {
            return null;
        }
        $asset = $query instanceof AssetQuery ? (clone $query)->kind('image')->one() : null;
        if (!$asset instanceof Asset) {
            return null;
        }
        $url = $asset->getUrl();
        if ($url && !preg_match('#^https?://#i', $url)) {
            $url = rtrim((string)Craft::$app->getSites()->getCurrentSite()->getBaseUrl(), '/') . '/' . ltrim($url, '/');
        }
        return $url ?: null;
    }
}
