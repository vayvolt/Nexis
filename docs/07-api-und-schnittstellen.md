# 07 API und Schnittstellen

> **Status:** REST-API und API-Tokens sind vollständig: Lesen (Public + Admin), Token-Verwaltung unter `/admin/api-tokens` und **Schreiben** (Website, Seiten, Übersetzungen, Builder-Dokument mit `If-Match`, Publish/Unpublish/Revert, Medien-Upload, Plugin-Status, Theme-Tokens, Block-Registry). CORS für Browser-Clients ist über `API_CORS_ORIGINS` konfigurierbar (leer = aus).
>
> **API-Freeze (0.9):** Pfade, Envelope (`data` / `error` / `requestId`), Fehler-`code`-Strings und Auth (Session + Bearer `nx_…`) unter `/api/v1` gelten als **stabil bis 1.0**. Breaking Changes nur mit neuem Pfad-Prefix (`/api/v2`) oder SemVer-Major. Additive Felder in `data`/`meta` und neue Endpunkte sind erlaubt; Umbenennungen und Pflichtfeld-Änderungen nicht.

### Im MVP enthalten

| Bereich | Stand |
|---|---|
| Fehler-Envelope inkl. `requestId` | implementiert |
| Erfolgs-Envelope `{ data, meta?, requestId }` | implementiert |
| `GET /api/v1/public/sites/current` | implementiert |
| `GET /api/v1/public/pages?locale=&type=` | implementiert |
| `GET /api/v1/public/pages/by-path?path=&locale=` | implementiert |
| `GET /api/v1/public/pages/{id}` | implementiert |
| `GET /api/v1/public/menus?handle=&locale=` | implementiert |
| `GET /api/v1/admin/site` | implementiert |
| `GET /api/v1/admin/search?q=&limit=` | implementiert |
| `GET /api/v1/admin/pages?locale=&type=` | implementiert |
| `GET /api/v1/admin/pages/{id}` | implementiert |
| `GET /api/v1/admin/pages/{id}/document` | implementiert |
| `GET /api/v1/admin/media` | implementiert |
| `GET /api/v1/admin/tokens`, `DELETE /api/v1/admin/tokens/{id}` | implementiert |
| Bearer-Tokens (`nx_…`), Scopes, Widerruf, `last_used_at` | implementiert |
| `PATCH /api/v1/admin/site` | implementiert |
| `POST /api/v1/admin/pages`, `PATCH /api/v1/admin/pages/{id}` | implementiert |
| `PUT /api/v1/admin/pages/{id}/document` inkl. Optimistic Concurrency (`If-Match`) | implementiert |
| `POST /api/v1/admin/pages/{id}/publish`, `.../unpublish` | implementiert |
| `POST /api/v1/admin/media` (multipart Upload) | implementiert |
| `POST /api/v1/admin/pages/{id}/translations` (idempotent), `GET .../alternates` | implementiert |
| `POST /api/v1/admin/pages/{id}/revert` | implementiert |
| `GET /api/v1/admin/pages/{id}/revisions` | implementiert |
| `parentId` in Page-PATCH / Serializer | implementiert |
| `POST /api/v1/admin/pages/{id}/submit-review`, `.../reject-review`, `.../schedule`, `.../schedule-unpublish` | implementiert |
| `DELETE /api/v1/admin/pages/{id}`, Papierkorb: `GET /pages/trash`, `POST /pages/{id}/restore`, `.../purge`, `POST /pages/trash/empty` | implementiert |
| `GET`/`PATCH`/`DELETE /api/v1/admin/media/{id}`, Ordner: `GET`/`POST /media/folders`, `DELETE /media/folders/{id}` | implementiert |
| `GET`/`PUT /api/v1/admin/menus` | implementiert |
| `GET /api/v1/admin/plugins`, `POST /api/v1/admin/plugins/{vendor}/{name}/enable` bzw. `/disable` | implementiert |
| `GET` + `PATCH /api/v1/admin/theme/tokens` | implementiert |
| `GET /api/v1/admin/blocks` | implementiert |
| CORS für Browser-Clients | implementiert (`API_CORS_ORIGINS`) |

## 7.1 Prinzipien

- JSON über HTTPS, Version im Pfad: `/api/v1`
- Admin-API ist session- oder token-authentifiziert.
- Public-API ist bewusst klein (Lesen veröffentlichter Inhalte, Form-Submit über Plugin-Routen).
- Fehlerformat einheitlich. Keine HTML-Fehler im API-Modus.
- IDs sind UUID v7. Keine internen Auto-Increments nach außen.
- Erfolgsantworten liefern `{ "data": …, "meta"?: …, "requestId": "…" }`; jede Antwort trägt zusätzlich den Header `X-Request-Id`.

## 7.2 Fehlerformat

```json
{
  "error": {
    "code": "page.not_found",
    "message": "Seite nicht gefunden.",
    "details": {}
  },
  "requestId": "0193f0a0-7c2a-7e11-9c00-5f3c1a9b0abc"
}
```

HTTP-Status bleibt semantisch (`400`, `401`, `403`, `404`, `409`, `422`, `428`, `429`, `500`). `code` ist stabil für Clients, `message` darf übersetzt werden. Bekannte Codes: `auth.unauthorized`, `auth.forbidden` (mit `details.requiredPermissions`), `page.not_found`, `revision.not_found`, `token.not_found`, `plugin.not_found`, `media.not_found`, `media.folder_not_found`, `user.not_found`, `invite.not_found`, `user.email_taken`, `request.invalid`, `site.unavailable`, `http.invalid_json`, `page.path_taken`, `page.if_match_required`, `page.conflict`.

## 7.3 Admin-API (Kern)

Basis: `/api/v1/admin`

| Methode | Pfad | Zweck | Recht | Stand |
|---|---|---|---|---|
| GET | `/site` | Website lesen | CMS-Zugang | implementiert |
| PATCH | `/site` | Website ändern (`name`, `primaryDomain`, `defaultLocale`, `localeUrlStrategy`) | `settings.manage` | implementiert |
| GET | `/search?q=&limit=` | Admin-Globalsuche (Seiten/Medien/Benutzer) | CMS-Zugang; Medien/`users.manage` je Gruppe | implementiert |
| GET | `/pages` | Seitenliste (`?locale=de&type=page`) | `content.page.edit` oder `content.page.seo` | implementiert |
| POST | `/pages` | Seite anlegen (`locale`, `title`, `path`/`slug`, `type`) | `content.page.edit` | implementiert |
| POST | `/pages/{id}/translations` | Fassung in Ziel-Locale anlegen (`locale`, optional `copyBlocks`) | `content.page.edit` | implementiert |
| GET | `/pages/{id}` | Metadaten + `alternates` | `content.page.edit` oder `content.page.seo` | implementiert |
| GET | `/pages/{id}/alternates` | Locales der Übersetzungsgruppe | `content.page.edit` oder `content.page.seo` | implementiert |
| PATCH | `/pages/{id}` | Metadaten ändern (`title`, `slug`, `parentId`, SEO-Felder) | `content.page.edit`; nur SEO-Felder auch `content.page.seo` | implementiert |
| GET | `/pages/{id}/document` | Editor-Dokument der letzten Revision | `content.page.edit` | implementiert |
| PUT | `/pages/{id}/document` | Builder speichern (neue Revision) | `content.page.edit` | implementiert |
| GET | `/pages/{id}/revisions?limit=` | Revisionen-Liste (ohne `document`, neueste zuerst; `limit` 1–100, Standard 50) | `content.page.edit` oder `content.page.publish` | implementiert |
| POST | `/pages/{id}/publish` | Snapshot erzeugen | `content.page.publish` | implementiert |
| POST | `/pages/{id}/unpublish` | Snapshot zurücknehmen | `content.page.publish` | implementiert |
| POST | `/pages/{id}/revert` | Revision reaktivieren (`revisionId`) | `content.page.publish` | implementiert |
| POST | `/pages/{id}/submit-review` | Zur Freigabe einreichen (idempotent) | `content.page.submit_review` oder `content.page.publish` | implementiert |
| POST | `/pages/{id}/reject-review` | Freigabe ablehnen (idempotent) | `content.page.publish` | implementiert |
| POST | `/pages/{id}/schedule` | Veröffentlichung planen (`scheduledAt`) | `content.page.publish` | implementiert |
| POST | `/pages/{id}/schedule-unpublish` | Rücknahme planen (`unpublishAt`) oder Plan entfernen (`clear: true`); nur für live Seiten, sonst `422` | `content.page.publish` | implementiert |
| DELETE | `/pages/{id}` | Übersetzungsgruppe in den Papierkorb (Antwort `{ deleted }`, löst `page.deleted` aus) | `content.page.edit` | implementiert |
| GET | `/pages/trash` | Papierkorb, eine Zeile je Übersetzungsgruppe (`?locale=`) | `content.page.edit` | implementiert |
| POST | `/pages/{id}/restore` | Gruppe aus dem Papierkorb wiederherstellen (`{id}` = Papierkorb-Eintrag) | `content.page.edit` | implementiert |
| POST | `/pages/{id}/purge` | Gruppe endgültig löschen (`{id}` = Papierkorb-Eintrag) | `content.page.edit` | implementiert |
| POST | `/pages/trash/empty` | Papierkorb leeren (Antwort `{ emptied }`) | `content.page.edit` | implementiert |
| GET | `/media` | Medienliste | `content.media.manage` | implementiert |
| POST | `/media` | Upload (`multipart/form-data`: `file`, optional `alt_text`, optional `folder_id`) | `content.media.manage` | implementiert |
| GET | `/media/{id}` | Medium lesen | `content.media.manage` | implementiert |
| PATCH | `/media/{id}` | Medium ändern (`altText`, `focusX`, `focusY`, `folderId`; `null` = ohne Ordner) | `content.media.manage` | implementiert |
| DELETE | `/media/{id}` | Medium löschen | `content.media.manage` | implementiert |
| GET | `/media/folders` | Medienordner | `content.media.manage` | implementiert |
| POST | `/media/folders` | Ordner anlegen (`name`) | `content.media.manage` | implementiert |
| DELETE | `/media/folders/{id}` | Ordner löschen | `content.media.manage` | implementiert |
| GET | `/menus?handle=primary&locale=de` | Menü lesen (`handle` `primary` oder `footer`; wird bei Bedarf angelegt) | `content.menu.manage` | implementiert |
| PUT | `/menus` | Menüeinträge ersetzen (`handle`, `locale`, `items`) | `content.menu.manage` | implementiert |
| GET | `/users` | Websitemitglieder (`id`, `name`, `email`, `isPlatformAdmin`, `roles`) | `users.manage` | implementiert |
| GET | `/users/{id}` | Ein Mitglied oder `404` `user.not_found` | `users.manage` | implementiert |
| GET | `/invites` | Offene Einladungen (ohne Token/Link) | `users.manage` | implementiert |
| POST | `/invites` | Einladung anlegen und Mail senden (`email`, optional `role` als Slug oder ID, Standard `member`; optional `name`). Antwort `201` inkl. einmaligem `acceptUrl`; `409` `user.email_taken` | `users.manage` | implementiert |
| DELETE | `/invites/{id}` | Offene Einladung widerrufen (`404` `invite.not_found`) | `users.manage` | implementiert |
| GET | `/tokens` | API-Tokens der Website | `settings.manage` | implementiert |
| DELETE | `/tokens/{id}` | Token widerrufen | `settings.manage` | implementiert |
| GET | `/plugins` | Plugin-Katalog inkl. Status | `plugin.manage` | implementiert |
| POST | `/plugins/{vendor}/{name}/enable` | Plugin aktivieren | `plugin.manage` | implementiert |
| POST | `/plugins/{vendor}/{name}/disable` | Plugin deaktivieren | `plugin.manage` | implementiert |
| GET | `/theme/tokens` | Token-Overrides + Custom-CSS lesen | `theme.manage` | implementiert |
| PATCH | `/theme/tokens` | Token-Overrides ändern | `theme.manage`; `customCss` zusätzlich `theme.custom_css` | implementiert |
| GET | `/blocks` | Block-Registry | CMS-Zugang | implementiert |

Tokens werden **nur in der Admin-UI** (`/admin/api-tokens`) angelegt, damit ein Token keine weiteren Tokens ausstellen kann.

### Schreibende Requests

- Body ist JSON (`{"title": "…"}`). Ungültiges JSON → `400` `http.invalid_json`.
- Es werden **nur die dokumentierten Felder** akzeptiert: unbekannte Schlüssel ergeben `422` (`details.unknownFields`), falsche Werttypen ebenfalls `422` (`details.invalidFields`). Ein Tippfehler wird damit nie stillschweigend ignoriert.
- `PATCH` ist partiell: nicht gesendete Felder bleiben unverändert. Bei `metaTitle`, `metaDescription`, `focusKeyword` und `parentId` leert `null` (oder `""`) den Wert.
- `parentId` setzt die Seitenhierarchie (gleiche Locale, keine Zyklen); der `path` wird wie im Builder aus Elternpfad + `slug`/`title` neu berechnet. Seitenantworten enthalten `parentId`.
- Workflow (`status`, Zeitplanung) läuft nicht über `PATCH /pages/{id}`, sondern über die Publish-Endpunkte.
- `POST /pages` antwortet `201` mit `Location` auf die neue Seite; Pfadkollisionen ergeben `409` `page.path_taken`.
- `POST /media` nutzt **kein JSON**, sondern `multipart/form-data` wie die Medienverwaltung im Admin (`file` Pflicht, `alt_text` für Bilder Pflicht, optional `folder_id`). Antwort `201` mit `Location` auf `/api/v1/admin/media/{id}` und dem gleichen Medien-Objekt wie `GET /media`.
- `robots` akzeptiert nur `index,follow`, `noindex,follow`, `index,nofollow`, `noindex,nofollow` (sonst `422`).

Optimistic Concurrency: `PUT /pages/{id}/document` erwartet `If-Match` mit dem `documentHash` aus `GET /pages/{id}/document` (ETag-Quoting optional). Fehlt der Header → `428` `page.if_match_required`; ein veralteter Hash ergibt `409` `page.conflict` mit dem aktuellen Hash in `details.documentHash`. `If-Match: *` schreibt die erste Revision einer Seite, die noch keine hat. Die Antwort enthält die neue Revision ohne `document`.

```bash
curl -X PUT https://example.com/api/v1/admin/pages/$ID/document \
  -H "Authorization: Bearer nx_…" \
  -H "If-Match: $HASH" \
  -H "Content-Type: application/json" \
  -d '{"document": {…}, "message": "Per API gespeichert"}'
```

### Übersetzungen und Revert

- `POST /pages/{id}/translations` legt die Fassung der Ziel-Locale in derselben Übersetzungsgruppe an (`{"locale": "en", "copyBlocks": true}`; `copyBlocks` ist optional und standardmäßig `true`). Der Aufruf ist **idempotent**: existiert die Locale schon, antwortet er `200` mit dieser Seite, sonst `201` mit `Location`. Die neue Seite ist ein Entwurf und landet wie im Admin im Primärmenü.
- `GET /pages/{id}/alternates` liefert alle Locales der Gruppe (inklusive der angefragten Seite) als `{locale, path, id}`.
- `GET /pages/{id}/revisions` listet Revisionen ohne `document` (`revisionId`, `documentHash`, `message`, `createdAt`, …). Für den Inhalt: `GET …/document` (aktuell) oder `POST …/revert`.
- `POST /pages/{id}/revert` schreibt das Dokument der Revision aus `revisionId` als **neue** Revision; der veröffentlichte Snapshot bleibt bis zum nächsten Publish unverändert. Fehlendes `revisionId` → `422`, unbekannte oder fremde Revision → `404` `revision.not_found`, paralleler Schreibzugriff → `409` `page.conflict`. Antwort ist die neue Revision inklusive `document`.

### Workflow, Papierkorb, Medien und Menüs

- `POST /pages/{id}/schedule` erwartet `{"scheduledAt": "2026-12-01T09:00"}` (`Y-m-d\TH:i`, `Y-m-d H:i[:s]` oder ISO 8601); ungültige Werte ergeben `422`. Bereits live Seiten bleiben `published`, nur das geplante Update wird gesetzt. `POST /pages/{id}/schedule-unpublish` nimmt `{"unpublishAt": "…"}` oder `{"clear": true}`.
- `DELETE /pages/{id}` verschiebt **alle Locales** der Übersetzungsgruppe in den Papierkorb. `restore` und `purge` nehmen die ID eines Papierkorb-Eintrags (`GET /pages/trash` liefert je Gruppe `id`, `groupId`, `deletedAt` und `locales`); unbekannte oder fremde IDs ergeben `404` `page.not_found`.
- `PATCH /media/{id}` ist partiell. `focusX` / `focusY` (0 bis 100) gelten nur für Bilder, ein Bild braucht weiter einen Alt-Text, `folderId: null` legt das Medium ohne Ordner ab, ein unbekannter Ordner ergibt `422`. Unbekannte Medien- oder Ordner-IDs ergeben `404` `media.not_found` bzw. `media.folder_not_found`.
- `PUT /menus` ersetzt alle Einträge einer Menü-Locale: `{"handle": "primary", "locale": "de", "items": [{"label": "Start", "pageId": "…"}, {"label": "Mehr", "url": "https://example.com", "parent": 0}]}`. `handle` (Standard `primary`) und `locale` (Standard Website-Locale) sind optional. `parent` ist der **Index** einer Wurzelzeile in `items` (eine Ebene tief); `pageId` hat Vorrang vor `url`. `GET /menus` liefert dieselbe flache Liste (`items[].parent` = Index oder `null`), sodass sich eine Antwort direkt zurückschreiben lässt. Ungültige Einträge ergeben `422` `request.invalid` mit `details.index`.

### Plugins, Theme-Tokens und Blöcke

- `GET /plugins` synchronisiert den Katalog wie `/admin/plugins` und liefert je Paket `id`/`key` (`vendor/name`), `name`, `version`, `author`, `status` (`discovered`, `installed`, `enabled`, `disabled`), `license`, `compatibleCore`, `php` sowie `available.blocks` / `available.permissions` / `available.slots`.
- `POST /plugins/{vendor}/{name}/enable` bzw. `/disable` schaltet den Status um, schreibt einen Audit-Eintrag und löst `plugin.enabled` / `plugin.disabled` (Webhooks) aus. Unbekannte Pakete ergeben `404` `plugin.not_found`; fehlen benötigte Plugins, antwortet `enable` mit `422` und `details.requires`.
- `PATCH /theme/tokens` ist partiell (`{"tokens": {"color.brand.primary": "#0f172a"}, "customCss": "…"}`): nur gesendete Tokens ändern sich, `null` oder `""` entfernt den Override, ein Wert gleich dem Theme-Default wird nicht gespeichert. Erlaubt sind genau die Tokens des Branding-Formulars; `GET /theme/tokens` liefert sie in `meta.editableTokens` (Token → erlaubte Werte, `null` = Freitext). Unbekannte Keys ergeben `422` mit `details.unknownTokens`, ungültige Werte der Auswahl-Tokens `422` mit `details.token`. `customCss` verlangt zusätzlich `theme.custom_css` und wird wie im Admin sanitisiert.
- `GET /blocks` liefert die Block-Registry inklusive Plugin-Blöcken (`type`, `label`, `allowsChildren`, `propsSchema`, `defaultProps`) — die Vorlage für Dokumente in `PUT /pages/{id}/document`.

### Authentifizierung

- Session-Cookie (Admin angemeldet) **oder** `Authorization: Bearer nx_<secret>`.
- Token-Requests sind CSRF-frei (kein Cookie, keine Session); session-basierte Schreibzugriffe brauchen weiter `_csrf` bzw. den Header `X-CSRF-Token` (bei JSON-Bodys nur der Header).
- Ohne gültige Authentifizierung antwortet die Admin-API mit JSON `401` (`WWW-Authenticate: Bearer`) statt mit einem HTML-Redirect; fehlender CMS-Zugang ergibt `403`.
- Scopes: Ein Token mit leerer Scope-Liste darf alles, was der Benutzer **zum Zeitpunkt der Nutzung** darf. Mit Scopes muss das Recht zusätzlich in der Liste stehen (`SitePolicy` bleibt immer die Obergrenze).
- Gespeichert wird nur `sha256(secret)` in `api_tokens` (plus Anzeige-Präfix, `last_used_at`, `expires_at`, `revoked_at`).

```bash
curl -H "Authorization: Bearer nx_…" https://example.com/api/v1/admin/pages?locale=de
```

### CORS

Browser-Clients setzen in `.env` eine kommaseparierte Allowlist:

```env
API_CORS_ORIGINS=https://app.example.com,https://admin.example.com
```

- Leer (Default): keine CORS-Header — nur same-origin / nicht-Browser-Clients.
- Treffer auf `Origin`: Antwort trägt `Access-Control-Allow-Origin` (Echo des Origins), Methoden `GET, POST, PUT, PATCH, DELETE, OPTIONS`, Header inkl. `Authorization`, `Content-Type`, `If-Match`, `X-CSRF-Token`, `Idempotency-Key`, `X-Request-Id`.
- `OPTIONS` auf `/api/v1/*` antwortet mit `204` vor der Auth (Preflight).
- `*` erlaubt jedes Origin ohne Credentials (nur Demo/Public-Szenarien).

Bearer-Tokens brauchen keine Cookies; `Access-Control-Allow-Credentials` wird bewusst nicht gesetzt.

## 7.4 Public-API

Basis: `/api/v1/public` (ohne Authentifizierung)

| Methode | Pfad | Zweck | Stand |
|---|---|---|---|
| GET | `/sites/current` | Site zur Host-Header-Domain inkl. Locales | implementiert |
| GET | `/pages?locale=&type=` | Veröffentlichte Seiten der Locale | implementiert |
| GET | `/pages/by-path?path=&locale=` | Snapshot-Dokument, Metadaten, `alternates` | implementiert |
| GET | `/pages/{id}` | wie oben, per UUID | implementiert |
| GET | `/menus?handle=primary&locale=de` | Headless-Nav (flache `items` wie Admin; Seiten ohne Publish-Snapshot entfallen; fehlendes Menü → leere Liste) | implementiert |
| GET | `/sitemap.xml` | Sitemap-Index; Locale-Sitemaps unter `/sitemap-{locale}.xml` inkl. hreflang | implementiert |

Mehrsegmentige Seitenpfade laufen über `by-path` (Query-Parameter), damit das Routing stabil bleibt.

Kein Zugriff auf Drafts: Nur Seiten mit Status `published` **und** vorhandenem Snapshot werden ausgeliefert, sonst `404`. Preview läuft über signierte Admin-Preview-URLs mit kurzer TTL, nicht über die Public-API.

## 7.5 Plugin-Routen

Plugins hängen eigene Pfade unter:

- `/api/v1/admin/ext/{vendor}/{name}/...`
- `/api/v1/public/ext/{vendor}/{name}/...`
- HTML-Actions: `/ext/{vendor}/{name}/...` (z. B. Form-POST)

Damit bleiben Kern-Routen stabil und Plugin-Namensräume kollisionsarm.

Pfade unter `/api/v1/admin/` laufen durch dieselbe Auth wie die Kern-API (Session oder Bearer-Token). Plugin-Controller nutzen `Nexis\Api\ApiGuard` für Envelope, Fehlercodes und die Rechteprüfung inklusive Token-Scopes. Die statische Route (`…/export`) muss vor `…/{id}` registriert werden.

**`nexis/forms`** (Recht `forms.manage`), Basis `/api/v1/admin/ext/nexis/forms`:

| Methode | Pfad | Zweck |
| --- | --- | --- |
| GET | `/submissions?locale=&status=all\|unread\|read&q=&limit=` | Liste (neueste zuerst, `limit` 1 bis 200, Standard 200; ungültiger `status` ergibt `422`); `meta`: `count`, `limit` |
| GET | `/submissions/export` | CSV-Download, gleiche Spalten wie der Admin-Export (`id, form_id, locale, name, email, message, payload_json, created_at, read_at`) |
| GET | `/submissions/{id}` | Einsendung oder `404` |
| PATCH | `/submissions/{id}` | `{"read": true\|false}` (Pflicht, boolesch) markiert gelesen/ungelesen |
| DELETE | `/submissions/{id}` | löscht; Antwort `{"id", "deleted": true}`, sonst `404` |

Einsendung: `id`, `formId`, `locale`, `name`, `email`, `message`, `payload` (Objekt, wenn `payload_json` gültiges JSON ist, sonst der Rohstring oder `null`), `createdAt`, `readAt`.

**`nexis/redirects`** (Recht `redirects.manage`), Basis `/api/v1/admin/ext/nexis/redirects`:

| Methode | Pfad | Zweck |
| --- | --- | --- |
| GET | `/` | alle Redirects der Site (nach `fromPath`) |
| POST | `/` | anlegen: `fromPath` und `toUrl` Pflicht, optional `locale` (`null` = alle) und `statusCode` (301, 302, 307, 308; Standard 301). `fromPath` wird normalisiert (führender `/`); `toUrl` muss mit `/` oder `http(s)://` beginnen. Gleicher Schlüssel (Site, Locale, `fromPath`) aktualisiert das Ziel wie der Admin. `201` mit `Location` |
| GET | `/export` | CSV (`from_path,to_url,locale,status_code`) |
| PATCH | `/{id}` | partiell: dieselben Felder; Kollision mit einem anderen Redirect ergibt `422` |
| DELETE | `/{id}` | löscht; Antwort `{"id", "deleted": true}`, sonst `404` |

Redirect: `id`, `fromPath`, `toUrl`, `locale`, `statusCode`, `createdAt`. Unbekannte Felder oder ungültige Werte ergeben `422` mit `details.unknownFields` bzw. `details.invalidFields`. Nicht-Ziele: Formular-Builder, Plugin-Einstellungen, 404-Treffer und CSV-Import per API.

## 7.6 Interne Ports (PHP)

Plugins und Kern reden nicht über HTTP intern, sondern über Ports:

```php
interface PagePublisher
{
    public function publish(PageId $id, UserId $actor): Snapshot;
}

interface MediaLibrary
{
    public function store(SiteId $site, UploadedFile $file, UserId $actor): MediaAsset;
}

interface SettingsBag
{
    public function get(string $namespacedKey, mixed $default = null): mixed;
}
```

Neue fachliche Fähigkeiten bekommen zuerst ein Interface im Kern oder im Plugin, dann eine Implementierung. Keine direkten SQL-Zugriffe aus Twig oder Controllern.

## 7.7 Webhooks (Phase 2)

`PagePublished`, `PageUnpublished`, `PageUpdated`, `PageDeleted`, `PageSubmittedForReview`/`PageReviewRejected`, `MediaUploaded`/`MediaDeleted`, `UserInvited`, `UserRegistered` und `PluginEnabled`/`PluginDisabled` können ausgehende Webhooks auslösen:

| Event | Auslöser | Payload (zusätzlich zu `event`, `site_id`) |
|---|---|---|
| `page.published` | Seite veröffentlicht | `page_id`, `snapshot_id`, `locale`, `path`, `title`, `actor_id` |
| `page.unpublished` | Seite zurückgenommen | `page_id`, `locale`, `path`, `title`, `actor_id` |
| `page.updated` | Seitenmetadaten gespeichert (Builder-Speichern, Seiten-Admin, `PATCH /pages/{id}`) | `page_id`, `locale`, `path`, `title`, `parent_id`, `actor_id` |
| `page.deleted` | Seite in den Papierkorb (Admin-UI und API) | `page_id`, `locale`, `path`, `title`, `actor_id`, `deleted_count` |
| `page.review_submitted` | Zur Freigabe eingereicht | `page_id`, `locale`, `path`, `title`, `actor_id` |
| `page.review_rejected` | Freigabe abgelehnt | `page_id`, `locale`, `path`, `title`, `actor_id` |
| `media.uploaded` | Medium hochgeladen (Admin-UI und API) | `media_id`, `mime`, `disk_key`, `original_name` |
| `media.deleted` | Medium gelöscht (Admin-UI und API) | `media_id`, `mime`, `disk_key`, `original_name` |
| `user.invited` | Einladung angelegt (Admin-UI und API) | `invite_id`, `email`, `role` (Slug), `actor_id` |
| `user.registered` | Selbstregistrierung | `user_id`, `email` |
| `plugin.enabled` / `plugin.disabled` | Plugin umgeschaltet | `plugin`, `enabled`, `actor_id` |
| `form.submitted` | Formular abgeschickt (Plugin `nexis/forms`, nur bei aktivem Plugin) | `submission_id`, `form_id`, `form_slug`, `locale`, `name`, `email`, `fields` |

Payload signiert mit HMAC-SHA256 im Header `X-Nexis-Signature: sha256=<hex>`. Retry mit Exponential Backoff über die Queue.

## 7.8 Idempotenz

Schreibende Plugin-Endpunkte (Form-Submit, Zahlungs-Callbacks) akzeptieren `Idempotency-Key` (Header oder Formularfeld `_idempotency_key`). Helper: `Nexis\Http\Idempotency` (`keyFrom` / `check` / `remember`). Der Kern speichert Key + Hash der Anfrage und Antwortmetadaten für 24 h pro Site (`idempotency_keys`). Gleiche Key+Payload → Replay; gleicher Key mit anderer Payload → `409`. Ablaufbereinigung über `php bin/cron.php`.

Provider-Callbacks ohne Browser-Session: `$kernel->registerCsrfExempt('/ext/vendor/plugin/webhook')` und Authentizität per `Nexis\Security\HmacSignature::verify` (Header-Format wie Outbound `X-Nexis-Signature: sha256=…`).

Das Kontaktformular (`nexis/forms`) setzt pro Seitenaufruf automatisch einen Key.
