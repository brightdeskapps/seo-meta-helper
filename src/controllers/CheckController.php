<?php

declare(strict_types=1);

namespace brightdesk\seometa\controllers;

use brightdesk\seometa\Meta;
use Craft;
use craft\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/** Loads the live page of an entry from its own site and counts the tags in its head. */
final class CheckController extends Controller
{
    private const MAX_BYTES = 3_000_000;

    public function actionTags(): Response
    {
        $this->requireCpRequest();
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $request = Craft::$app->getRequest();
        $element = Craft::$app->getElements()->getElementById(
            (int)$request->getRequiredBodyParam('elementId'),
            null,
            (int)$request->getBodyParam('siteId') ?: null,
        );
        if (!$element || !Craft::$app->getElements()->canView($element, Craft::$app->getUser()->getIdentity())) {
            throw new ForbiddenHttpException();
        }
        $url = $element->getUrl();
        if (!$url || $element->getStatus() !== 'live') {
            return $this->asJson(['ok' => false, 'message' => Craft::t('seo-meta-helper', 'check.notLive')]);
        }
        try {
            $response = Craft::createGuzzleClient(['timeout' => 8, 'allow_redirects' => ['max' => 3]])->get($url, [
                'headers' => ['Accept' => 'text/html'],
                'http_errors' => false,
            ]);
        } catch (\Throwable) {
            return $this->asJson(['ok' => false, 'message' => Craft::t('seo-meta-helper', 'check.unreachable')]);
        }
        if ($response->getStatusCode() >= 400) {
            return $this->asJson(['ok' => false, 'message' => Craft::t('seo-meta-helper', 'check.status', ['code' => $response->getStatusCode()])]);
        }
        $html = substr((string)$response->getBody(), 0, self::MAX_BYTES);
        $counts = Meta::count($html);
        $meta = Meta::resolve($element);
        $rows = [];
        foreach ($counts as $kind => $n) {
            // A robots tag is only expected when the entry is hidden from search engines.
            $optional = ($kind === 'robots' && !($meta['noindex'] ?? false)) || ($kind === 'og:image' && empty($meta['image']));
            $state = match (true) {
                $n > 1 => 'duplicate',
                $n === 1 => 'ok',
                $optional => 'none',
                default => 'missing',
            };
            $rows[] = ['tag' => $kind === 'twitter' ? 'twitter:card' : $kind, 'count' => $n, 'state' => $state];
        }
        $dupes = count(array_filter($rows, static fn($r) => $r['state'] === 'duplicate'));
        return $this->asJson([
            'ok' => true,
            'url' => $url,
            'rows' => $rows,
            'duplicates' => $dupes,
            'message' => $dupes === 0
                ? Craft::t('seo-meta-helper', 'check.clean')
                : Craft::t('seo-meta-helper', 'check.dupes', ['n' => $dupes]),
        ]);
    }
}
