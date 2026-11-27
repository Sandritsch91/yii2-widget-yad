<?php

namespace sandritsch91\yii2\yad\tests;

use PHPUnit\Framework\Attributes\DataProvider;
use sandritsch91\yii2\yad\Yad;
use sandritsch91\yii2\yad\YadAsset;
use sandritsch91\yii2\yad\YadBootstrap5Asset;
use Yii;
use yii\base\DynamicModel;
use yii\base\InvalidConfigException;
use yii\web\JsExpression;

class YadTest extends TestCase
{
    #[DataProvider('localeProvider')]
    public function testResolveLocale(string $language, ?string $expected): void
    {
        $this->assertSame($expected, Yad::resolveLocale($language));
    }

    public static function localeProvider(): array
    {
        return [
            ['de', 'de'],
            ['de-CH', 'de-CH'],
            ['de-DE', 'de'],
            ['de_ch', 'de-CH'],
            ['pt-br', 'pt-BR'],
            ['pt-PT', 'pt'],
            ['no', 'nb'],
            ['zh', 'zh-CN'],
            ['zh-Hant-TW', 'zh-TW'],
            ['sr-Latn', 'sr-Latn'],
            ['sr-Cyrl', 'sr'],
            ['en', null],
            ['en-US', null],
            ['en-GB', 'en-GB'],
            ['xx', null],
        ];
    }

    public function testEveryLocaleHasAFile(): void
    {
        foreach (Yad::LOCALES as $key) {
            $this->assertFileExists(Yii::getAlias("@npm/sandritsch91--yad/dist/i18n/$key.umd.js"));
        }
    }

    #[DataProvider('timeFormatProvider')]
    public function testConvertTimeIcuToYad(string $icu, string $expected): void
    {
        $this->assertSame($expected, Yad::convertTimeIcuToYad($icu));
    }

    public static function timeFormatProvider(): array
    {
        return [
            ['HH:mm', 'HH:mm'],
            ['H:mm:ss', 'H:mm:ss'],
            ['h:mm a', 'h:mm TT'],
            ['HH:mm:ss.SSS', 'HH:mm:ss.l'],
            ["HH 'h' mm", "HH 'h' mm"],
            ['HH:mm:ss zzzz', 'HH:mm:ss'],
        ];
    }

    public function testInvalidMode(): void
    {
        $this->expectException(InvalidConfigException::class);
        Yad::widget(['name' => 'd', 'mode' => 'week']);
    }

    public function testDateInput(): void
    {
        $html = Yad::widget(['name' => 'd', 'value' => '2026-11-20', 'id' => 'd']);

        $this->assertStringContainsString('name="d"', $html);
        $this->assertStringContainsString('value="20.11.2026"', $html);
        $this->assertStringContainsString('autocomplete="off"', $html);

        $js = $this->registeredJs();
        $this->assertStringContainsString('"dateFormat":"dd.mm.yy"', $js);
        $this->assertStringContainsString('Yad.regional["de-CH"]', $js);
        $this->assertStringContainsString('dp.setDate(new Date(2026, 10, 20, 0, 0, 0));', $js);
        $this->assertSame(['yad.umd.js', 'i18n/de-CH.umd.js'], Yii::$app->view->assetBundles[YadAsset::class]->js);
    }

    public function testModelDatetimeWithSubmitFormat(): void
    {
        $model = new DynamicModel(['start' => '2026-11-20 15:05:00']);
        $model->addRule('start', 'safe');
        $html = Yad::widget([
            'model' => $model,
            'attribute' => 'start',
            'mode' => Yad::MODE_DATETIME,
            'submitFormat' => ['separator' => 'T'],
            'options' => ['id' => 'start'],
        ]);

        $this->assertMatchesRegularExpression('/<input type="text" id="start"[^>]*value="20.11.2026 15:05"/', $html);
        $this->assertStringNotContainsString('type="text" id="start" name=', $html);
        $this->assertMatchesRegularExpression(
            '/<input type="hidden" id="start-value" name="DynamicModel\[start\]" value="2026-11-20T15:05:00"/',
            $html
        );

        $js = $this->registeredJs();
        $this->assertStringContainsString('"showTime":true', $js);
        $this->assertStringContainsString('"timeFormat":"HH:mm"', $js);
        $this->assertStringContainsString('"altField":"#start-value"', $js);
        $this->assertStringContainsString('"altFormat":"yy-mm-dd"', $js);
        $this->assertStringContainsString('"altTimeFormat":"HH:mm:ss"', $js);
        $this->assertStringContainsString('"altSeparator":"T"', $js);
        $this->assertStringContainsString('dp.setDate(new Date(2026, 10, 20, 15, 5, 0));', $js);
    }

    public function testInlineTime(): void
    {
        $html = Yad::widget([
            'name' => 't',
            'value' => '2026-11-20 08:30:00',
            'mode' => Yad::MODE_TIME,
            'inline' => true,
            'id' => 't',
        ]);

        $this->assertStringContainsString('<input type="hidden" id="t" name="t" value="08:30">', $html);
        $this->assertStringContainsString('<div id="t-yad"></div>', $html);

        $js = $this->registeredJs();
        $this->assertStringContainsString('document.getElementById("t-yad")', $js);
        $this->assertStringContainsString('"timeOnly":true', $js);
        $this->assertStringContainsString('"altField":"#t"', $js);
        $this->assertStringContainsString(', 8, 30, 0));', $js);
    }

    public function testClientOptionsEventsAndTheme(): void
    {
        Yad::widget([
            'name' => 'd',
            'id' => 'd',
            'language' => 'en-US',
            'dateFormat' => 'yyyy-MM-dd',
            'theme' => 'auto',
            'bootstrapTheme' => true,
            'clientOptions' => ['minDate' => 0, 'onSelect' => new JsExpression('function () {}')],
            'clientEvents' => ['change' => 'function (e) { console.log(e); }'],
        ]);

        $js = $this->registeredJs();
        $this->assertStringContainsString('"dateFormat":"yy-mm-dd"', $js);
        $this->assertStringContainsString('"theme":"auto"', $js);
        $this->assertStringContainsString('"minDate":0', $js);
        $this->assertStringContainsString('"onSelect":function () {}', $js);
        $this->assertStringContainsString('Yad.regional[""]', $js);
        $this->assertStringContainsString('el.addEventListener("change", function (e) { console.log(e); });', $js);
        $this->assertArrayHasKey(YadBootstrap5Asset::class, Yii::$app->view->assetBundles);
        $this->assertSame(['yad.umd.js'], Yii::$app->view->assetBundles[YadAsset::class]->js);
    }

    public function testEmptyAndUnparsableValues(): void
    {
        $this->assertStringContainsString('value=""', Yad::widget(['name' => 'd', 'value' => null]));
        $this->assertStringContainsString('value="not a date"', Yad::widget(['name' => 'd', 'value' => 'not a date']));
        $this->assertStringNotContainsString('setDate', $this->registeredJs());
    }

    public function testOverflowingDateIsRenderedAsEntered(): void
    {
        $model = new DynamicModel(['date' => '31.02.2025']);
        $model->addRule('date', 'date', ['format' => 'php:d.m.Y']);
        $this->assertFalse($model->validate());
        $html = Yad::widget(['model' => $model, 'attribute' => 'date', 'dateFormat' => 'php:d.m.Y', 'bootstrapTheme' => true]);

        $this->assertStringContainsString('value="31.02.2025"', $html);
        $this->assertStringNotContainsString('03.03.2025', $html);
        $this->assertStringNotContainsString('setDate', $this->registeredJs());
    }

    #[DataProvider('invalidValueProvider')]
    public function testInvalidValueIsRenderedRaw(string $mode, string $value, bool $submitFormat): void
    {
        $html = Yad::widget(['name' => 'd', 'id' => 'd', 'value' => $value, 'mode' => $mode, 'submitFormat' => $submitFormat]);

        $this->assertMatchesRegularExpression('/ id="d"[^>]* value="' . preg_quote($value, '/') . '"/', $html);
        if ($submitFormat) {
            // the hidden input gets the text as well, so the server rejects it
            $this->assertStringContainsString('id="d-value" name="d" value="' . $value . '"', $html);
        }
        $this->assertStringNotContainsString('setDate', $this->registeredJs());
    }

    public static function invalidValueProvider(): array
    {
        return [
            'overflow date' => [Yad::MODE_DATE, '31.02.2025', false],
            'overflow date, submit format' => [Yad::MODE_DATE, '31.02.2025', true],
            'overflow date in submit format' => [Yad::MODE_DATE, '2025-02-31', true],
            'overflow datetime' => [Yad::MODE_DATETIME, '31.02.2025 10:00', false],
            'overflow datetime, submit format' => [Yad::MODE_DATETIME, '31.02.2025 10:00', true],
            'overflow time' => [Yad::MODE_TIME, '24:30', false],
            'overflow time, submit format' => [Yad::MODE_TIME, '10:75', true],
            'unparsable date' => [Yad::MODE_DATE, '45.13.2024', false],
            'unparsable date, submit format' => [Yad::MODE_DATE, '45.13.2024', true],
            'unparsable datetime' => [Yad::MODE_DATETIME, 'tomorrow-ish', true],
        ];
    }

    #[DataProvider('validValueProvider')]
    public function testValidValue(string $mode, string $value, bool $submitFormat, string $display, ?string $submitted, string $setDate): void
    {
        $html = Yad::widget([
            'name' => 'd',
            'id' => 'd',
            'value' => $value,
            'mode' => $mode,
            'separator' => ' um ',
            'submitFormat' => $submitFormat,
        ]);

        $this->assertMatchesRegularExpression('/ id="d"[^>]* value="' . preg_quote($display, '/') . '"/', $html);
        if ($submitted !== null) {
            $this->assertStringContainsString('id="d-value" name="d" value="' . $submitted . '"', $html);
        }
        $this->assertStringContainsString("dp.setDate(new Date($setDate));", $this->registeredJs());
    }

    public static function validValueProvider(): array
    {
        return [
            'date' => [Yad::MODE_DATE, '28.02.2025', false, '28.02.2025', null, '2025, 1, 28, 0, 0, 0'],
            'leap day' => [Yad::MODE_DATE, '29.02.2024', true, '29.02.2024', '2024-02-29', '2024, 1, 29, 0, 0, 0'],
            'date in the submit format' => [Yad::MODE_DATE, '2025-02-28', true, '28.02.2025', '2025-02-28', '2025, 1, 28, 0, 0, 0'],
            'lenient date' => [Yad::MODE_DATE, '1.2.2025', false, '01.02.2025', null, '2025, 1, 1, 0, 0, 0'],
            'datetime' => [Yad::MODE_DATETIME, '28.02.2025 um 23:15', false, '28.02.2025 um 23:15', null, '2025, 1, 28, 23, 15, 0'],
            'datetime, submit format' => [Yad::MODE_DATETIME, '28.02.2025 um 23:15', true, '28.02.2025 um 23:15', '2025-02-28 23:15:00', '2025, 1, 28, 23, 15, 0'],
            'time' => [Yad::MODE_TIME, '07:05', false, '07:05', null, '1970, 0, 1, 7, 5, 0'],
            'time, submit format' => [Yad::MODE_TIME, '07:05', true, '07:05', '07:05:00', '1970, 0, 1, 7, 5, 0'],
        ];
    }

    public function testDisplayValueIsNotShiftedByTimeZones(): void
    {
        $this->mockApplication(['timeZone' => 'Europe/Zurich', 'components' => ['formatter' => ['timeZone' => 'Europe/Zurich']]]);
        $html = Yad::widget(['name' => 'd', 'id' => 'd', 'value' => '28.02.2025 23:15', 'mode' => Yad::MODE_DATETIME, 'submitFormat' => true]);

        $this->assertStringContainsString('id="d" value="28.02.2025 23:15"', $html);
        $this->assertStringContainsString('id="d-value" name="d" value="2025-02-28 23:15:00"', $html);
        $this->assertStringContainsString('dp.setDate(new Date(2025, 1, 28, 23, 15, 0));', $this->registeredJs());
    }

    public function testModelWithErrors(): void
    {
        // valid for PHP, but not in the display format: with errors the user's text is kept
        $model = new DynamicModel(['date' => '1.2.2025']);
        $model->addError('date', 'Too early.');
        $html = Yad::widget(['model' => $model, 'attribute' => 'date']);

        $this->assertStringContainsString('value="1.2.2025"', $html);
        $this->assertStringNotContainsString('setDate', $this->registeredJs());

        // a value that parses strictly is still a date the picker can show
        $this->mockApplication();
        $model = new DynamicModel(['date' => '28.02.2025']);
        $model->addError('date', 'Too early.');
        $html = Yad::widget(['model' => $model, 'attribute' => 'date']);

        $this->assertStringContainsString('value="28.02.2025"', $html);
        $this->assertStringContainsString('dp.setDate(new Date(2025, 1, 28, 0, 0, 0));', $this->registeredJs());

        // so is the submitted machine-readable value
        $this->mockApplication();
        $model = new DynamicModel(['date' => '2025-02-28']);
        $model->addError('date', 'Too early.');
        $html = Yad::widget(['model' => $model, 'attribute' => 'date', 'submitFormat' => true, 'options' => ['id' => 'date']]);

        $this->assertStringContainsString('id="date" value="28.02.2025"', $html);
        $this->assertStringContainsString('id="date-value" name="DynamicModel[date]" value="2025-02-28"', $html);
    }

    public function testBootstrapAsset(): void
    {
        $view = Yii::$app->view;
        Yad::widget(['name' => 'a', 'bootstrapTheme' => true, 'bootstrapAsset' => FakeBootstrapAsset::class]);
        Yad::widget(['name' => 'b', 'bootstrapTheme' => true, 'bootstrapAsset' => FakeBootstrapAsset::class]);

        $theme = $view->assetBundles[YadBootstrap5Asset::class];
        $this->assertSame([YadAsset::class, FakeBootstrapAsset::class], $theme->depends);

        ob_start();
        $view->beginPage();
        $view->head();
        $view->beginBody();
        $view->endBody();
        $view->endPage();
        $html = ob_get_clean();
        $bootstrap = strpos($html, 'fake-bootstrap.css');
        $this->assertNotFalse($bootstrap);
        $this->assertGreaterThan($bootstrap, strpos($html, 'bootstrap5.css'));
    }

    private function registeredJs(): string
    {
        return implode("\n", array_merge(...array_values(Yii::$app->view->js)));
    }
}
