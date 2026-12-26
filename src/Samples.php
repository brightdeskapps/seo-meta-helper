<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use Craft;

/** Prepared page types for the first-open preview. Nothing is saved and nothing is sent. */
final class Samples
{
    public static function all(): array
    {
        $t = static fn(string $k): string => Craft::t('seo-meta-helper', $k);
        return [
            ['id' => 'article', 'label' => $t('sample.article'), 'path' => 'blog/winter-garden-checklist',
                'title' => 'Winter garden checklist: 12 jobs for December',
                'description' => 'Protect pots, prune fruit trees and plan next year’s beds. A short checklist for cold weeks, with what to do first and what can wait.'],
            ['id' => 'product', 'label' => $t('sample.product'), 'path' => 'shop/oak-desk-lamp',
                'title' => 'Oak desk lamp with linen shade',
                'description' => 'Solid oak base, warm 2700K bulb and a 1.8 m fabric cable. Ships in 2 days. Free returns for 30 days.'],
            ['id' => 'event', 'label' => $t('sample.event'), 'path' => 'events/saturday-open-day',
                'title' => 'Saturday open day at the Corner Bakery',
                'description' => 'Watch the morning bake, try new loaves and meet the team. Saturday 10 am to 2 pm, free entry, families welcome.'],
        ];
    }
}
