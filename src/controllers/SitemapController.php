<?php

declare(strict_types=1);

namespace brightdesk\seometa\controllers;

use brightdesk\seometa\Meta;
use brightdesk\seometa\MetaValue;
use brightdesk\seometa\Plugin;
use Craft;
use craft\elements\Entry;
use craft\helpers\Html;
use craft\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/** /sitemap.xml for the current site. Entries marked "Hide from search engines" are left out. */
final class SitemapController extends Controller
{
    protected array|int|bool $allowAnonymous = ['index'];
    private const LIMIT = 10000;

    public function actionIndex(): Response
    {
        $settings = Plugin::getInstance()->getSettings();
        if (!$settings->sitemap) {
            throw new NotFoundHttpException();
        }
        $query = Entry::find()->site(Craft::$app->getSites()->getCurrentSite())->status('live')->uri(':notempty:')->limit(self::LIMIT);
        if ($settings->sectionList() !== []) {
            $query->section($settings->sectionList());
        }
        $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach ($query->each() as $entry) {
            $field = Meta::fieldFor($entry);
            $value = $field ? $entry->getFieldValue($field->handle) : null;
            if ($value instanceof MetaValue && $value->noindex) {
                continue;
            }
            $url = $entry->getUrl();
            if (!$url) {
                continue;
            }
            $lines[] = '  <url><loc>' . Html::encode($url) . '</loc><lastmod>' . $entry->dateUpdated->format('Y-m-d') . '</lastmod></url>';
        }
        $lines[] = '</urlset>';
        $response = Craft::$app->getResponse();
        $response->format = Response::FORMAT_RAW;
        $response->getHeaders()->set('Content-Type', 'application/xml; charset=UTF-8');
        $response->data = implode("\n", $lines) . "\n";
        return $response;
    }
}
