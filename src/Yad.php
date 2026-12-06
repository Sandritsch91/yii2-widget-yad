<?php

namespace sandritsch91\yii2\yad;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use Yii;
use yii\base\DynamicModel;
use yii\base\InvalidConfigException;
use yii\helpers\ArrayHelper;
use yii\helpers\FormatConverter;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\validators\DateValidator;
use yii\web\View;
use yii\widgets\InputWidget;

/**
 * Yad renders a date, datetime or time picker based on [yad](https://github.com/Sandritsch91/yad).
 *
 * ```php
 * echo $form->field($model, 'birthday')->widget(Yad::class);
 *
 * echo Yad::widget([
 *     'name' => 'meeting',
 *     'mode' => Yad::MODE_DATETIME,
 *     'clientOptions' => ['minDate' => 0, 'stepMinute' => 15],
 * ]);
 * ```
 *
 * The display format follows the application's formatter ([[dateFormat]], [[timeFormat]]), so the value the
 * picker writes is the value Yii formats and parses on the server. Texts, first day of the week and the
 * like come from the yad locale matching [[language]].
 */
class Yad extends InputWidget
{
    public const MODE_DATE = 'date';
    public const MODE_DATETIME = 'datetime';
    public const MODE_TIME = 'time';

    /**
     * Locales shipped by yad as `dist/i18n/<key>.umd.js`. English is built in and needs no file.
     */
    public const LOCALES = [
        'af', 'ar', 'az', 'be', 'bg', 'bn', 'bs', 'ca', 'cs', 'cy', 'da', 'de', 'de-AT', 'de-CH', 'el',
        'en-AU', 'en-CA', 'en-GB', 'en-IE', 'en-IN', 'en-NZ', 'en-ZA', 'eo', 'es', 'es-AR', 'es-MX', 'et',
        'eu', 'fa', 'fi', 'fil', 'fo', 'fr', 'fr-BE', 'fr-CA', 'fr-CH', 'ga', 'gl', 'he', 'hi', 'hr', 'hu',
        'hy', 'id', 'is', 'it', 'it-CH', 'ja', 'ka', 'kk', 'ko', 'lt', 'lv', 'mk', 'ms', 'nb', 'nl', 'nl-BE',
        'nn', 'pl', 'pt', 'pt-BR', 'ro', 'ru', 'sk', 'sl', 'sq', 'sr', 'sr-Latn', 'sv', 'sw', 'ta', 'th',
        'tr', 'uk', 'ur', 'uz', 'vi', 'zh-CN', 'zh-HK', 'zh-TW',
    ];

    /**
     * Locale keys of yad that have no file of their own.
     */
    public const LOCALE_ALIASES = [
        'no' => 'nb',
        'zh' => 'zh-CN',
        'pt-PT' => 'pt',
        'sr-Cyrl' => 'sr',
    ];

    /**
     * @var string what to pick: [[MODE_DATE]], [[MODE_DATETIME]] or [[MODE_TIME]].
     */
    public string $mode = self::MODE_DATE;
    /**
     * @var bool whether to render an always visible calendar instead of a popup. The value is kept in a
     * hidden input; its `id` is the widget's input id, the calendar gets `<id>-yad`.
     */
    public bool $inline = false;
    /**
     * @var string|null the language whose yad locale (texts, first day of the week, ...) is used, e.g.
     * `de-CH`. It falls back to the language without region (`de`), then English.
     * Defaults to the application language.
     */
    public ?string $language = null;
    /**
     * @var string|null the date format as an ICU pattern (`dd.MM.yyyy`), a `php:` format (`php:d.m.Y`) or
     * `short`, `medium`, `long`, `full`. Defaults to the formatter's `dateFormat`.
     */
    public ?string $dateFormat = null;
    /**
     * @var string|null the time format, written like [[dateFormat]]. Defaults to the formatter's `timeFormat`.
     */
    public ?string $timeFormat = null;
    /**
     * @var string the text between date and time in [[MODE_DATETIME]].
     */
    public string $separator = ' ';
    /**
     * @var string|null colour mode: `light`, `dark` or `auto` (follows the operating system).
     * `null` keeps yad's default (light). Has no effect with [[bootstrapTheme]].
     */
    public ?string $theme = null;
    /**
     * @var bool whether to load yad's Bootstrap 5 theme. Bootstrap's stylesheet must be registered before,
     * see [[bootstrapAsset]].
     */
    public bool $bootstrapTheme = false;
    /**
     * @var string|null the asset bundle that loads Bootstrap's stylesheet, e.g. `yii\bootstrap5\BootstrapAsset`.
     * With [[bootstrapTheme]], yad's theme depends on it, so it loads after Bootstrap even when the widget
     * renders before the layout registers Bootstrap. `null` adds no dependency.
     */
    public ?string $bootstrapAsset = null;
    /**
     * @var array options for yad, see https://github.com/Sandritsch91/yad/blob/main/docs/options.md.
     * Use [[\yii\web\JsExpression]] for callbacks such as `onSelect` or `beforeShowDay`.
     * Set the formats through [[dateFormat]] and [[timeFormat]], not here, so the server formats the
     * value the same way.
     */
    public array $clientOptions = [];
    /**
     * @var array<string, string> DOM event handlers for the input, e.g. `['change' => 'function (e) { ... }']`.
     * yad dispatches `input` and `change` when the user changes the value of a popup picker.
     * An inline calendar has no visible input: use the `onSelect` option instead.
     */
    public array $clientEvents = [];
    /**
     * @var array HTML attributes of the calendar container in [[inline]] mode.
     */
    public array $containerOptions = [];

    /**
     * {@inheritdoc}
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();

        if (!in_array($this->mode, [self::MODE_DATE, self::MODE_DATETIME, self::MODE_TIME], true)) {
            throw new InvalidConfigException("Invalid mode \"$this->mode\".");
        }
        $formatter = Yii::$app->formatter;
        $this->language ??= Yii::$app->language;
        $this->dateFormat ??= $formatter->dateFormat;
        $this->timeFormat ??= $formatter->timeFormat;
        if (!$this->inline && !array_key_exists('autocomplete', $this->options)) {
            $this->options['autocomplete'] = 'off';
        }
    }

    /**
     * {@inheritdoc}
     */
    public function run(): string
    {
        $id = $this->options['id'];
        $dateIcu = $this->resolveIcuPattern($this->dateFormat, 'date');
        $timeIcu = $this->resolveIcuPattern($this->timeFormat, 'time');
        $value = $this->hasModel() ? Html::getAttributeValue($this->model, $this->attribute) : $this->value;

        $parsed = is_string($value) ? $this->parseStrict($value, $dateIcu, $timeIcu, $this->separator) : null;
        $valid = true;
        if ($parsed !== null) {
            // in the display format already: show it exactly as entered
            $displayValue = $value;
            $value = $parsed;
        } elseif ($this->isValidValue($value)) {
            $displayValue = $this->formatValue($value, $dateIcu, $timeIcu, $this->separator);
        } else {
            // not a valid date: never show a different one (e.g. 31.02. rolled over to 03.03.)
            $displayValue = (string)$value;
            $valid = false;
        }

        $clientOptions = [
            'dateFormat' => FormatConverter::convertDateIcuToJui($dateIcu, 'date', $this->language),
            'timeFormat' => static::convertTimeIcuToYad($timeIcu),
            'separator' => $this->separator,
        ];
        match ($this->mode) {
            self::MODE_DATETIME => $clientOptions['showTime'] = true,
            self::MODE_TIME => $clientOptions['timeOnly'] = true,
            default => null,
        };
        if ($this->theme !== null) {
            $clientOptions['theme'] = $this->theme;
        }

        if ($this->inline) {
            $clientOptions['altField'] = '#' . $id;
        }
        $clientOptions = ArrayHelper::merge($clientOptions, $this->clientOptions);

        if ($this->inline) {
            $containerOptions = $this->containerOptions;
            $containerOptions['id'] ??= "$id-yad";
            $html = $this->renderHidden($id, $displayValue) . Html::tag('div', '', $containerOptions);
            $targetId = $containerOptions['id'];
        } else {
            $options = $this->options;
            $options['value'] = $displayValue;
            $html = $this->hasModel()
                ? Html::activeTextInput($this->model, $this->attribute, $options)
                : Html::textInput($this->name, $displayValue, $options);
            $targetId = $id;
        }
        $this->registerClientScript($targetId, $clientOptions, $valid ? $this->getDateParts($value) : null);

        return $html;
    }

    /**
     * Returns the yad locale key for a language, or `null` for English (built in).
     *
     * @param string $language e.g. `de-CH`, `pt_br` or `zh-Hant-TW`
     */
    public static function resolveLocale(string $language): ?string
    {
        return static::resolveLocales($language)[0] ?? null;
    }

    /**
     * Returns the yad locale keys for a language, most specific first: `de-CH` gives `['de-CH', 'de']`.
     *
     * @return string[] empty for English (built in) and unknown languages
     */
    public static function resolveLocales(string $language): array
    {
        $parts = preg_split('/[-_]/', $language);
        foreach ($parts as $i => $part) {
            $parts[$i] = match (true) {
                $i === 0 => strtolower($part),
                strlen($part) === 4 => ucfirst(strtolower($part)), // script, e.g. Latn
                default => strtoupper($part),                      // region, e.g. CH
            };
        }

        $candidates = [implode('-', $parts)];
        if (count($parts) > 2) {
            $candidates[] = $parts[0] . '-' . end($parts); // zh-Hant-TW -> zh-TW
        }
        for ($n = count($parts) - 1; $n > 0; $n--) {
            $candidates[] = implode('-', array_slice($parts, 0, $n));
        }
        $keys = [];
        foreach ($candidates as $key) {
            $key = self::LOCALE_ALIASES[$key] ?? $key;
            if (in_array($key, self::LOCALES, true) && !in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Converts an ICU time pattern into a yad (jQuery UI Timepicker) time format.
     *
     * @param string $pattern e.g. `HH:mm:ss` or `h:mm a`
     * @return string e.g. `HH:mm:ss` or `h:mm TT`
     */
    public static function convertTimeIcuToYad(string $pattern): string
    {
        $result = '';
        $length = strlen($pattern);
        for ($i = 0; $i < $length;) {
            $char = $pattern[$i];
            if ($char === "'") {
                if ($i + 1 < $length && $pattern[$i + 1] === "'") {
                    $result .= "''";
                    $i += 2;
                    continue;
                }
                $end = strpos($pattern, "'", $i + 1);
                if ($end === false) {
                    $end = $length;
                }
                $result .= substr($pattern, $i, $end - $i) . "'";
                $i = $end + 1;
                continue;
            }
            if (!ctype_alpha($char)) {
                $result .= $char;
                $i++;
                continue;
            }
            $count = strspn($pattern, $char, $i);
            $i += $count;
            $result .= match ($char) {
                'H', 'k' => $count > 1 ? 'HH' : 'H',
                'h', 'K' => $count > 1 ? 'hh' : 'h',
                'm' => $count > 1 ? 'mm' : 'm',
                's' => $count > 1 ? 'ss' : 's',
                'S' => 'l',
                'a', 'b', 'B' => 'TT',
                default => '', // time zones and date fields are not supported by yad's time format
            };
        }

        return trim(preg_replace('/\s{2,}/', ' ', $result));
    }

    /**
     * Turns `php:` formats and the names `short`, `medium`, `long` and `full` into an ICU pattern.
     *
     * @param string $type `date` or `time`
     */
    protected function resolveIcuPattern(string $format, string $type): string
    {
        if (str_starts_with($format, 'php:')) {
            return FormatConverter::convertDatePhpToIcu(substr($format, 4));
        }
        // the values of IntlDateFormatter::SHORT ... FULL, which do not exist without ext-intl
        $style = match ($format) {
            'short' => 3,
            'medium' => 2,
            'long' => 1,
            'full' => 0,
            default => null,
        };
        if ($style === null) {
            return $format;
        }
        if (!extension_loaded('intl')) {
            return FormatConverter::convertDatePhpToIcu(FormatConverter::convertDateIcuToPhp($format, $type, $this->language));
        }
        $formatter = $type === 'date'
            ? new IntlDateFormatter($this->language, $style, IntlDateFormatter::NONE)
            : new IntlDateFormatter($this->language, IntlDateFormatter::NONE, $style);

        return $formatter->getPattern();
    }

    /**
     * Parses a value strictly in a format: it must be a real date and time (no `31.02.` rolling over to
     * `03.03.`), and formatting it again must give the same text.
     *
     * Parsing is done by Yii's [[DateValidator]]: with ext-intl it reads localized month and day names,
     * without it falls back to `DateTime::createFromFormat()`.
     *
     * @param string $dateIcu the date pattern, used in [[MODE_DATE]] and [[MODE_DATETIME]]
     * @param string $timeIcu the time pattern, used in [[MODE_TIME]] and [[MODE_DATETIME]]
     * @return DateTimeImmutable|null the date in the formatter's time zone, `null` if the value does not match
     */
    protected function parseStrict(string $value, string $dateIcu, string $timeIcu, string $separator): ?DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }
        $timeZone = Yii::$app->formatter->timeZone;
        [$type, $format] = match ($this->mode) {
            self::MODE_DATETIME => [DateValidator::TYPE_DATETIME, $dateIcu . static::quoteIcuLiteral($separator) . $timeIcu],
            // a time is parsed on a fixed day: without ext-intl the validator would use today, which differs
            // from the intl parser and rejects times that do not exist today because of a DST change
            self::MODE_TIME => [DateValidator::TYPE_DATETIME, "yyyy-MM-dd'T'" . $timeIcu],
            default => [DateValidator::TYPE_DATE, $dateIcu],
        };
        if ($this->mode === self::MODE_TIME) {
            $value = '1970-01-01T' . $value;
        }
        $validator = new DateValidator([
            'type' => $type,
            'format' => $format,
            'locale' => $this->language,
            // the formatter's zone for every format: by default the validator uses the application's zone,
            // and UTC for formats without a time, which can move a date to the previous day when formatted
            'timeZone' => $timeZone,
            'defaultTimeZone' => $timeZone,
            'strictDateFormat' => true,
            'timestampAttribute' => 'timestamp',
        ]);
        $model = new DynamicModel(['value' => $value, 'timestamp' => null]);
        $validator->validateAttribute($model, 'value');
        if ($model->hasErrors() || $model->timestamp === null) {
            return null;
        }

        return (new DateTimeImmutable('@' . $model->timestamp))->setTimezone(new DateTimeZone($timeZone));
    }

    /**
     * Quotes text as a literal for an ICU date pattern, e.g. ` um ` becomes `' um '`.
     */
    protected static function quoteIcuLiteral(string $text): string
    {
        return $text === '' ? '' : "'" . str_replace("'", "''", $text) . "'";
    }

    /**
     * Returns whether a value that is not in the display format can be formatted without changing its meaning.
     *
     * Timestamps and DateTime objects are valid. Other text is valid if PHP parses it without warnings,
     * unless the model attribute has errors: then the value is shown as is.
     */
    protected function isValidValue(mixed $value): bool
    {
        if (!is_string($value) || $value === '' || is_numeric($value)) {
            return true;
        }
        if ($this->hasModel() && $this->model->hasErrors($this->attribute)) {
            return false;
        }
        try {
            new DateTimeImmutable($value);
        } catch (\Exception) {
            return false;
        }

        return !static::hasParseErrors();
    }

    /**
     * @return bool whether the last parsing of a date reported warnings or errors
     */
    protected static function hasParseErrors(): bool
    {
        $errors = DateTimeImmutable::getLastErrors();

        return $errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);
    }

    /**
     * Formats a value for the input according to [[mode]]. Values that cannot be parsed are returned as is.
     *
     * @param mixed $value a timestamp, a DateTime or a string the formatter understands
     */
    protected function formatValue(mixed $value, string $dateIcu, string $timeIcu, string $separator): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $formatter = Yii::$app->formatter;
        try {
            return match ($this->mode) {
                self::MODE_DATETIME => $formatter->asDatetime($value, $dateIcu) . $separator . $formatter->asDatetime($value, $timeIcu),
                self::MODE_TIME => $formatter->asTime($value, $timeIcu),
                default => $formatter->asDate($value, $dateIcu),
            };
        } catch (\Exception) {
            return (string)$value;
        }
    }

    /**
     * Returns the value as numbers, so the picker starts with the right date and time even when the server's
     * and the browser's month names differ (e.g. without ext-intl).
     *
     * @return int[]|null year, month (1-12), day, hour, minute, second; `null` if empty or not parsable
     */
    protected function getDateParts(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        $formatter = Yii::$app->formatter;
        try {
            $text = match ($this->mode) {
                self::MODE_DATETIME => $formatter->asDatetime($value, 'yyyy-M-d-H-m-s'),
                self::MODE_TIME => $formatter->asTime($value, 'yyyy-M-d-H-m-s'),
                default => $formatter->asDate($value, 'yyyy-M-d') . '-0-0-0',
            };
        } catch (\Exception) {
            return null;
        }

        return preg_match('/^\d+(-\d+){5}$/', $text) ? array_map('intval', explode('-', $text)) : null;
    }

    /**
     * Renders the hidden input that keeps the value of an [[inline]] calendar.
     */
    protected function renderHidden(string $id, string $value): string
    {
        $options = ['id' => $id, 'value' => $value];

        return $this->hasModel()
            ? Html::activeHiddenInput($this->model, $this->attribute, $options)
            : Html::hiddenInput($this->name, $value, $options);
    }

    /**
     * Registers the assets and the script that creates the picker.
     *
     * @param string $targetId id of the input (popup) or the container (inline)
     * @param int[]|null $dateParts the initial value, see [[getDateParts()]]
     */
    protected function registerClientScript(string $targetId, array $clientOptions, ?array $dateParts = null): void
    {
        $view = $this->getView();
        $bundle = YadAsset::register($view);
        if ($this->bootstrapTheme) {
            if ($this->bootstrapAsset !== null) {
                $theme = $view->getAssetManager()->getBundle(YadBootstrap5Asset::class);
                if (!in_array($this->bootstrapAsset, $theme->depends, true)) {
                    $theme->depends[] = $this->bootstrapAsset;
                }
            }
            YadBootstrap5Asset::register($view);
        }

        $locales = static::resolveLocales($this->language);
        if ($locales) {
            $bundle->addLocale($locales[0]);
        }
        // the most specific registered locale wins: a compressed bundle may hold "de" but not "de-CH"
        $lookup = array_map(fn(string $key): string => 'Yad.regional[' . Json::htmlEncode($key) . ']', $locales ?: ['']);
        $lookup[] = '{}';

        $js = [
            'var el = document.getElementById(' . Json::htmlEncode($targetId) . ');',
            'if (!el) { return; }',
            'var Yad = window.yad.Yad;',
            'var locale = ' . implode(' || ', $lookup) . ';',
            'var dp = new Yad(el, Object.assign({}, locale, ' . Json::htmlEncode($clientOptions) . '));',
        ];
        if ($dateParts !== null) {
            [$y, $m, $d, $h, $i, $s] = $dateParts;
            $month = $m - 1;
            $js[] = "dp.setDate(new Date($y, $month, $d, $h, $i, $s));";
        }
        if (!$this->inline) {
            foreach ($this->clientEvents as $event => $handler) {
                $js[] = 'el.addEventListener(' . Json::htmlEncode($event) . ', ' . $handler . ');';
            }
        }

        // POS_END: runs after the asset files and the markup, without requiring jQuery like POS_READY does
        $view->registerJs("(function () {\n    " . implode("\n    ", $js) . "\n})();", View::POS_END);
    }
}
