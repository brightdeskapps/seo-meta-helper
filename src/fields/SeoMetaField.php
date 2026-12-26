<?php

declare(strict_types=1);

namespace brightdesk\seometa\fields;

use brightdesk\seometa\FieldAsset;
use brightdesk\seometa\Meta;
use brightdesk\seometa\MetaValue;
use brightdesk\seometa\Plugin;
use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\Json;
use yii\db\Schema;

final class SeoMetaField extends Field
{
    /** Handle of a text or rich text field used when the description is left empty. */
    public string $descriptionSource = '';
    /** Handle of an Assets field whose first image becomes the share image. */
    public string $imageSource = '';
    public string $ogType = 'website';

    public static function displayName(): string
    {
        return Craft::t('seo-meta-helper', 'fieldType');
    }

    public static function icon(): string
    {
        return 'magnifying-glass';
    }

    public static function phpType(): string
    {
        return sprintf('\\%s|null', MetaValue::class);
    }

    public static function dbType(): array|string|null
    {
        return Schema::TYPE_TEXT;
    }

    public function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['descriptionSource', 'imageSource'], 'match', 'pattern' => '/\A([A-Za-z][A-Za-z0-9_]*)?\z/'];
        $rules[] = ['ogType', 'in', 'range' => ['website', 'article', 'product', 'profile']];
        return $rules;
    }

    public function getSettingsHtml(): ?string
    {
        $text = [['label' => Craft::t('seo-meta-helper', 'none'), 'value' => '']];
        $assets = $text;
        foreach (Craft::$app->getFields()->getAllFields() as $f) {
            if ($f instanceof self) {
                continue;
            }
            $option = ['label' => sprintf('%s (%s)', $f->name, $f->handle), 'value' => $f->handle];
            if ($f instanceof \craft\fields\Assets) {
                $assets[] = $option;
            } elseif ($f instanceof \craft\fields\PlainText || str_contains($f::class, 'ckeditor') || str_contains($f::class, 'redactor')) {
                $text[] = $option;
            }
        }
        return Craft::$app->getView()->renderTemplate('seo-meta-helper/field-settings', [
            'field' => $this,
            'textFields' => $text,
            'assetFields' => $assets,
        ]);
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if ($value instanceof MetaValue) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            $value = Json::decodeIfJson($value);
        }
        if (!is_array($value)) {
            return null;
        }
        $meta = MetaValue::from($value);
        return $meta->isEmpty() ? null : $meta;
    }

    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return $value instanceof MetaValue ? Json::encode($value) : null;
    }

    protected function searchKeywords(mixed $value, ElementInterface $element): string
    {
        return $value instanceof MetaValue ? trim($value->title . ' ' . $value->description) : '';
    }

    public function getPreviewHtml(mixed $value, ElementInterface $element): string
    {
        return $value instanceof MetaValue ? htmlspecialchars($value->title, ENT_QUOTES) : '';
    }

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(FieldAsset::class);
        $settings = Plugin::getInstance()->getSettings();
        $value = $value instanceof MetaValue ? $value : new MetaValue();
        $site = $element?->getSite() ?? Craft::$app->getSites()->getCurrentSite();
        $fallback = '';
        if ($element && $this->descriptionSource !== '') {
            $resolved = Meta::resolve($element);
            $fallback = $value->description === '' ? (string)($resolved['description'] ?? '') : '';
        }
        return $view->renderTemplate('seo-meta-helper/input', [
            'name' => $this->handle,
            'id' => $this->getInputId(),
            'value' => $value,
            'entryTitle' => (string)($element->title ?? ''),
            'fallbackDescription' => $fallback,
            'url' => $element?->getUrl() ?? rtrim((string)$site->getBaseUrl(), '/') . '/',
            'suffix' => str_replace('{siteName}', $site->getName(), $settings->titleSuffix),
            'elementId' => $element?->id,
            'siteId' => $element?->siteId,
            'live' => (bool)($element?->id && $element->getUrl()),
            'metrics' => $settings->metrics,
            'sample' => false,
        ]);
    }
}
