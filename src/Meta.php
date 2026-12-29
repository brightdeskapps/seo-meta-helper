<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use brightdesk\seometa\fields\SeoMetaField;
use Craft;
use craft\base\ElementInterface;
use craft\elements\Asset;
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
            $robots = array_values(array_unique(['noindex', ...array_diff($robots, ['index', 'all'])]));
        }
        if ($robots !== []) {
            $out[] = Html::tag('meta', '', ['name' => 'robots', 'content' => implode(', ', $robots)]);
        }
        return implode("\n", $out) . "\n";
    }

    /** Tags the plugin replaces in the page head. Each pattern matches one whole tag. */
    public static function headPatterns(): array
    {
        return [
            'title' => '#<title\b[^>]*>.*?</title>#is',
            'description' => '#<meta\b[^>]*\bname=["\']description["\'][^>]*>#i',
            'robots' => '#<meta\b[^>]*\bname=["\']robots["\'][^>]*>#i',
            'canonical' => '#<link\b[^>]*\brel=["\']canonical["\'][^>]*>#i',
            'og' => '#<meta\b[^>]*\bproperty=["\']og:(title|description|url|type|image|site_name)["\'][^>]*>#i',
            'twitter' => '#<meta\b[^>]*\bname=["\']twitter:card["\'][^>]*>#i',
        ];
    }

    /** Counts each kind of tag in the head of an HTML page. */
    public static function count(string $html): array
    {
        $head = self::head($html) ?? '';
        $counts = [];
        foreach (self::headPatterns() as $kind => $pattern) {
            if ($kind === 'og') {
                preg_match_all($pattern, $head, $found);
                foreach (['title', 'description', 'url', 'image'] as $p) {
                    $counts['og:' . $p] = count(array_filter($found[1], static fn($x) => strtolower($x) === $p));
                }
                continue;
            }
            $counts[$kind] = preg_match_all($pattern, $head);
        }
        return $counts;
    }

    /** Puts one set of tags at the top of the page head, removing what the template printed when asked. */
    public static function inject(string $html, array $m, bool $replace): string
    {
        if (!preg_match('#<head\b[^>]*>#i', $html, $open, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $start = $open[0][1] + strlen($open[0][0]);
        $end = stripos($html, '</head>', $start);
        if ($end === false) {
            return $html;
        }
        $head = substr($html, $start, $end - $start);
        if ($replace) {
            // The template may hide a page on purpose (staging, thank-you pages). Keep its robots rules in our one tag.
            $m['robots'] = self::robotsRules($head);
            $head = preg_replace(array_values(self::headPatterns()), '', $head) ?? $head;
            $head = preg_replace('/^[ \t]*\R/m', '', $head) ?? $head;
        }
        // Keep a charset declaration first, then one set of tags.
        $charset = '';
        if (preg_match('#^\s*<meta\b[^>]*\bcharset=[^>]*>#i', $head, $cs)) {
            $charset = $cs[0];
            $head = substr($head, strlen($cs[0]));
        }
        return substr($html, 0, $start) . $charset . "\n" . self::html($m) . ltrim($head, "\r\n") . substr($html, $end);
    }

    /** @return string[] Rules from the robots tags already in the head, for example ['noindex', 'nofollow']. */
    private static function robotsRules(string $head): array
    {
        preg_match_all(self::headPatterns()['robots'], $head, $tags);
        $rules = [];
        foreach ($tags[0] as $tag) {
            if (preg_match('#\bcontent=(["\'])(.*?)\1#is', $tag, $content)) {
                foreach (explode(',', strtolower(html_entity_decode($content[2]))) as $rule) {
                    $rules[] = trim($rule);
                }
            }
        }
        return array_values(array_unique(array_filter($rules)));
    }

    private static function head(string $html): ?string
    {
        return preg_match('#<head\b[^>]*>(.*?)</head>#is', $html, $mm) ? $mm[1] : null;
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
        $asset = is_object($query) && method_exists($query, 'one') ? $query->one() : null;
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
