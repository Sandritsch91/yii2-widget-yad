# Changelog

## 1.4.0 (2026-12-07)

- yad locales are found by their file instead of a built-in list, so new yad locales work without an update.
  The `Yad::LOCALES` constant is removed.

## 1.3.0 (2026-12-06)

- **Breaking:** the `submitFormat` property is removed. The visible input is always submitted in the display
  format; convert it with Yii's date validator and its `timestampAttribute`, see the README. Code that
  configures `submitFormat` fails with an unknown property error, and `isValidValue()` no longer takes a
  second parameter.
- Values in the display format are parsed with Yii's `DateValidator` instead of custom code. With
  ext-intl, formats with month or day names (e.g. `d. MMMM y` → `17. Mai 1991`) are now recognized in any
  language; before, only English names were.

## 1.2.0 (2026-12-01)

- Require yad 1.2.1: emptying the input clears the hidden submit input, and invalid text is copied to it as
  typed, so server-side validation rejects it.
- Fix: a value that is not a real date (e.g. `31.02.2025`) was rolled over by PHP and re-rendered as a
  different, valid date (`03.03.2025`), also in the hidden submit input and the picker. Values in the display
  or submit format are now parsed strictly; invalid ones are shown as entered and the picker starts empty.
  When the model attribute has errors, text in other formats is shown as entered as well. A value in the
  display format is always shown exactly as entered, without time zone conversion.
- `bootstrapAsset` property: a bundle (e.g. `yii\bootstrap5\BootstrapAsset`) that yad's Bootstrap 5 theme
  depends on, so the theme loads after Bootstrap even when the widget renders before the layout.

## 1.1.0 (2026-11-14)

- Require PHP 8.2 and Yii 2.0.49 or later. Properties, parameters and return values are typed: subclasses that
  override methods (e.g. `init()`, `run()`, `formatValue()`) must declare the same types.
- Require yad 1.2.
- `YadRange` widget: a start and an end picker linked with yad's `Yad.range()`, so the end cannot be before the
  start and both calendars highlight the range.

## 1.0.0 (2026-11-14)

- Initial release: `Yad` input widget for yad 1.1 with date, datetime and time modes, inline calendar,
  automatic locale loading, optional machine-readable submit value and the Bootstrap 5 theme.
