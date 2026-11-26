<?php
/** @var callable(string, array<string, scalar|null>=, ?string=): string $t */
$t = $t ?? static fn (string $key, array $replace = [], ?string $default = null): string => $default ?? $key;
/** @var string $productName */
/** @var string $productVersion */
/** @var string $tagline */
/** @var string $vendor */
/** @var string $vendorUrl */
/** @var string $copyright */
/** @var string $license */
/** @var string $licenseName */
/** @var string $licenseUri */
/** @var string $phpVersion */
/** @var string $sapi */
/** @var string $appEnv */
/** @var bool $appDebug */
/** @var string $appUrl */
/** @var string $dbDriver */
/** @var string $dbServer */
/** @var int $enabledPlugins */
/** @var string $themeKey */
/** @var string $os */
/** @var string $basePath */
/** @var bool $canManageSettings */
?>
<h1><?php echo $e($t('admin.about.title')) ?></h1>
<p class="muted"><?php echo $e($tagline) ?></p>

<div class="card">
    <div style="margin:0 0 1rem">
        <?php
        $variant = 'logo';
        $href = null;
        $imgClass = 'nexis-brand__img--logo about-logo';
        require dirname(__DIR__, 2) . '/partials/nexis-brand.php';
        ?>
    </div>
    <p class="about-version">
        <?php echo $e($t('admin.about.version')) ?> <strong><?php echo $e($productVersion) ?></strong>
    </p>
    <?php if (!empty($canManageSettings)): ?>
        <p class="muted" style="margin:0 0 1rem">
            <a href="<?php echo $e($basePath) ?>/admin/update"><?php echo $e($t('admin.update.open_from_about')) ?></a>
        </p>
    <?php endif; ?>
    <dl class="about-meta">
        <dt><?php echo $e($t('admin.about.copyright')) ?></dt>
        <dd><?php echo $e($copyright) ?></dd>
        <dt><?php echo $e($t('admin.about.vendor')) ?></dt>
        <dd>
            <?php if ($vendorUrl !== ''): ?>
                <a href="<?php echo $e($vendorUrl) ?>" target="_blank" rel="noopener"><?php echo $e($vendor) ?></a>
            <?php else: ?>
                <?php echo $e($vendor) ?>
            <?php endif; ?>
        </dd>
        <dt><?php echo $e($t('admin.about.license')) ?></dt>
        <dd>
            <a href="<?php echo $e($licenseUri) ?>" target="_blank" rel="noopener"><?php echo $e($licenseName) ?></a>
            (<?php echo $e($license) ?>)
            | <a href="<?php echo $e($basePath) ?>/admin/about/license"><?php echo $e($t('admin.about.license_full')) ?></a>
        </dd>
        <dt><?php echo $e($t('admin.about.website')) ?></dt>
        <dd><?php echo $e($site->name) ?> | <?php echo $e($site->primaryDomain) ?></dd>
        <dt><?php echo $e($t('admin.about.environment')) ?></dt>
        <dd>
            <?php echo $e($appEnv) ?>
            | Debug <?php echo $appDebug ? $e($t('admin.about.debug_on')) : $e($t('admin.about.debug_off')) ?>
            <?php if ($appUrl !== ''): ?>
                | <a href="<?php echo $e($appUrl) ?>" target="_blank" rel="noopener"><?php echo $e($appUrl) ?></a>
            <?php endif; ?>
        </dd>
        <dt><?php echo $e($t('admin.about.theme')) ?></dt>
        <dd><?php echo $themeKey !== '' ? $e($themeKey) : $e($t('admin.common.empty_dash')) ?></dd>
        <dt><?php echo $e($t('admin.about.plugins_active')) ?></dt>
        <dd><?php echo (int) $enabledPlugins ?></dd>
    </dl>
    <p class="muted about-disclaimer">
        <?php echo $e($t('admin.about.disclaimer')) ?>
    </p>
</div>

<div class="card">
    <h2><?php echo $e($t('admin.about.runtime')) ?></h2>
    <dl class="about-meta">
        <dt>PHP</dt>
        <dd><?php echo $e($phpVersion) ?> (<?php echo $e($sapi) ?>)</dd>
        <dt><?php echo $e($t('admin.about.database')) ?></dt>
        <dd><?php echo $e($dbDriver) ?> | <?php echo $e($dbServer) ?></dd>
        <dt><?php echo $e($t('admin.about.system')) ?></dt>
        <dd><?php echo $e($os) ?></dd>
    </dl>
    <p class="muted" style="margin-top:1rem">
        <?php echo $e($t('admin.about.third_party')) ?>
    </p>
</div>
