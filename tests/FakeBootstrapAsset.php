<?php

namespace sandritsch91\yii2\yad\tests;

use yii\web\AssetBundle;

/**
 * Stands in for `yii\bootstrap5\BootstrapAsset`, which is not a dependency of this package.
 */
class FakeBootstrapAsset extends AssetBundle
{
    public $baseUrl = '/vendor';
    public $css = ['fake-bootstrap.css'];
}
