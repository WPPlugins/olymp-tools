# Olymp Tools – neue Version veröffentlichen (SVN / TortoiseSVN)

## 1) Version eintragen (z. B. `1.0.1`)
- `olymp-tools.php`: Header `Version` + `OLYMP_TOOLS_VERSION`
- `readme.txt`: `Stable tag`, `Changelog` (+ ggf. `Upgrade Notice`), `Tested up to` aktuell halten
- Bei geänderten JS-/CSS-Dateien die `VERSION`-Konstante in `olymp-tools-core.php` bzw. im betroffenen Tool erhöhen

## 2) SVN Update
Rechtsklick auf `svn` → **SVN Update**.

## 3) `trunk` ersetzen
Inhalt von `trunk` löschen, dann den **Inhalt** des Plugin-Ordners hineinkopieren.
Nicht mitkopieren: `.git`, `.gitignore`, `new_version_svn_workflow.md`, `*.zip`

Danach liegen in `trunk` nur: `assets` `languages` `tools` `LICENSE` `olymp-tools-core.php` `olymp-tools.php` `readme.txt`

## 4) Änderungen anmelden
Rechtsklick auf `trunk` → **TortoiseSVN → Check for modifications**:
unversioned (`?`) → **Add**, missing (`!`) → **Delete**

## 5) Commit
Rechtsklick auf `trunk` → **SVN Commit**, Nachricht `Release 1.0.1`. Ab jetzt ist der Stand öffentlich.

## 6) Tag
Rechtsklick auf `trunk` → **TortoiseSVN → Branch/Tag**:
- **To path:** `/tags/1.0.1` (exakt wie `Stable tag`)
- **⚠ HEAD revision in the repository** auswählen
- **Log message:** `Tag 1.0.1`

---
- **Nur readme geändert** (z. B. `Tested up to`): `readme.txt` in `trunk` und in `tags/<aktuelle Version>` anpassen, committen. Keine neue Version nötig.
- **Icon, Banner, Screenshots** gehören in `svn/assets/`, nicht in `trunk`: `icon-128x128.png`, `icon-256x256.png`, `banner-772x250.png`, `banner-1544x500.png`.
- **Einen Tag nie nachträglich ändern.** Bei Fehlern eine neue Version veröffentlichen.
