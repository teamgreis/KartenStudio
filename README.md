# KartenStudio

Digitale Gruß-, Weihnachts-, Geburtstags- und Gutscheinkarten mit Benutzerkonten, Live-Vorschau, Gutschein-Status, Ablaufdatum und Admin-Dashboard – ausgelegt für **YunoHost (`My Webapp`)** mit **PHP** und **SQLite**.

## Voraussetzungen

- **YunoHost** mit installierter **My Webapp**
- **PHP 8.2+** mit `pdo`, `pdo_sqlite`, `json`, `mbstring`

## Einrichtung über YunoHost (`My Webapp`)

1. **App in YunoHost installieren:**
   Lege eine neue `My Webapp`-Instanz an (z. B. unter `ks.deine-domain.tld`).

2. **Code in das Webroot klonen:**
   Klone das Repository in das Webroot der App (z. B. `/var/www/my_webapp__4/www`):
   ```bash
   git clone <REPOSITORY_URL> /var/www/my_webapp__4/www