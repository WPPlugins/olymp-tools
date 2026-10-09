# Olymp Tools – neue Version veröffentlichen (SVN / TortoiseSVN)

- Plugin: `D:\save\Work\Olymp Agency\WPTest\Local\SparkPlus\app\public\wp-content\plugins\olymp-tools`
- SVN-Arbeitskopie: `D:\save\Work\Olymp Agency\Intern\olymp-tools\svn`
- Login: WordPress.org-Benutzer `olympagency` + SVN-Passwort (Profil → Account & Security)

**Erstveröffentlichung 1.0.0:** Schritt 1 und 3 überspringen.

## 1) Version eintragen (z. B. `1.0.1`)
- `olymp-tools.php`: Header `Version` + `OLYMP_TOOLS_VERSION`
- `readme.txt`: `Stable tag`, `Changelog` (+ ggf. `Upgrade Notice`), `Tested up to` aktuell halten
- Bei geänderten JS-/CSS-Dateien die `VERSION`-Konstante in `olymp-tools-core.php` bzw. im betroffenen Tool erhöhen

## 2) Prüfen
**Werkzeuge → Plugin Check** → keine Fehler. Warnungen zu `.gitignore` und zu dieser Datei sind ok.

## 3) SVN Update
Rechtsklick auf `svn` → **SVN Update**.

## 4) `trunk` ersetzen
Inhalt von `trunk` löschen, dann den **Inhalt** des Plugin-Ordners hineinkopieren.
Nicht mitkopieren: `.git`, `.gitignore`, `new_version_svn_workflow.md`, `*.zip`

Danach liegen in `trunk` nur: `assets` `languages` `tools` `LICENSE` `olymp-tools-core.php` `olymp-tools.php` `readme.txt`

## 5) Änderungen anmelden
Rechtsklick auf `trunk` → **TortoiseSVN → Check for modifications**:
unversioned (`?`) → **Add**, missing (`!`) → **Delete**

## 6) Commit
Rechtsklick auf `trunk` → **SVN Commit**, Nachricht `Release 1.0.1`. Ab jetzt ist der Stand öffentlich.

## 7) Tag
Rechtsklick auf `trunk` → **TortoiseSVN → Branch/Tag** → To path `/tags/1.0.1`, HEAD revision.
Der Tag-Name muss exakt dem `Stable tag` entsprechen.

## 8) Kontrolle
Nach ein paar Minuten zeigt https://wordpress.org/plugins/olymp-tools/ die neue Version.

---
- **Nur readme geändert** (z. B. `Tested up to`): `readme.txt` in `trunk` und in `tags/<aktuelle Version>` anpassen, committen. Keine neue Version nötig.
- **Icon, Banner, Screenshots** gehören in `svn/assets/`, nicht in `trunk`: `icon-128x128.png`, `icon-256x256.png`, `banner-772x250.png`, `banner-1544x500.png`.
- **Einen Tag nie nachträglich ändern.** Bei Fehlern eine neue Version veröffentlichen.
