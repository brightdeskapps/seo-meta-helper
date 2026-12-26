<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use brightdesk\seometa\fields\SeoMetaField;
use brightdesk\seometa\utilities\MetaCheck;
use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\TemplateEvent;
use craft\services\Fields;
use craft\services\Utilities;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use craft\web\View;
use yii\base\Event;

/**
 * @method Settings getSettings()
 */
final class Plugin extends BasePlugin
{
    public bool $hasCpSettings = true;

    public function init(): void
    {
        parent::init();

        Event::on(Fields::class, Fields::EVENT_REGISTER_FIELD_TYPES, static function (RegisterComponentTypesEvent $event): void {
            $event->types[] = SeoMetaField::class;
        });
        Event::on(Utilities::class, Utilities::EVENT_REGISTER_UTILITIES, static function (RegisterComponentTypesEvent $event): void {
            $event->types[] = MetaCheck::class;
        });
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, static function (Event $event): void {
            /** @var CraftVariable $variable */
            $variable = $event->sender;
            $variable->set('seoMeta', Variable::class);
        });

        $settings = $this->getSettings();
        if ($settings->sitemap) {
            Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES, static function (RegisterUrlRulesEvent $event): void {
                $event->rules['sitemap.xml'] = 'seo-meta-helper/sitemap/index';
            });
        }
        if ($settings->autoHead) {
            Event::on(View::class, View::EVENT_AFTER_RENDER_PAGE_TEMPLATE, static function (TemplateEvent $event) use ($settings): void {
                $request = Craft::$app->getRequest();
                if ($request->getIsConsoleRequest() || !$request->getIsSiteRequest() || $event->templateMode !== View::TEMPLATE_MODE_SITE) {
                    return;
                }
                $element = Craft::$app->getUrlManager()->getMatchedElement();
                $meta = $element ? Meta::resolve($element) : null;
                if ($meta !== null) {
                    $event->output = Meta::inject($event->output, $meta, $settings->replaceExisting);
                }
            });
        }
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(FieldAsset::class);
        return $view->renderTemplate('seo-meta-helper/settings', [
            'settings' => $this->getSettings(),
            'samples' => Samples::all(),
            'siteName' => Craft::$app->getSites()->getPrimarySite()->getName(),
        ]);
    }
}
