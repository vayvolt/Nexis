<?php
/** @var callable(string, array<string, scalar|null>=, ?string=): string $t */
$t = $t ?? static fn (string $key, array $replace = [], ?string $default = null): string => $default ?? $key;
$logoUrl = (string) ($overrides['brand.logoUrl'] ?? $tokens['brand.logoUrl'] ?? '');
$logoMedia = $logoMedia ?? [];
$themeTabs = [
    'theme' => $t('admin.theme.active'),
    'layout' => $t('admin.theme.layout'),
    'motion' => $t('admin.theme.motion'),
    'colors' => $t('admin.theme.colors'),
];
$motionFields = [
    'token_motion_reveals' => [
        'key' => 'motion.reveals',
        'label' => $t('admin.theme.motion.reveals'),
        'hint' => $t('admin.theme.motion.reveals_hint'),
        'default' => 'true',
    ],
    'token_motion_hover' => [
        'key' => 'motion.hover',
        'label' => $t('admin.theme.motion.hover'),
        'hint' => $t('admin.theme.motion.hover_hint'),
        'default' => 'true',
    ],
    'token_motion_scrolledHeader' => [
        'key' => 'motion.scrolledHeader',
        'label' => $t('admin.theme.motion.scrolled'),
        'hint' => $t('admin.theme.motion.scrolled_hint'),
        'default' => 'true',
    ],
    'token_motion_backTop' => [
        'key' => 'motion.backTop',
        'label' => $t('admin.theme.motion.back_top'),
        'hint' => $t('admin.theme.motion.back_top_hint'),
        'default' => 'true',
    ],
    'token_motion_footerReveal' => [
        'key' => 'motion.footerReveal',
        'label' => $t('admin.theme.motion.footer_reveal'),
        'hint' => $t('admin.theme.motion.footer_reveal_hint'),
        'default' => 'false',
    ],
    'token_motion_smoothScroll' => [
        'key' => 'motion.smoothScroll',
        'label' => $t('admin.theme.motion.smooth_scroll'),
        'hint' => $t('admin.theme.motion.smooth_scroll_hint'),
        'default' => 'true',
    ],
    'token_motion_headerGlass' => [
        'key' => 'motion.headerGlass',
        'label' => $t('admin.theme.motion.header_glass'),
        'hint' => $t('admin.theme.motion.header_glass_hint'),
        'default' => 'true',
    ],
    'token_motion_navUnderline' => [
        'key' => 'motion.navUnderline',
        'label' => $t('admin.theme.motion.nav_underline'),
        'hint' => $t('admin.theme.motion.nav_underline_hint'),
        'default' => 'true',
    ],
    'token_motion_heroEntrance' => [
        'key' => 'motion.heroEntrance',
        'label' => $t('admin.theme.motion.hero_entrance'),
        'hint' => $t('admin.theme.motion.hero_entrance_hint'),
        'default' => 'true',
    ],
    'token_motion_readingProgress' => [
        'key' => 'motion.readingProgress',
        'label' => $t('admin.theme.motion.reading_progress'),
        'hint' => $t('admin.theme.motion.reading_progress_hint'),
        'default' => 'false',
    ],
];
?>
<h1><?php echo $e($t('admin.theme.title')) ?></h1>
<?php if ($notice !== ''): ?><p class="flash flash--success" role="status"><?php echo $e($notice) ?></p><?php endif; ?>

<div class="card locale-tabs" data-locale-tabs data-tabs-hash>
    <div class="locale-tabs__list" role="tablist" aria-label="<?php echo $e($t('admin.theme.title')) ?>">
        <?php $tabIndex = 0; foreach ($themeTabs as $tabId => $tabLabel): ?>
            <button
                type="button"
                class="locale-tabs__tab"
                role="tab"
                id="theme-tab-<?php echo $e($tabId) ?>"
                data-locale-tab="<?php echo $e($tabId) ?>"
                aria-controls="theme-panel-<?php echo $e($tabId) ?>"
                aria-selected="<?php echo $tabIndex === 0 ? 'true' : 'false' ?>"
                tabindex="<?php echo $tabIndex === 0 ? '0' : '-1' ?>"
            ><?php echo $e($tabLabel) ?></button>
        <?php $tabIndex++; endforeach; ?>
    </div>

    <div
        class="locale-tabs__panel"
        role="tabpanel"
        id="theme-panel-theme"
        data-locale-panel="theme"
        aria-labelledby="theme-tab-theme"
    >
        <p class="muted"><?php echo $e($t('admin.theme.active_hint')) ?></p>
        <?php
        /** @var array<string, array{installed: string, latest: string, downloadUrl: string|null}> $marketplaceUpdates */
        $marketplaceUpdates = is_array($marketplaceUpdates ?? null) ? $marketplaceUpdates : [];
        ?>
        <?php if ($marketplaceUpdates !== []): ?>
            <p class="flash" role="status">
                <?php echo $e($t('admin.theme.marketplace.updates_available', ['count' => (string) count($marketplaceUpdates)])) ?>
                | <a href="<?php echo $e($basePath) ?>/admin/theme/marketplace"><?php echo $e($t('admin.theme.marketplace.link')) ?></a>
            </p>
        <?php endif; ?>
        <?php if (!empty($marketplaceConfigured)): ?>
            <div
                data-marketplace-refresh="<?php echo !empty($marketplaceNeedsRefresh) ? '1' : '0' ?>"
                data-marketplace-refresh-url="<?php echo $e($basePath) ?>/admin/marketplace/refresh-updates"
                data-csrf="<?php echo $e($csrf) ?>"
            >
                <p style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                    <a class="btn btn-small" href="<?php echo $e($basePath) ?>/admin/theme/marketplace"><?php echo $e($t('admin.theme.marketplace.link')) ?></a>
                    <?php if (($marketplaceUrl ?? '') !== ''): ?>
                        <a class="btn btn-small" href="<?php echo $e((string) $marketplaceUrl) ?>/themes" target="_blank" rel="noopener"><?php echo $e($t('admin.theme.marketplace.open_directory')) ?></a>
                    <?php endif; ?>
                </p>
                <p class="muted" data-marketplace-refresh-status hidden style="font-size:.85rem;margin:.35rem 0 0">
                    <?php echo $e($t('admin.plugins.marketplace.update_check_running')) ?>
                </p>
            </div>
        <?php endif; ?>
        <form method="post" action="<?php echo $e($basePath) ?>/admin/theme/activate">
            <input type="hidden" name="_csrf" value="<?php echo $e($csrf) ?>">
            <div class="form-grid">
                <div class="form-grid__full">
                    <label for="theme">Theme</label>
                    <select id="theme" name="theme">
                        <?php foreach ($themes as $theme): ?>
                            <?php
                            $upd = $marketplaceUpdates[$theme->id] ?? null;
                            $label = $theme->name . ' (' . $theme->id . ($theme->extends ? ' | extends ' . $theme->extends : '') . ')';
                            ?>
                            <option value="<?php echo $e($theme->id) ?>" <?php echo $theme->id === $activeTheme ? 'selected' : '' ?>>
                                <?php echo $e($label) ?>
                                <?php if ($upd !== null): ?>
                                    — <?php echo $e($t('admin.theme.marketplace.update_to', ['version' => (string) ($upd['latest'] ?? '')])) ?>
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <p><button type="submit"><?php echo $e($t('admin.theme.activate')) ?></button></p>
        </form>
    </div>

    <form method="post" action="<?php echo $e($basePath) ?>/admin/theme/branding">
        <input type="hidden" name="_csrf" value="<?php echo $e($csrf) ?>">
        <input type="hidden" name="return_tab" value="layout" data-tabs-return="layout,motion,colors">

        <div
            class="locale-tabs__panel"
            role="tabpanel"
            id="theme-panel-layout"
            data-locale-panel="layout"
            aria-labelledby="theme-tab-layout"
            hidden
        >
            <p class="muted"><?php echo $e($t('admin.theme.layout_hint')) ?></p>
            <div class="form-grid">
                <div>
                    <label for="token_layout_nav_position"><?php echo $e($t('admin.theme.nav_position')) ?></label>
                    <select id="token_layout_nav_position" name="token_layout_nav_position">
                        <?php
                        $navPos = $overrides['layout.nav.position'] ?? $tokens['layout.nav.position'] ?? 'right';
                        foreach ([
                            'right' => $t('admin.theme.nav.right'),
                            'left' => $t('admin.theme.nav.left'),
                            'below' => $t('admin.theme.nav.below'),
                        ] as $value => $label):
                            ?>
                            <option value="<?php echo $e($value) ?>" <?php echo $navPos === $value ? 'selected' : '' ?>><?php echo $e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="token_layout_footer_position"><?php echo $e($t('admin.theme.footer_position')) ?></label>
                    <select id="token_layout_footer_position" name="token_layout_footer_position">
                        <?php
                        $footerPos = $overrides['layout.footer.position'] ?? $tokens['layout.footer.position'] ?? 'split';
                        foreach ([
                            'split' => $t('admin.theme.footer.split'),
                            'center' => $t('admin.theme.footer.center'),
                            'stack' => $t('admin.theme.footer.stack'),
                            'reverse' => $t('admin.theme.footer.reverse'),
                        ] as $value => $label):
                            ?>
                            <option value="<?php echo $e($value) ?>" <?php echo $footerPos === $value ? 'selected' : '' ?>><?php echo $e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="token_layout_pageTitle"><?php echo $e($t('admin.theme.page_title')) ?></label>
                    <select id="token_layout_pageTitle" name="token_layout_pageTitle">
                        <?php $pageTitle = $overrides['layout.pageTitle'] ?? $tokens['layout.pageTitle'] ?? 'hide'; ?>
                        <option value="hide" <?php echo $pageTitle === 'hide' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.page_title.hide')) ?></option>
                        <option value="show" <?php echo $pageTitle === 'show' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.page_title.show')) ?></option>
                    </select>
                </div>
                <div>
                    <label for="token_layout_max"><?php echo $e($t('admin.theme.content_width')) ?></label>
                    <input id="token_layout_max" name="token_layout_max" value="<?php echo $e($overrides['layout.max'] ?? $tokens['layout.max'] ?? '') ?>" placeholder="48rem">
                </div>
                <div>
                    <label for="token_layout_footer_showSiteName"><?php echo $e($t('admin.theme.footer_show_site_name')) ?></label>
                    <select id="token_layout_footer_showSiteName" name="token_layout_footer_showSiteName">
                        <?php $footerSite = $overrides['layout.footer.showSiteName'] ?? $tokens['layout.footer.showSiteName'] ?? 'true'; ?>
                        <option value="true" <?php echo $footerSite === 'true' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.show')) ?></option>
                        <option value="false" <?php echo $footerSite === 'false' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.hide')) ?></option>
                    </select>
                </div>
                <div>
                    <label for="token_layout_footer_showThemeName"><?php echo $e($t('admin.theme.footer_show_theme_name')) ?></label>
                    <select id="token_layout_footer_showThemeName" name="token_layout_footer_showThemeName">
                        <?php $footerTheme = $overrides['layout.footer.showThemeName'] ?? $tokens['layout.footer.showThemeName'] ?? 'true'; ?>
                        <option value="true" <?php echo $footerTheme === 'true' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.show')) ?></option>
                        <option value="false" <?php echo $footerTheme === 'false' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.hide')) ?></option>
                    </select>
                </div>
                <div>
                    <label for="token_brand_showSiteName"><?php echo $e($t('admin.theme.show_site_name')) ?></label>
                    <select id="token_brand_showSiteName" name="token_brand_showSiteName">
                        <?php $showName = $overrides['brand.showSiteName'] ?? $tokens['brand.showSiteName'] ?? 'true'; ?>
                        <option value="true" <?php echo $showName === 'true' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.show')) ?></option>
                        <option value="false" <?php echo $showName === 'false' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.hide_logo_only')) ?></option>
                    </select>
                </div>
                <div>
                    <label for="token_brand_logoInNav"><?php echo $e($t('admin.theme.logo_in_nav')) ?></label>
                    <select id="token_brand_logoInNav" name="token_brand_logoInNav">
                        <?php $logoInNav = $overrides['brand.logoInNav'] ?? $tokens['brand.logoInNav'] ?? 'false'; ?>
                        <option value="false" <?php echo $logoInNav === 'false' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.logo_in_nav.no')) ?></option>
                        <option value="true" <?php echo $logoInNav === 'true' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.logo_in_nav.yes')) ?></option>
                    </select>
                </div>
            </div>
        </div>

        <div
            class="locale-tabs__panel"
            role="tabpanel"
            id="theme-panel-motion"
            data-locale-panel="motion"
            aria-labelledby="theme-tab-motion"
            hidden
        >
            <p class="muted"><?php echo $e($t('admin.theme.motion_hint')) ?></p>
            <div class="form-grid form-grid--3">
                <?php foreach ($motionFields as $fieldId => $field): ?>
                    <?php
                    $motionValue = $overrides[$field['key']] ?? $tokens[$field['key']] ?? $field['default'];
                    if ($motionValue !== 'true' && $motionValue !== 'false') {
                        $motionValue = $field['default'];
                    }
                    ?>
                    <div>
                        <label for="<?php echo $e($fieldId) ?>"><?php echo $e($field['label']) ?></label>
                        <select id="<?php echo $e($fieldId) ?>" name="<?php echo $e($fieldId) ?>">
                            <option value="true" <?php echo $motionValue === 'true' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.motion.on')) ?></option>
                            <option value="false" <?php echo $motionValue === 'false' ? 'selected' : '' ?>><?php echo $e($t('admin.theme.motion.off')) ?></option>
                        </select>
                        <p class="muted"><?php echo $e($field['hint']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div
            class="locale-tabs__panel"
            role="tabpanel"
            id="theme-panel-colors"
            data-locale-panel="colors"
            aria-labelledby="theme-tab-colors"
            hidden
        >
            <p class="muted"><?php echo $e($t('admin.theme.colors_hint')) ?></p>
            <p class="muted"><?php echo $e($t('admin.theme.contrast_hint')) ?></p>
            <div class="form-grid">
                <?php
                $colorFields = [
                    'token_color_brand_primary' => [
                        'label' => $t('admin.theme.primary'),
                        'value' => $overrides['color.brand.primary'] ?? $tokens['color.brand.primary'] ?? '',
                    ],
                    'token_color_brand_accent' => [
                        'label' => $t('admin.theme.accent'),
                        'value' => $overrides['color.brand.accent'] ?? $tokens['color.brand.accent'] ?? '',
                    ],
                    'token_color_surface' => [
                        'label' => $t('admin.theme.surface'),
                        'value' => $overrides['color.surface'] ?? $tokens['color.surface'] ?? '',
                    ],
                    'token_color_text' => [
                        'label' => $t('admin.theme.text'),
                        'value' => $overrides['color.text'] ?? $tokens['color.text'] ?? '',
                    ],
                ];
                foreach ($colorFields as $fieldId => $field):
                    $colorValue = (string) $field['value'];
                    $pickerValue = preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($colorValue), $m)
                        ? (strlen($m[1]) === 3
                            ? '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2]
                            : '#' . $m[1])
                        : '#000000';
                    ?>
                <div>
                    <label for="<?php echo $e($fieldId) ?>"><?php echo $e($field['label']) ?></label>
                    <div class="theme-color-field" data-theme-color>
                        <button
                            type="button"
                            class="theme-color-field__swatch<?php echo trim($colorValue) === '' ? ' is-empty' : '' ?>"
                            data-color-swatch
                            style="<?php echo trim($colorValue) !== '' ? 'background:' . $e($colorValue) : '' ?>"
                            aria-label="<?php echo $e($field['label']) ?>"
                            title="<?php echo $e($field['label']) ?>"
                        ></button>
                        <input
                            type="color"
                            class="theme-color-field__picker"
                            data-color-picker
                            value="<?php echo $e(strtolower($pickerValue)) ?>"
                            tabindex="-1"
                            aria-hidden="true"
                        >
                        <input
                            id="<?php echo $e($fieldId) ?>"
                            name="<?php echo $e($fieldId) ?>"
                            data-color-text
                            value="<?php echo $e($colorValue) ?>"
                            autocomplete="off"
                            spellcheck="false"
                            placeholder="#000000"
                        >
                    </div>
                </div>
                <?php endforeach; ?>
                <div class="form-grid__full">
                    <div
                        class="theme-contrast"
                        data-theme-contrast
                        data-pass="<?php echo $e($t('admin.theme.contrast_pass')) ?>"
                        data-fail="<?php echo $e($t('admin.theme.contrast_fail')) ?>"
                        data-na="<?php echo $e($t('admin.theme.contrast_na')) ?>"
                        data-large="<?php echo $e($t('admin.theme.contrast_large')) ?>"
                        aria-live="polite"
                    >
                        <p class="theme-contrast__title"><?php echo $e($t('admin.theme.contrast_title')) ?></p>
                        <p class="form-hint" style="margin:.25rem 0 .65rem"><?php echo $e($t('admin.theme.contrast_intro')) ?></p>
                        <ul class="theme-contrast__list">
                            <li data-contrast-row="text">
                                <span class="theme-contrast__swatch" data-contrast-swatch hidden aria-hidden="true">Aa</span>
                                <span class="theme-contrast__label"><?php echo $e($t('admin.theme.contrast_text_surface')) ?></span>
                                <span class="theme-contrast__value" data-contrast-value><?php echo $e($t('admin.theme.contrast_na')) ?></span>
                            </li>
                            <li data-contrast-row="primary">
                                <span class="theme-contrast__swatch" data-contrast-swatch hidden aria-hidden="true">Aa</span>
                                <span class="theme-contrast__label"><?php echo $e($t('admin.theme.contrast_primary_surface')) ?></span>
                                <span class="theme-contrast__value" data-contrast-value><?php echo $e($t('admin.theme.contrast_na')) ?></span>
                            </li>
                            <li data-contrast-row="accent">
                                <span class="theme-contrast__swatch" data-contrast-swatch hidden aria-hidden="true">Aa</span>
                                <span class="theme-contrast__label"><?php echo $e($t('admin.theme.contrast_accent_surface')) ?></span>
                                <span class="theme-contrast__value" data-contrast-value><?php echo $e($t('admin.theme.contrast_na')) ?></span>
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="form-grid__full">
                    <label for="token_brand_logoUrl"><?php echo $e($t('admin.theme.logo_url')) ?></label>
                    <div class="theme-logo-field" data-logo-picker>
                        <div class="theme-logo-url-row">
                            <input id="token_brand_logoUrl" name="token_brand_logoUrl" value="<?php echo $e($logoUrl) ?>" placeholder="/media/…">
                            <a class="btn btn-small btn-muted" href="<?php echo $e($basePath) ?>/admin/media"><?php echo $e($t('admin.nav.media')) ?></a>
                        </div>
                        <p class="form-hint"><?php echo $e($t('admin.theme.logo_hint')) ?></p>
                        <div class="theme-logo-picker" role="group" aria-label="<?php echo $e($t('admin.theme.logo_pick')) ?>">
                            <button type="button" class="theme-logo-pick<?php echo $logoUrl === '' ? ' is-active' : '' ?>" data-logo-clear>
                                <span class="theme-logo-pick__empty"><?php echo $e($t('admin.theme.logo_none')) ?></span>
                            </button>
                            <?php foreach ($logoMedia as $asset): ?>
                                <?php $isActive = $logoUrl !== '' && $logoUrl === ($asset['url'] ?? ''); ?>
                                <button
                                    type="button"
                                    class="theme-logo-pick<?php echo $isActive ? ' is-active' : '' ?>"
                                    data-logo-url="<?php echo $e($asset['url'] ?? '') ?>"
                                    title="<?php echo $e($asset['name'] ?? '') ?>"
                                >
                                    <img src="<?php echo $e($asset['thumbUrl'] ?? $asset['url'] ?? '') ?>" alt="<?php echo $e($asset['alt'] ?? $asset['name'] ?? '') ?>">
                                    <span><?php echo $e($asset['name'] ?? '') ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($logoMedia === []): ?>
                            <p class="form-hint" style="margin-top:.5rem"><?php echo $e($t('admin.theme.logo_empty')) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-grid__full">
                    <label for="token_font_sans"><?php echo $e($t('admin.theme.font')) ?></label>
                    <input id="token_font_sans" name="token_font_sans" value="<?php echo $e($overrides['font.sans'] ?? $tokens['font.sans'] ?? '') ?>">
                </div>
                <div class="form-grid__full">
                    <label for="custom_css"><?php echo $e($t('admin.theme.custom_css')) ?></label>
                    <textarea id="custom_css" name="custom_css" rows="6"><?php echo $e($customCss) ?></textarea>
                </div>
            </div>
        </div>

        <p class="theme-design-actions"><button type="submit"><?php echo $e($t('admin.theme.save_design')) ?></button></p>
    </form>
</div>

<p class="muted"><?php echo $e($t('admin.theme.footer_hint')) ?> <a href="<?php echo $e($basePath) ?>/admin/menus?handle=footer"><?php echo $e($t('admin.nav.menus')) ?></a></p>

<style>
.theme-color-field {
  position: relative;
  display: flex;
  align-items: stretch;
  gap: .45rem;
  min-width: 0;
}
.theme-color-field__swatch {
  flex: 0 0 2.15rem;
  width: 2.15rem;
  min-height: 2.15rem;
  padding: 0;
  border: 1px solid var(--line, #d6d3d1);
  border-radius: 6px;
  background:
    linear-gradient(45deg, #e7e5e4 25%, transparent 25%) 0 0 / .55rem .55rem,
    linear-gradient(-45deg, #e7e5e4 25%, transparent 25%) .275rem 0 / .55rem .55rem,
    linear-gradient(45deg, transparent 75%, #e7e5e4 75%) .275rem -.275rem / .55rem .55rem,
    linear-gradient(-45deg, transparent 75%, #e7e5e4 75%) 0 .275rem / .55rem .55rem,
    #fff;
  cursor: pointer;
  box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.04);
}
.theme-color-field__swatch:not(.is-empty) {
  background-image: none;
}
.theme-color-field__swatch:focus-visible {
  outline: 2px solid var(--accent, #1b4d3e);
  outline-offset: 2px;
}
.theme-color-field__picker {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}
.theme-color-field input[data-color-text] {
  flex: 1 1 auto;
  min-width: 0;
  margin: 0;
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: .9rem;
}
.theme-logo-url-row { display: flex; gap: .5rem; align-items: center; }
.theme-logo-url-row input { margin: 0; flex: 1; }
.theme-logo-picker {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(5.5rem, 1fr));
  gap: .45rem;
  margin-top: .65rem;
}
.theme-logo-pick {
  display: flex;
  flex-direction: column;
  gap: .25rem;
  align-items: stretch;
  padding: .35rem;
  border: 1px solid var(--line, #d6d3d1);
  border-radius: 6px;
  background: var(--card, #fff);
  color: inherit;
  cursor: pointer;
  font: inherit;
  font-size: .7rem;
  text-align: center;
}
.theme-logo-pick img {
  width: 100%;
  aspect-ratio: 1;
  object-fit: contain;
  border-radius: 4px;
  background: #f5f5f4;
}
.theme-logo-pick span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.theme-logo-pick__empty {
  display: flex;
  align-items: center;
  justify-content: center;
  aspect-ratio: 1;
  border-radius: 4px;
  background: #f5f5f4;
  color: var(--muted, #78716c);
  font-size: .75rem;
  white-space: normal;
  padding: .35rem;
}
.theme-logo-pick.is-active {
  border-color: var(--accent, #1b4d3e);
  box-shadow: 0 0 0 2px rgba(27, 77, 62, 0.18);
}
.theme-contrast {
  margin: 1rem 0 0;
  padding: .6rem .7rem;
  border: 1px solid var(--line, #d6d3d1);
  border-radius: 6px;
  background: var(--card, #fff);
  max-width: 20rem;
  width: fit-content;
  box-sizing: border-box;
}
.theme-contrast__title { margin: 0; font-weight: 600; font-size: .95rem; }
.theme-contrast > .muted { font-size: .8rem; line-height: 1.35; }
.theme-contrast__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: .4rem;
}
.theme-contrast__list li {
  display: grid;
  grid-template-columns: 1.75rem minmax(0, auto);
  column-gap: .45rem;
  row-gap: .1rem;
  align-items: center;
  font-size: .85rem;
}
.theme-contrast__swatch {
  grid-row: 1 / span 2;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 1.75rem;
  height: 1.75rem;
  border-radius: 4px;
  border: 1px solid var(--line, #d6d3d1);
  font-size: .65rem;
  font-weight: 600;
  align-self: start;
}
.theme-contrast__label { font-weight: 500; }
.theme-contrast__value {
  color: var(--muted, #78716c);
  font-size: .78rem;
  line-height: 1.3;
  white-space: normal;
}
</style>
<script src="<?php echo $e($basePath) ?>/assets/admin/theme-logo.js" defer></script>
<script src="<?php echo $e($basePath) ?>/assets/admin/theme-color.js" defer></script>
<script src="<?php echo $e($basePath) ?>/assets/admin/theme-contrast.js" defer></script>
