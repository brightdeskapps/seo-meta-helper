<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use Craft;
use craft\base\ElementInterface;
use Twig\Markup;

/** Twig: {{ craft.seoMeta.tags(entry) }} prints the tags, craft.seoMeta.data(entry) returns them as values. */
final class Variable
{
    public function tags(?ElementInterface $element = null): Markup
    {
        return Meta::tags($element ?? Craft::$app->getUrlManager()->getMatchedElement() ?: null);
    }

    public function data(?ElementInterface $element = null): ?array
    {
        return Meta::resolve($element ?? Craft::$app->getUrlManager()->getMatchedElement() ?: null);
    }
}
