<?php

declare(strict_types=1);

use Nexis\Auth\PasswordHasher;
use Nexis\Auth\UserId;
use Nexis\Builder\BlockDocument;
use Nexis\Builder\DocumentService;
use Nexis\Builder\PublishService;
use Nexis\Content\PageId;
use Nexis\Content\PageStatus;
use Nexis\Install\DefaultSiteContent;
use Nexis\Kernel\Bootstrap;
use Nexis\Media\MediaLibrary;
use Nexis\Site\SiteId;
use Nexis\Support\Uuid;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = Bootstrap::boot(dirname(__DIR__));
$pdo = $app->container->get(PDO::class);
$hasher = $app->container->get(PasswordHasher::class);
$documents = $app->container->get(DocumentService::class);
$publish = $app->container->get(PublishService::class);
$basePath = $app->container->get(\Nexis\Kernel\Config::class)->publicBasePath();
$now = gmdate('Y-m-d H:i:s.v');

$tenantId = Uuid::v7();
$siteId = Uuid::v7();
$alice = Uuid::v7();
$admin = Uuid::v7();
$groupAbout = Uuid::v7();
$groupHome = Uuid::v7();
$homeId = Uuid::v7();
$homeEn = Uuid::v7();
$aboutDe = Uuid::v7();
$aboutEn = Uuid::v7();

foreach (['plugin_baukasten_forms_submissions', 'plugin_baukasten_redirects'] as $legacy) {
    try {
        $pdo->exec('DROP TABLE IF EXISTS `' . $legacy . '`');
    } catch (Throwable) {
    }
}

$pdo->beginTransaction();

$pdo->exec('UPDATE pages SET published_revision_id = NULL, published_snapshot_id = NULL');
$pdo->exec('DELETE FROM page_snapshots');
$pdo->exec('DELETE FROM page_revisions');
foreach ([
    'DELETE FROM plugin_nexis_forms_submissions',
    'DELETE FROM plugin_nexis_redirects',
    'DELETE FROM plugin_nexis_workshop_order_events',
    'DELETE FROM plugin_nexis_workshop_orders',
    'DELETE FROM plugin_nexis_workshop_customer_profiles',
    'DELETE FROM plugin_nexis_workshop_services',
    'DELETE FROM plugin_installations',
    'DELETE FROM plugins',
] as $sql) {
    try {
        $pdo->exec($sql);
    } catch (Throwable) {
        // Tabellen entstehen erst mit Plugin-Migrationen
    }
}
$pdo->exec('DELETE FROM media_variants');
$pdo->exec('DELETE FROM media_assets');
$pdo->exec('DELETE FROM menu_items');
$pdo->exec('DELETE FROM menus');
$pdo->exec('DELETE FROM site_memberships');
$pdo->exec('DELETE FROM site_settings');
$pdo->exec('DELETE FROM pages');
$pdo->exec('DELETE FROM role_permissions');
$pdo->exec('DELETE FROM permissions');
$pdo->exec('DELETE FROM site_locales');
$pdo->exec('DELETE FROM site_domains');
$pdo->exec('DELETE FROM roles');
$pdo->exec('DELETE FROM users');
$pdo->exec('DELETE FROM sites');
$pdo->exec('DELETE FROM tenants');

insert($pdo, 'tenants', [
    'id' => $tenantId,
    'name' => 'Demo',
    'created_at' => $now,
    'updated_at' => $now,
]);

$siteName = 'Nexis Demo';
$adminEmail = 'admin@nexis.test';

insert($pdo, 'sites', [
    'id' => $siteId,
    'tenant_id' => $tenantId,
    'name' => $siteName,
    'primary_domain' => 'localhost',
    'default_locale' => 'de',
    'locale_url_strategy' => 'prefix',
    'status' => 'active',
    'created_at' => $now,
    'updated_at' => $now,
]);

insert($pdo, 'site_domains', [
    'id' => Uuid::v7(),
    'site_id' => $siteId,
    'host' => 'localhost',
    'is_primary' => 1,
    'created_at' => $now,
]);
insert($pdo, 'site_domains', [
    'id' => Uuid::v7(),
    'site_id' => $siteId,
    'host' => '127.0.0.1',
    'is_primary' => 0,
    'created_at' => $now,
]);

insert($pdo, 'site_locales', [
    'id' => Uuid::v7(),
    'site_id' => $siteId,
    'locale' => 'de',
    'label' => 'Deutsch',
    'url_prefix' => 'de',
    'hreflang' => 'de',
    'is_default' => 1,
    'enabled' => 1,
]);
insert($pdo, 'site_locales', [
    'id' => Uuid::v7(),
    'site_id' => $siteId,
    'locale' => 'en',
    'label' => 'English',
    'url_prefix' => 'en',
    'hreflang' => 'en',
    'is_default' => 0,
    'enabled' => 1,
]);

insert($pdo, 'users', [
    'id' => $alice,
    'email' => 'alice@nexis.test',
    'password_hash' => $hasher->hash('alice-dev'),
    'display_name' => 'Alice',
    'is_platform_admin' => 0,
    'ui_locale' => 'de',
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'users', [
    'id' => $admin,
    'email' => $adminEmail,
    'password_hash' => $hasher->hash('admin-dev'),
    'display_name' => 'Admin',
    'is_platform_admin' => 1,
    'ui_locale' => 'de',
    'created_at' => $now,
    'updated_at' => $now,
]);

$seeder = $app->container->get(Nexis\Auth\SystemRoleSeeder::class);
$seeder->ensureForSite(new SiteId($siteId));
$roleId = $app->container->get(Nexis\Auth\UserRepository::class)->findRoleIdBySlug(new SiteId($siteId), 'editor');
$adminRoleId = $app->container->get(Nexis\Auth\UserRepository::class)->findRoleIdBySlug(new SiteId($siteId), 'admin');
if ($roleId === null || $adminRoleId === null) {
    throw new RuntimeException('System roles missing after seed.');
}

insert($pdo, 'site_memberships', [
    'id' => Uuid::v7(),
    'site_id' => $siteId,
    'user_id' => $alice,
    'role_id' => $roleId,
    'created_at' => $now,
]);
insert($pdo, 'site_memberships', [
    'id' => Uuid::v7(),
    'site_id' => $siteId,
    'user_id' => $admin,
    'role_id' => $adminRoleId,
    'created_at' => $now,
]);

insert($pdo, 'pages', [
    'id' => $homeId,
    'site_id' => $siteId,
    'translation_group_id' => $groupHome,
    'type' => 'page',
    'slug' => 'home',
    'path' => '/',
    'locale' => 'de',
    'title' => 'Startseite',
    'meta_title' => $siteName,
    'meta_description' => 'Platzhalter-Startseite — zeigen, was mit Nexis möglich ist. Bitte Inhalte unter Admin → Seiten anpassen.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'pages', [
    'id' => $homeEn,
    'site_id' => $siteId,
    'translation_group_id' => $groupHome,
    'type' => 'page',
    'slug' => 'home',
    'path' => '/',
    'locale' => 'en',
    'title' => 'Home',
    'meta_title' => $siteName,
    'meta_description' => 'Placeholder homepage — shows what Nexis can do. Edit content under Admin → Pages.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'pages', [
    'id' => $aboutDe,
    'site_id' => $siteId,
    'translation_group_id' => $groupAbout,
    'type' => 'page',
    'slug' => 'kontakt',
    'path' => '/kontakt',
    'locale' => 'de',
    'title' => 'Über uns & Kontakt',
    'meta_title' => 'Über uns & Kontakt',
    'meta_description' => 'Kontakt und Informationen zu ' . $siteName . '.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'pages', [
    'id' => $aboutEn,
    'site_id' => $siteId,
    'translation_group_id' => $groupAbout,
    'type' => 'page',
    'slug' => 'contact',
    'path' => '/contact',
    'locale' => 'en',
    'title' => 'About & contact',
    'meta_title' => 'About & contact',
    'meta_description' => 'Contact and information about ' . $siteName . '.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);

$pdo->commit();

$png = tempnam(sys_get_temp_dir(), 'bkpng');
if ($png === false) {
    throw new RuntimeException('temp file');
}
$image = imagecreatetruecolor(320, 180);
$fill = imagecolorallocate($image, 27, 77, 62);
$accent = imagecolorallocate($image, 244, 241, 234);
if ($fill === false || $accent === false) {
    throw new RuntimeException('png color');
}
imagefilledrectangle($image, 0, 0, 319, 179, $fill);
imagefilledrectangle($image, 24, 24, 295, 155, $accent);
imagestring($image, 5, 90, 80, 'Nexis', $fill);
imagepng($image, $png);
$handle = fopen($png, 'rb');
if ($handle === false) {
    throw new RuntimeException('png read');
}
$bytes = filesize($png);
$upload = new UploadedFile(
    Stream::create($handle),
    is_int($bytes) ? $bytes : 0,
    UPLOAD_ERR_OK,
    'marke.png',
    'image/png',
);
$asset = $app->container->get(MediaLibrary::class)->store(new SiteId($siteId), $upload, 'Nexis Demo-Marke');
unlink($png);

$discovery = $app->container->get(Nexis\Plugin\PluginDiscovery::class);
$catalog = $app->container->get(Nexis\Plugin\PluginCatalog::class);
$catalog->sync($discovery->discover());
$siteIdObj = new SiteId($siteId);
$discoveredKeys = [];
foreach ($discovery->discover() as $manifest) {
    $discoveredKeys[$manifest->id] = true;
}
foreach (['nexis/forms', 'nexis/redirects', 'nexis/consent', 'nexis/blog', 'nexis/catalog'] as $pluginKey) {
    if (!isset($discoveredKeys[$pluginKey])) {
        continue;
    }
    $catalog->ensureInstallation($siteIdObj, $pluginKey, Nexis\Plugin\PluginInstallStatus::Installed);
    $catalog->setStatus($siteIdObj, $pluginKey, Nexis\Plugin\PluginInstallStatus::Enabled);
}
$app->container->get(Nexis\Plugin\PluginRuntime::class)->bootOnce();

$withForms = isset($discoveredKeys['nexis/forms']);
$defaultContent = new DefaultSiteContent($siteName, $adminEmail);

$themeService = $app->container->get(Nexis\Theme\ThemeService::class);
$themeService->sync();
$app->container->get(Nexis\Theme\ThemeCatalog::class)->assignTheme(new SiteId($siteId), 'nexis/nexis');

insert($pdo, 'plugin_nexis_redirects', [
    'id' => Uuid::v7(),
    'site_id' => $siteId,
    'locale' => null,
    'from_path' => '/alt',
    'to_url' => $basePath . '/de',
    'status_code' => 301,
    'created_at' => $now,
]);

$actor = new UserId($admin);
$pages = $app->container->get(Nexis\Content\PageRepository::class);

$postDeId = Uuid::v7();
$postEnId = Uuid::v7();
$groupPost = Uuid::v7();
insert($pdo, 'pages', [
    'id' => $postDeId,
    'site_id' => $siteId,
    'translation_group_id' => $groupPost,
    'type' => 'post',
    'slug' => 'willkommen-im-blog',
    'path' => '/blog/willkommen-im-blog',
    'locale' => 'de',
    'title' => 'Willkommen im Blog',
    'meta_title' => 'Willkommen im Blog',
    'meta_description' => 'Erster Demo-Beitrag im Nexis Blog.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'pages', [
    'id' => $postEnId,
    'site_id' => $siteId,
    'translation_group_id' => $groupPost,
    'type' => 'post',
    'slug' => 'welcome-to-the-blog',
    'path' => '/blog/welcome-to-the-blog',
    'locale' => 'en',
    'title' => 'Welcome to the blog',
    'meta_title' => 'Welcome to the blog',
    'meta_description' => 'First demo post in the Nexis blog.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
$documents->save(new PageId($postDeId), documentWith(
    heading('Willkommen im Blog', 1),
    text('Neue Beiträge legen Sie unter Admin → Blog an. Das Archiv erreichen Sie unter /de/blog.'),
), null, $actor, 'Seed');
$postDe = $pages->findById(new PageId($postDeId));
if ($postDe === null) {
    throw new RuntimeException('blog post de missing');
}
$publish->publish($postDe, null, $actor, $basePath);
$documents->save(new PageId($postEnId), documentWith(
    heading('Welcome to the blog', 1),
    text('Create new posts under Admin → Blog. The archive is available at /en/blog.'),
), null, $actor, 'Seed');
$postEn = $pages->findById(new PageId($postEnId));
if ($postEn === null) {
    throw new RuntimeException('blog post en missing');
}
$publish->publish($postEn, null, $actor, $basePath);

$productDeId = Uuid::v7();
$productEnId = Uuid::v7();
$groupProduct = Uuid::v7();
insert($pdo, 'pages', [
    'id' => $productDeId,
    'site_id' => $siteId,
    'translation_group_id' => $groupProduct,
    'type' => 'product',
    'slug' => 'beispielprodukt',
    'path' => '/catalog/beispielprodukt',
    'locale' => 'de',
    'title' => 'Beispielprodukt',
    'meta_title' => 'Beispielprodukt',
    'meta_description' => 'Demoprodukt im Katalog.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'pages', [
    'id' => $productEnId,
    'site_id' => $siteId,
    'translation_group_id' => $groupProduct,
    'type' => 'product',
    'slug' => 'sample-product',
    'path' => '/catalog/sample-product',
    'locale' => 'en',
    'title' => 'Sample product',
    'meta_title' => 'Sample product',
    'meta_description' => 'Demo product in the catalog.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
$documents->save(new PageId($productDeId), documentWith(
    heading('Beispielprodukt', 1),
    text('Neue Produkte legen Sie unter Admin → Katalog an. Das Archiv erreichen Sie unter /de/catalog.'),
), null, $actor, 'Seed');
$productDe = $pages->findById(new PageId($productDeId));
if ($productDe === null) {
    throw new RuntimeException('catalog product de missing');
}
$publish->publish($productDe, null, $actor, $basePath);
$documents->save(new PageId($productEnId), documentWith(
    heading('Sample product', 1),
    text('Create new products under Admin → Catalog. The archive is available at /en/catalog.'),
), null, $actor, 'Seed');
$productEn = $pages->findById(new PageId($productEnId));
if ($productEn === null) {
    throw new RuntimeException('catalog product en missing');
}
$publish->publish($productEn, null, $actor, $basePath);

$documents->save(
    new PageId($homeId),
    $defaultContent->homeDocument(
        $basePath,
        $withForms,
        $withForms ? '/de/kontakt' : '/de/impressum',
        'de',
    ),
    null,
    $actor,
    'Seed',
);
$home = $pages->findById(new PageId($homeId));
if ($home === null) {
    throw new RuntimeException('home missing');
}
$publish->publish($home, null, $actor, $basePath);

$documents->save(
    new PageId($homeEn),
    $defaultContent->homeDocument(
        $basePath,
        $withForms,
        $withForms ? '/en/contact' : '/en/imprint',
        'en',
    ),
    null,
    $actor,
    'Seed',
);
$homeEnPage = $pages->findById(new PageId($homeEn));
if ($homeEnPage === null) {
    throw new RuntimeException('home en missing');
}
$publish->publish($homeEnPage, null, $actor, $basePath);

$documents->save(
    new PageId($aboutDe),
    $defaultContent->aboutDocument($withForms, 'de'),
    null,
    $actor,
    'Seed',
);
$aboutDePage = $pages->findById(new PageId($aboutDe));
if ($aboutDePage === null) {
    throw new RuntimeException('about de missing');
}
$publish->publish($aboutDePage, null, $actor, $basePath);

$documents->save(
    new PageId($aboutEn),
    $defaultContent->aboutDocument($withForms, 'en'),
    null,
    $actor,
    'Seed',
);
$aboutEnPage = $pages->findById(new PageId($aboutEn));
if ($aboutEnPage === null) {
    throw new RuntimeException('about en missing');
}
$publish->publish($aboutEnPage, null, $actor, $basePath);

$menuDe = Uuid::v7();
$menuEn = Uuid::v7();
insert($pdo, 'menus', [
    'id' => $menuDe,
    'site_id' => $siteId,
    'handle' => 'primary',
    'name' => 'Hauptnavigation',
    'locale' => 'de',
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menus', [
    'id' => $menuEn,
    'site_id' => $siteId,
    'handle' => 'primary',
    'name' => 'Primary navigation',
    'locale' => 'en',
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $menuDe,
    'parent_id' => null,
    'page_id' => $homeId,
    'label' => 'Start',
    'url' => null,
    'sort_order' => 0,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $menuDe,
    'parent_id' => null,
    'page_id' => $aboutDe,
    'label' => 'Kontakt',
    'url' => null,
    'sort_order' => 1,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $menuEn,
    'parent_id' => null,
    'page_id' => $homeEn,
    'label' => 'Home',
    'url' => null,
    'sort_order' => 0,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $menuEn,
    'parent_id' => null,
    'page_id' => $aboutEn,
    'label' => 'Contact',
    'url' => null,
    'sort_order' => 1,
    'created_at' => $now,
    'updated_at' => $now,
]);
$imprintDe = Uuid::v7();
$imprintEn = Uuid::v7();
$groupImprint = Uuid::v7();
insert($pdo, 'pages', [
    'id' => $imprintDe,
    'site_id' => $siteId,
    'translation_group_id' => $groupImprint,
    'type' => 'page',
    'slug' => 'impressum',
    'path' => '/impressum',
    'locale' => 'de',
    'title' => 'Impressum',
    'meta_title' => 'Impressum',
    'meta_description' => 'Rechtliche Angaben.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'pages', [
    'id' => $imprintEn,
    'site_id' => $siteId,
    'translation_group_id' => $groupImprint,
    'type' => 'page',
    'slug' => 'imprint',
    'path' => '/imprint',
    'locale' => 'en',
    'title' => 'Legal notice',
    'meta_title' => 'Legal notice',
    'meta_description' => 'Legal information.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);

$documents->save(new PageId($imprintDe), $defaultContent->imprintDocument('de'), null, $actor, 'Seed');
$imprintDePage = $pages->findById(new PageId($imprintDe));
if ($imprintDePage === null) {
    throw new RuntimeException('imprint de missing');
}
$publish->publish($imprintDePage, null, $actor, $basePath);

$documents->save(new PageId($imprintEn), $defaultContent->imprintDocument('en'), null, $actor, 'Seed');
$imprintEnPage = $pages->findById(new PageId($imprintEn));
if ($imprintEnPage === null) {
    throw new RuntimeException('imprint en missing');
}
$publish->publish($imprintEnPage, null, $actor, $basePath);

$privacyDe = Uuid::v7();
$privacyEn = Uuid::v7();
$groupPrivacy = Uuid::v7();
insert($pdo, 'pages', [
    'id' => $privacyDe,
    'site_id' => $siteId,
    'translation_group_id' => $groupPrivacy,
    'type' => 'page',
    'slug' => 'datenschutz',
    'path' => '/datenschutz',
    'locale' => 'de',
    'title' => 'Datenschutzerklärung',
    'meta_title' => 'Datenschutzerklärung',
    'meta_description' => 'Informationen zur Verarbeitung personenbezogener Daten.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'pages', [
    'id' => $privacyEn,
    'site_id' => $siteId,
    'translation_group_id' => $groupPrivacy,
    'type' => 'page',
    'slug' => 'privacy',
    'path' => '/privacy',
    'locale' => 'en',
    'title' => 'Privacy policy',
    'meta_title' => 'Privacy policy',
    'meta_description' => 'Information on how we process personal data.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);

$documents->save(new PageId($privacyDe), $defaultContent->privacyDocument('de'), null, $actor, 'Seed');
$privacyDePage = $pages->findById(new PageId($privacyDe));
if ($privacyDePage === null) {
    throw new RuntimeException('privacy de missing');
}
$publish->publish($privacyDePage, null, $actor, $basePath);

$documents->save(new PageId($privacyEn), $defaultContent->privacyDocument('en'), null, $actor, 'Seed');
$privacyEnPage = $pages->findById(new PageId($privacyEn));
if ($privacyEnPage === null) {
    throw new RuntimeException('privacy en missing');
}
$publish->publish($privacyEnPage, null, $actor, $basePath);

$termsDe = Uuid::v7();
$termsEn = Uuid::v7();
$groupTerms = Uuid::v7();
insert($pdo, 'pages', [
    'id' => $termsDe,
    'site_id' => $siteId,
    'translation_group_id' => $groupTerms,
    'type' => 'page',
    'slug' => 'agb',
    'path' => '/agb',
    'locale' => 'de',
    'title' => 'AGB',
    'meta_title' => 'Allgemeine Geschäftsbedingungen',
    'meta_description' => 'Nutzungsbedingungen dieser Website.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'pages', [
    'id' => $termsEn,
    'site_id' => $siteId,
    'translation_group_id' => $groupTerms,
    'type' => 'page',
    'slug' => 'terms',
    'path' => '/terms',
    'locale' => 'en',
    'title' => 'Terms of service',
    'meta_title' => 'Terms of service',
    'meta_description' => 'Terms of use for this website.',
    'body_text' => null,
    'status' => PageStatus::Draft->value,
    'created_at' => $now,
    'updated_at' => $now,
]);
$documents->save(new PageId($termsDe), $defaultContent->termsDocument('de'), null, $actor, 'Seed');
$termsDePage = $pages->findById(new PageId($termsDe));
if ($termsDePage === null) {
    throw new RuntimeException('terms de missing');
}
$publish->publish($termsDePage, null, $actor, $basePath);
$documents->save(new PageId($termsEn), $defaultContent->termsDocument('en'), null, $actor, 'Seed');
$termsEnPage = $pages->findById(new PageId($termsEn));
if ($termsEnPage === null) {
    throw new RuntimeException('terms en missing');
}
$publish->publish($termsEnPage, null, $actor, $basePath);

$footerDe = Uuid::v7();
$footerEn = Uuid::v7();
insert($pdo, 'menus', [
    'id' => $footerDe,
    'site_id' => $siteId,
    'handle' => 'footer',
    'name' => 'Footer',
    'locale' => 'de',
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menus', [
    'id' => $footerEn,
    'site_id' => $siteId,
    'handle' => 'footer',
    'name' => 'Footer',
    'locale' => 'en',
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $footerDe,
    'parent_id' => null,
    'page_id' => $imprintDe,
    'label' => 'Impressum',
    'url' => null,
    'sort_order' => 0,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $footerDe,
    'parent_id' => null,
    'page_id' => $privacyDe,
    'label' => 'Datenschutz',
    'url' => null,
    'sort_order' => 1,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $footerDe,
    'parent_id' => null,
    'page_id' => $termsDe,
    'label' => 'AGB',
    'url' => null,
    'sort_order' => 2,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $footerEn,
    'parent_id' => null,
    'page_id' => $imprintEn,
    'label' => 'Legal notice',
    'url' => null,
    'sort_order' => 0,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $footerEn,
    'parent_id' => null,
    'page_id' => $privacyEn,
    'label' => 'Privacy',
    'url' => null,
    'sort_order' => 1,
    'created_at' => $now,
    'updated_at' => $now,
]);
insert($pdo, 'menu_items', [
    'id' => Uuid::v7(),
    'menu_id' => $footerEn,
    'parent_id' => null,
    'page_id' => $termsEn,
    'label' => 'Terms',
    'url' => null,
    'sort_order' => 2,
    'created_at' => $now,
    'updated_at' => $now,
]);

$settings = $app->container->get(Nexis\Site\PdoSiteSettingsRepository::class);
$settings->set(new SiteId($siteId), 'plugin:nexis/forms.notify_email', $adminEmail);
$settings->set(new SiteId($siteId), 'plugin:nexis/consent.enabled', true);
$settings->set(new SiteId($siteId), 'plugin:nexis/consent.privacy_url', rtrim($basePath, '/') . '/de/datenschutz');
$settings->set(new SiteId($siteId), 'plugin:nexis/consent.text.de', 'Wir verwenden Cookies und ähnliche Technologien für den Betrieb dieser Webseite.');
$settings->set(new SiteId($siteId), 'plugin:nexis/consent.text.en', 'We use cookies and similar technologies to operate this website.');
$settings->set(new SiteId($siteId), 'auth.registration_enabled', true);
$settings->set(new SiteId($siteId), 'auth.password_reset_enabled', true);

$app->container->get(Nexis\Plugin\BlogMenuSync::class)->ensure(new SiteId($siteId));
$app->container->get(Nexis\Plugin\CatalogMenuSync::class)->ensure(new SiteId($siteId));

fwrite(STDOUT, "seed ok\n");
fwrite(STDOUT, "alice@nexis.test / alice-dev  (Redaktion — ohne plugin/users/settings)\n");
fwrite(STDOUT, "{$adminEmail} / admin-dev  (Plattform-Admin + Website-Admin)\n");
fwrite(STDOUT, "forms notify: {$adminEmail} (MAIL_TRANSPORT=log → storage/logs/mail.log)\n");
fwrite(STDOUT, "plugins: forms + redirects + consent + blog + catalog enabled\n");
fwrite(STDOUT, "content: same DefaultSiteContent as web install (home/contact/legal)\n");
fwrite(STDOUT, "blog: {$basePath}/de/blog | Admin /admin/blog\n");
fwrite(STDOUT, "catalog: {$basePath}/de/catalog | Admin /admin/catalog\n");
fwrite(STDOUT, "theme: nexis/nexis\n");
fwrite(STDOUT, 'demo png: /media/' . $asset->id->value . PHP_EOL);

/**
 * @param array<string, mixed> $data
 */
function insert(PDO $pdo, string $table, array $data): void
{
    $cols = array_keys($data);
    $placeholders = [];
    foreach ($cols as $col) {
        $placeholders[] = ':' . $col;
    }
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $cols) . '`) VALUES (' . implode(', ', $placeholders) . ')';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($data);
}

/**
 * @param array<string, mixed> ...$children
 * @return array<string, mixed>
 */
function documentWith(array ...$children): array
{
    return [
        'schemaVersion' => BlockDocument::SCHEMA_VERSION,
        'root' => [
            'id' => Uuid::v7(),
            'type' => 'core/section',
            'props' => ['width' => 'wide', 'padding' => 'lg'],
            'children' => $children,
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function heading(string $text, int $level): array
{
    return [
        'id' => Uuid::v7(),
        'type' => 'core/heading',
        'props' => ['text' => $text, 'level' => $level],
    ];
}

/**
 * @return array<string, mixed>
 */
function text(string $text): array
{
    return [
        'id' => Uuid::v7(),
        'type' => 'core/text',
        'props' => ['text' => $text],
    ];
}

