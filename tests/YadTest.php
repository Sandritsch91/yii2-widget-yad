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

    public function testModelDatetime(): void
    {
        $model = new DynamicModel(['start' => '2026-11-20 15:05:00']);
        $model->addRule('start', 'safe');
        $html = Yad::widget([
            'model' => $model,
            'attribute' => 'start',
            'mode' => Yad::MODE_DATETIME,
            'options' => ['id' => 'start'],
        ]);

        $this->assertMatchesRegularExpression(
            '/<input type="text" id="start" name="DynamicModel\[start\]" value="20.11.2026 15:05"/',
            $html
        );
        $this->assertStringNotContainsString('type="hidden"', $html);

        $js = $this->registeredJs();
        $this->assertStringContainsString('"showTime":true', $js);
        $this->assertStringContainsString('"timeFormat":"HH:mm"', $js);
        $this->assertStringNotContainsString('altField', $js);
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
    public function testInvalidValueIsRenderedRaw(string $mode, string $value): void
    {
        $html = Yad::widget(['name' => 'd', 'id' => 'd', 'value' => $value, 'mode' => $mode]);

        $this->assertMatchesRegularExpression('/ id="d" name="d" value="' . preg_quote($value, '/') . '"/', $html);
        $this->assertStringNotContainsString('setDate', $this->registeredJs());
    }

    public static function invalidValueProvider(): array
    {
        return [
            'overflow date' => [Yad::MODE_DATE, '31.02.2025'],
            'overflow ISO date' => [Yad::MODE_DATE, '2025-02-31'],
            'overflow datetime' => [Yad::MODE_DATETIME, '31.02.2025 10:00'],
            'overflow ISO datetime' => [Yad::MODE_DATETIME, '2025-02-31T23:15:00'],
            'overflow time' => [Yad::MODE_TIME, '24:30'],
            'overflow minutes' => [Yad::MODE_TIME, '10:75'],
            'unparsable date' => [Yad::MODE_DATE, '45.13.2024'],
            'unparsable datetime' => [Yad::MODE_DATETIME, 'tomorrow-ish'],
        ];
    }

    #[DataProvider('validValueProvider')]
    public function testValidValue(string $mode, string $value, string $display, string $setDate): void
    {
        $html = Yad::widget(['name' => 'd', 'id' => 'd', 'value' => $value, 'mode' => $mode, 'separator' => ' um ']);

        $this->assertMatchesRegularExpression('/ id="d" name="d" value="' . preg_quote($display, '/') . '"/', $html);
        $this->assertStringContainsString("dp.setDate(new Date($setDate));", $this->registeredJs());
    }

    public static function validValueProvider(): array
    {
        return [
            'date' => [Yad::MODE_DATE, '28.02.2025', '28.02.2025', '2025, 1, 28, 0, 0, 0'],
            'leap day' => [Yad::MODE_DATE, '29.02.2024', '29.02.2024', '2024, 1, 29, 0, 0, 0'],
            'ISO date' => [Yad::MODE_DATE, '2025-02-28', '28.02.2025', '2025, 1, 28, 0, 0, 0'],
            'lenient date' => [Yad::MODE_DATE, '1.2.2025', '01.02.2025', '2025, 1, 1, 0, 0, 0'],
            'datetime' => [Yad::MODE_DATETIME, '28.02.2025 um 23:15', '28.02.2025 um 23:15', '2025, 1, 28, 23, 15, 0'],
            'ISO datetime' => [Yad::MODE_DATETIME, '2025-02-28T23:15:00', '28.02.2025 um 23:15', '2025, 1, 28, 23, 15, 0'],
            'time' => [Yad::MODE_TIME, '07:05', '07:05', '1970, 0, 1, 7, 5, 0'],
            'timestamp' => [Yad::MODE_DATETIME, '1740784500', '28.02.2025 um 23:15', '2025, 1, 28, 23, 15, 0'],
        ];
    }

    public function testDisplayValueIsNotShiftedByTimeZones(): void
    {
        $this->mockApplication(['timeZone' => 'Europe/Zurich', 'components' => ['formatter' => ['timeZone' => 'Europe/Zurich']]]);
        $html = Yad::widget(['name' => 'd', 'id' => 'd', 'value' => '28.02.2025 23:15', 'mode' => Yad::MODE_DATETIME]);

        $this->assertStringContainsString('id="d" name="d" value="28.02.2025 23:15"', $html);
        $this->assertStringContainsString('dp.setDate(new Date(2025, 1, 28, 23, 15, 0));', $this->registeredJs());
    }

    /**
     * The formatter's zone differs from the application's, west and east of UTC. A value in the display format
     * is wall-clock time in the formatter's zone and must come out unchanged: a date parsed at UTC midnight
     * would show the previous day in Los Angeles.
     */
    #[DataProvider('timeZoneProvider')]
    public function testDisplayValueInFormatterTimeZone(string $appZone, string $formatterZone, string $mode, string $value, string $setDate): void
    {
        $this->mockApplication(['timeZone' => $appZone, 'components' => ['formatter' => ['timeZone' => $formatterZone]]]);
        $html = Yad::widget(['name' => 'd', 'id' => 'd', 'value' => $value, 'mode' => $mode]);

        $this->assertStringContainsString('id="d" name="d" value="' . $value . '"', $html);
        $this->assertStringContainsString("dp.setDate(new Date($setDate));", $this->registeredJs());
    }

    public static function timeZoneProvider(): array
    {
        return [
            'date, west' => ['Pacific/Auckland', 'America/Los_Angeles', Yad::MODE_DATE, '01.03.2025', '2025, 2, 1, 0, 0, 0'],
            'date, east' => ['America/Los_Angeles', 'Pacific/Auckland', Yad::MODE_DATE, '01.03.2025', '2025, 2, 1, 0, 0, 0'],
            'datetime, west' => ['Pacific/Auckland', 'America/Los_Angeles', Yad::MODE_DATETIME, '01.03.2025 00:30', '2025, 2, 1, 0, 30, 0'],
            'datetime, east' => ['America/Los_Angeles', 'Pacific/Auckland', Yad::MODE_DATETIME, '01.03.2025 23:30', '2025, 2, 1, 23, 30, 0'],
            'time, west' => ['Pacific/Auckland', 'America/Los_Angeles', Yad::MODE_TIME, '00:30', '1970, 0, 1, 0, 30, 0'],
        ];
    }

    /**
     * The README's way to store a machine-readable value: Yii's date validator converts the submitted text,
     * and the widget shows the stored value as the same text again. Values with a time are stored in UTC
     * (the validator's `timestampAttributeTimeZone`), dates as calendar dates.
     */
    #[DataProvider('timestampRuleProvider')]
    public function testTimestampRuleRoundTrip(string $zone, string $mode, array $rule, string $submitted, mixed $stored): void
    {
        $this->mockApplication(['timeZone' => $zone, 'components' => ['formatter' => ['timeZone' => $zone]]]);
        $model = new DynamicModel(['value' => $submitted]);
        $model->addRule('value', array_shift($rule), $rule);

        $this->assertTrue($model->validate(), implode(' ', $model->getErrorSummary(true)));
        $this->assertSame($stored, $model->value);

        $html = Yad::widget(['model' => $model, 'attribute' => 'value', 'mode' => $mode, 'options' => ['id' => 'v']]);
        $this->assertStringContainsString('id="v" name="DynamicModel[value]" value="' . $submitted . '"', $html);
    }

    public static function timestampRuleProvider(): array
    {
        $date = ['date', 'timestampAttribute' => 'value', 'timestampAttributeFormat' => 'php:Y-m-d'];
        $datetime = ['datetime', 'format' => 'php:d.m.Y H:i', 'timestampAttribute' => 'value', 'timestampAttributeFormat' => 'php:Y-m-d H:i:s'];
        $unix = ['datetime', 'format' => 'php:d.m.Y H:i', 'timestampAttribute' => 'value'];
        $time = ['time', 'timestampAttribute' => 'value', 'timestampAttributeFormat' => 'php:H:i:s'];

        return [
            'date, UTC' => ['UTC', Yad::MODE_DATE, $date, '01.03.2025', '2025-03-01'],
            'date, west' => ['America/Los_Angeles', Yad::MODE_DATE, $date, '01.03.2025', '2025-03-01'],
            'date, east' => ['Pacific/Auckland', Yad::MODE_DATE, $date, '01.03.2025', '2025-03-01'],
            'datetime, west' => ['America/Los_Angeles', Yad::MODE_DATETIME, $datetime, '01.03.2025 23:30', '2025-03-02 07:30:00'],
            'datetime, east' => ['Pacific/Auckland', Yad::MODE_DATETIME, $datetime, '01.03.2025 00:30', '2025-02-28 11:30:00'],
            'datetime as timestamp, east' => ['Pacific/Auckland', Yad::MODE_DATETIME, $unix, '01.03.2025 00:30', 1740742200],
            'time' => ['UTC', Yad::MODE_TIME, $time, '00:30', '00:30:00'],
        ];
    }

    public function testLocalizedMonthNames(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('Month names other than English are parsed with ext-intl only.');
        }
        $this->mockApplication(['language' => 'de']);
        $html = Yad::widget(['name' => 'd', 'id' => 'd', 'value' => '17. Mai 1991', 'dateFormat' => 'd. MMMM y']);

        $this->assertStringContainsString('id="d" name="d" value="17. Mai 1991"', $html);
        $this->assertStringContainsString('dp.setDate(new Date(1991, 4, 17, 0, 0, 0));', $this->registeredJs());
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
