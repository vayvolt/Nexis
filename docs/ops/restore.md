# Backup & Restore

Ein Backup aus dem Admin, von `php bin/backup.php` (oder `composer backup`) liegt unter `storage/backups/{timestamp}.zip` und enthält:

- `database.sql` – logischer MariaDB-Dump (PDO/`PhpSqlDump`, ohne `mysqldump`)
- `media/` – Kopie von `storage/media/` (abwählbar)
- `manifest.json` – Metadaten (`engine: php-pdo`)

Ältere Installationen können noch explodierte Ordner `storage/backups/{timestamp}/` haben — Liste, Download und Restore lesen beide Formate.

Schlägt das Backup fehl (DB-Fehler, leerer Dump, Medien-Fehler), wird das unvollständige Verzeichnis **verworfen** — damit kein kaputter Stand als Restore-Quelle dient.

Dump und Restore laufen rein über PHP/PDO (kein CLI-Client, kein `exec`/`proc_open`). Damit funktionieren Sicherungen und CMS-Upgrades auch auf Shared Hosting, solange die PHP-DB-Verbindung ausreicht. Stored Procedures werden nicht exportiert (Nexis legt keine an).

`.env` und Secrets gehören **nicht** ins Backup-Archiv; getrennt und verschlüsselt sichern. Der Admin-Download filtert `.env`-Dateien zusätzlich aus dem ZIP heraus.

## Backups im Admin (`/admin/backups`)

Recht `settings.manage`, System → Backups:

- **Liste** aller Sicherungen mit Name (`YYYYMMDD-HHMMSS`), Zeit (UTC), Größe, Bestandteilen (`ZIP`, `database.sql`, `media/`) und Datenbankname aus dem Manifest
- **Jetzt sichern** — erzeugt direkt `YYYYMMDD-HHMMSS.zip` (Datenbank immer, Medien optional). Liegt das letzte Backup weniger als eine Minute zurück, wird der Lauf abgelehnt (Doppelklick-Schutz).
- **Download** des ZIP (bereits archiviert) oder nur `database.sql`
- **Löschen** einer Sicherung (mit Bestätigung)
- **Wiederherstellen** einer Sicherung (Bestätigungsdialog, Medien optional abwählbar) — überschreibt die aktuelle Datenbank und optional `storage/media`

CLI-Restore (`php bin/restore.php`) bleibt parallel verfügbar.

### Planer

Im selben Screen; gespeichert als Site-Settings `backup.schedule.enabled`, `.interval` (`daily`/`weekly`), `.retain` (1–60) und `.include_media`, dazu `backup.schedule.last_run` als Zeitstempel des letzten Laufs.

Ist der Planer fällig, wird ein Backup erstellt und **alle Sicherungen über die Aufbewahrungsanzahl hinaus** werden gelöscht (älteste zuerst). Dateien/Ordner, die nicht dem Namensmuster `YYYYMMDD-HHMMSS` entsprechen, bleiben unangetastet. Manuelle Backups über die UI löschen nie automatisch.

Ausgeführt wird der Planer am Ende von **`php bin/cron.php`** (einheitlicher Cron, siehe [cron.md](cron.md) / [crontab.example](crontab.example)). Datei-Lock: `storage/cache/backup-schedule.lock` gegen Parallelläufe mit einem reinen `php bin/backup.php --scheduled` (nur Fallback, wenn kein Cron läuft).

Ist nichts fällig, passiert nichts (Exit 0). Empfohlen: Cron jede Minute auf `bin/cron.php`.

`backup.schedule.last_run` protokolliert den **Versuch**, nicht den Erfolg: Ein fehlgeschlagenes Backup (DB-Fehler, volle Platte) landet im Log und wird erst im nächsten Intervall erneut probiert, statt bei jedem Worker-Lauf. Nach dem Beheben der Ursache hilft „Jetzt sichern“ in der UI. Existiert noch kein `last_run`, zählt das neueste vorhandene Backup als letzter Lauf — ein frisch aktivierter Planer verdoppelt ein gerade erstelltes Backup also nicht.

Ein einzelnes Backup ohne Planer-Logik erzeugt weiterhin `php bin/backup.php`, optional mit `--no-media`.

## Vor einer Neuinstallation (Web-Installer)

Wenn „Datenbank leeren“ aktiv ist, legt der Installer **vor** dem Wipe ein Backup an. Schlägt die Installation danach fehl, wird dieses Backup automatisch zurückgespielt. Schlägt das Backup selbst fehl, wird **nicht** geleert.

## Vor einem CMS-Update

### Im Admin (ohne Konsole)

Unter **Update** (`/admin/update`), Recht `settings.manage`:

1. **Katalog:** „Nach CMS-Update suchen“ → „Jetzt auf v… upgraden“ bestätigen  
2. **ZIP-Upload:** offizielles CMS-ZIP wählen → „ZIP hochladen und updaten“ (ohne Katalog / Offline)

Das Update startet im Hintergrund (Worker `bin/cms-upgrade.php`, Fallback im Browser-Request). Auf der Update-Seite erscheint eine Schritt-für-Schritt-Anzeige (Wartungsmodus, Backup, Paket bereitstellen, Entpacken, Snapshot, Dateien, Migration, Cache, Abschluss).

Ablauf intern: Wartungsmodus → DB-Backup + Code-Snapshot der ersetzten Pfade → ZIP vom Katalog **oder** Upload → Core-Dateien ersetzen (`.env`/`storage/` bleiben) → `Migrator` (nur bei Upgrade) → Cache leeren. Bei Fehler: Code aus Snapshot + DB aus Backup zurück; Wartungsmodus geht wieder aus, sofern der Rollback geklappt hat (sonst bleibt er an).

Ältere Katalog-Versionen können unter demselben Screen manuell gewählt werden (**Code-Downgrade**). Das Datenbankschema wird dabei nicht zurückgerollt. Ein ZIP-Upload mit älterer Version wirkt ebenso als Code-Downgrade.

### Manuell (ZIP + CLI)

1. Wartungsmodus (optional) unter Einstellungen → Betrieb.
2. Backup: `php bin/backup.php` oder „Jetzt sichern“ unter `/admin/backups` — bei Fehler **nicht** updaten.
3. Neues CMS-ZIP vom Katalog installieren / Dateien ersetzen.
4. Bei Problemen zurückrollen: `php bin/restore.php --latest --yes` (oder konkreten Namen `YYYYMMDD-HHMMSS`).
5. Wartungsmodus aus, Smoke-Test.

## Restore in der Admin-UI

Unter `/admin/backups` bei einer Sicherung mit `database.sql`: **Wiederherstellen**, Bestätigung im Dialog, optional „Medien ersetzen“ (PDO-Restore). Nach dem Lauf: Smoke-Test Startseite, `/admin/login`, Medien.

## Restore per Skript

```bash
# Backups auflisten
php bin/restore.php

# Neuestes Backup (DB + Medien), Page-Cache wird geleert
php bin/restore.php --latest --yes

# Bestimmtes Backup, nur Datenbank
php bin/restore.php 20260928-091500 --db-only --yes
```

`--yes` ist Pflicht (destruktiv). Ohne Flag bricht das Skript ab.

## Restore manuell (Staging)

1. Leere Zieldatenbank anlegen (oder vorhandene droppen).
2. Dump einspielen:

```bash
mysql -u root -p nexis < storage/backups/YYYYMMDD-HHMMSS/database.sql
```

3. Medien zurückkopieren:

```bash
# Windows PowerShell Beispiel
Remove-Item -Recurse -Force storage\media
Copy-Item -Recurse storage\backups\YYYYMMDD-HHMMSS\media storage\media
```

4. `.env` der Staging-Umgebung setzen (`APP_KEY`, DB-Zugangsdaten, `APP_URL`).
5. `composer install --no-dev` (Produktion) bzw. `composer install`.
6. Optional: `php bin/migrate.php` nur wenn das Backup älter ist als neuere Migrationen – sonst nicht nötig.
7. Cache leeren: Ordner `storage/cache/pages` löschen (macht `bin/restore.php` automatisch).
8. Smoke-Test: `/de`, `/admin/login`, Medien-URL, Formular-Submit.

## Hinweise

- Restore reproduziert Inhalte und Medien der gesamten Installation (eine Website).
- Plugin-/Theme-Code kommt aus Git bzw. Deploy-Artefakt, nicht aus dem DB-Backup.
- Nach Restore App-Key unverändert lassen, sonst sind signierte Preview-URLs und ggf. verschlüsselte Settings ungültig.
