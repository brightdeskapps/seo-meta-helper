<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;
use yii\web\View;

final class FieldAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/assets';
        $this->depends = [CpAsset::class];
        $this->js = ['field.js'];
        $this->css = ['field.css'];
        $this->jsOptions = ['type' => 'module', 'position' => View::POS_END];
        parent::init();
    }
}
