# Go-Live-Checkliste (Nexis 0.9.x)

Vor dem öffentlichen Betrieb abhaken. Details: [Sicherheit und Betrieb](../06-sicherheit-und-betrieb.md), [nginx](nginx.conf.example), [Queue](queue.md), [Restore](restore.md). API-Vertrag: [07 API](../07-api-und-schnittstellen.md) (Freeze bis 1.0).

## Umgebung

- [ ] Document Root = Projektroot; Deny-Regeln aktiv (Apache `.htaccess` oder [nginx](nginx.conf.example))
- [ ] HTTPS erzwungen (Zertifikat + Redirect)
- [ ] `.env`: `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `.env`: `APP_URL` mit `https://…` (ohne trailing slash außer Pfad-Prefix)
- [ ] `.env`: starker `APP_KEY` (nicht der Beispielwert)
- [ ] `.env`: `TRUSTED_PROXIES` nur mit IPs des Reverse Proxys (sonst leer)
- [ ] Datenbank-User nur mit Rechten auf die Nexis-DB
- [ ] `storage/` und `.env` nicht öffentlich erreichbar (Smoke: `/storage/`, `/.env` → 403)

## Mail und Jobs

- [ ] `MAIL_TRANSPORT=smtp` (oder `mail`) mit gültigem From
- [ ] Cron läuft minütlich: `php bin/cron.php` ([cron.md](cron.md) / [crontab.example](crontab.example))
- [ ] Testmail über Admin → Mail-Log prüfen (Status `sent`, SMTP-Protokoll bei Fehlern)
- [ ] Bei HTML-Benachrichtigungen: Client zeigt multipart korrekt (nicht nur Text-Fallback)

## Sicherheit

- [ ] Admin-Passwort stark; 2FA oder Passkey unter `/account` (Sicherheit) aktiv
- [ ] Optional: `PLUGIN_TRUST_PUBLIC_KEY` setzen, wenn nur signierte Plugin-ZIPs erlaubt sein sollen
- [ ] Consent/GA: CSP wird automatisch erweitert, wenn Google-IDs konfiguriert sind; Tags erst nach Opt-in
- [ ] Rechtliches: Datenschutz, Impressum, AGB vorhanden und Inhalte angepasst (fehlende Seiten: Admin → Seiten oder `php bin/seed-legal-pages.php`); AVV/Unterauftragsverarbeiter-Liste ([dpa-subprocessors.md](dpa-subprocessors.md)); Vendor-/SDK-Inventar ([vendor-inventory.md](vendor-inventory.md))
- [ ] Retention: `AUDIT_RETENTION_DAYS` / `FORMS_RETENTION_DAYS` in `.env` an Löschkonzept anpassen ([retention.md](retention.md)); Cron läuft regelmäßig
- [ ] Cron eingerichtet: `php bin/cron.php` minütlich ([crontab.example](crontab.example)) bzw. Web-Cron `cron.php` + `CRON_SECRET` ([cron.md](cron.md)); Backup-Planer unter `/admin/backups` aktiviert; Restore einmal getestet (Admin → Backups → Wiederherstellen **oder** `php bin/restore.php --latest --yes` auf Staging)
- [ ] Content-Sync Staging→Prod verstanden: `/admin/export` oder CLI ([content-sync.md](content-sync.md)) — kein Ersatz für Full-Backup
- [ ] Vor CMS-ZIP-Update immer Backup; bei Fehlern Restore, nicht „weiterprobieren“

## Smoke-Test

- [ ] `/` bzw. Default-Locale lädt
- [ ] `/admin/login` funktioniert
- [ ] Seite veröffentlichen → öffentliche URL zeigt Inhalt; Cache-Header plausibel
- [ ] Medien-Upload und Auslieferung
- [ ] Formular-Submit (falls Plugin aktiv)
- [ ] Standort-Karte: Embed lädt erst nach „Karte laden“ (OSM)
- [ ] `/health` → DB, `storage` und Queue-Status ok
- [ ] Optional: Admin → System → Health prüfen (Queue-Tiefe, Disk, PHP)
- [ ] Optional: A11y-Kurzcheck ([accessibility.md](accessibility.md)); Theme-Kontrast unter Admin → Theme → Farben
- [ ] Bei UGC/US-Hosting: Notice-/Takedown-Kontakt und Prozess ([notice-takedown.md](notice-takedown.md))

## Scope 0.9 (Stabilisierung)

- HTML-Admin-CMS mit Themes (Atelier, Editorial, Nord, …) und First-Party-Plugins (`compatibleCore` `^0.9`)
- Admin-/Public-GUI-i18n (de/en); Content-Sync, SSO/OIDC, Passkeys, Einladungen, Papierkorb, Menü-Editor
- REST-API `/api/v1` **eingefroren** bis 1.0 (siehe [07 API](../07-api-und-schnittstellen.md)); Tokens unter `/admin/api-tokens`; CORS über `API_CORS_ORIGINS`
- Medien: Raster + PDF + **sanitisierte SVG**; Backups/Restore rein PHP/PDO; CMS-Update-Banner
- Rollen-Matrix unter `/admin/roles`; Plugin-/Theme-Marktplatz (freie Pakete); Bezahlplugins: nicht Bestandteil
