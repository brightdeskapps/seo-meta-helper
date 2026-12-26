<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use craft\base\Model;

final class Settings extends Model
{
    /** Added after every search title. {siteName} is replaced with the current site name. */
    public string $titleSuffix = ' | {siteName}';
    /** Print the tags in the page head of entry pages that have an SEO Meta field. */
    public bool $autoHead = true;
    /** Remove title, description, share, canonical and robots tags the template already prints in the head. */
    public bool $replaceExisting = true;
    public bool $sitemap = false;
    /** Comma-separated section handles for sitemap.xml. Empty means every section with URLs. */
    public string $sitemapSections = '';
    public bool $metrics = false;

    public function defineRules(): array
    {
        return [
            ['titleSuffix', 'string', 'max' => 80],
            ['sitemapSections', 'match', 'pattern' => '/\A\s*([A-Za-z][A-Za-z0-9_]*\s*(,\s*[A-Za-z][A-Za-z0-9_]*\s*)*)?\z/'],
            [['autoHead', 'replaceExisting', 'sitemap', 'metrics'], 'boolean'],
        ];
    }

    public function sectionList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->sitemapSections))));
    }
}
