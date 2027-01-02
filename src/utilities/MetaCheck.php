<?php

declare(strict_types=1);

namespace brightdesk\seometa\utilities;

use brightdesk\seometa\FieldAsset;
use brightdesk\seometa\Meta;
use Craft;
use craft\base\Utility;
use craft\elements\Entry;

/** Lists entries whose search title or description is missing or too long. */
final class MetaCheck extends Utility
{
    private const SCAN = 1000;
    public const TITLE_MAX = 60;

    public static function displayName(): string
    {
        return Craft::t('seo-meta-helper', 'utility');
    }

    public static function id(): string
    {
        return 'seo-meta-check';
    }

    public static function icon(): ?string
    {
        return 'magnifying-glass';
    }

    public static function contentHtml(): string
    {
        $rows = [];
        $scanned = 0;
        foreach (Entry::find()->status(null)->uri(':notempty:')->limit(self::SCAN)->orderBy(['dateUpdated' => SORT_DESC])->each() as $entry) {
            if (!Craft::$app->getElements()->canView($entry)) {
                continue;
            }
            $meta = Meta::resolve($entry);
            if ($meta === null) {
                continue;
            }
            $scanned++;
            $issues = [];
            if ($meta['description'] === '') {
                $issues[] = Craft::t('seo-meta-helper', 'issue.noDescription');
            }
            if (mb_strlen($meta['title']) > self::TITLE_MAX) {
                $issues[] = Craft::t('seo-meta-helper', 'issue.longTitle', ['n' => mb_strlen($meta['title'])]);
            }
            if ($meta['title'] === '') {
                $issues[] = Craft::t('seo-meta-helper', 'issue.noTitle');
            }
            if ($issues !== []) {
                $rows[] = ['entry' => $entry, 'issues' => $issues];
            }
        }
        Craft::$app->getView()->registerAssetBundle(FieldAsset::class);
        return Craft::$app->getView()->renderTemplate('seo-meta-helper/utility', [
            'rows' => $rows,
            'scanned' => $scanned,
        ]);
    }
}
