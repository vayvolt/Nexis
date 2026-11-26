<?php
/**
 * Dropdown language switcher (same interaction pattern as the public theme).
 *
 * Expected:
 * - callable(string): string $e
 * - callable(string, array=, ?string=): string $t
 * - string $localeMenuCurrent
 * - callable(string $code): string $localeMenuHref
 * - ?string $localeMenuAria
 */
$t = $t ?? static fn (string $key, array $replace = [], ?string $default = null): string => $default ?? $key;
$localeMenuCurrent = \Nexis\I18n\Translator::normalizeUiLocale((string) ($localeMenuCurrent ?? 'de'));
$localeMenuAria = (string) ($localeMenuAria ?? $t('admin.ui_locale'));
$localeMenuHref = $localeMenuHref ?? static fn (string $code): string => '?lang=' . rawurlencode($code);
$codes = \Nexis\I18n\Translator::supportedUiLocales();
if (count($codes) < 2) {
    return;
}
?>
<nav class="ui-locale-menu" aria-label="<?php echo $e($localeMenuAria) ?>">
    <details class="ui-locale-menu__details">
        <summary>
            <span class="ui-locale-menu__code"><?php echo $e(strtoupper($localeMenuCurrent)) ?></span>
            <span class="ui-locale-menu__caret" aria-hidden="true"></span>
        </summary>
        <div class="ui-locale-menu__list" role="list">
            <?php foreach ($codes as $code): ?>
                <?php
                $label = $t('admin.locale.' . $code, [], strtoupper($code));
                $isCurrent = $code === $localeMenuCurrent;
                ?>
                <a
                    href="<?php echo $e($localeMenuHref($code)) ?>"
                    role="listitem"
                    <?php echo $isCurrent ? ' aria-current="true" class="is-active"' : '' ?>
                ><?php echo $e($label) ?></a>
            <?php endforeach; ?>
        </div>
    </details>
</nav>
