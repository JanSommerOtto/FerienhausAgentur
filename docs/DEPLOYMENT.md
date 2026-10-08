# Deployment: schleiagentur.de

Anleitung für den Administrator: Was der Webserver können muss und wie die Website automatisch aus GitHub veröffentlicht wird.

## Kurzfassung

- Die Website ist eine **statische Seite** (Astro). Gebaut wird sie in **GitHub Actions**, auf den Server kommen nur fertige Dateien.
- Auf dem Server werden **kein Node.js, keine Datenbank und kein CMS** gebraucht.
- Einzige dynamische Datei ist **`anfrage.php`** für das Kontaktformular. Dafür sind **PHP und ein funktionierender Mailversand** nötig.
- Empfohlener Ablauf: Push auf `main` → GitHub Actions baut → Upload per **SSH/rsync** (alternativ FTPS) ins Webroot.

| Projektdaten | |
|---|---|
| Repository | https://github.com/JanSommerOtto/FerienhausAgentur |
| Produktions-Branch | `main` |
| Build-Befehl | `npm ci && npm run build` (Node.js 22 oder neuer) |
| Build-Ausgabe | Ordner `dist/` – dessen **Inhalt** gehört ins Webroot |
| Ziel-Domain | `https://www.schleiagentur.de` (kanonisch mit `www`) |
| Bisheriger Hoster (lt. Datenschutzerklärung schleiblick.de) | 2spirits media, Süderbrarup – bitte bestätigen |

---

## 1. Anforderungen an den Webserver

### Pflicht

| Bereich | Anforderung |
|---|---|
| Webserver | Apache 2.4 oder nginx; beliebiger Webspace, der statische Dateien ausliefert |
| HTTPS | Gültiges TLS-Zertifikat für `schleiagentur.de` **und** `www.schleiagentur.de` (z. B. Let's Encrypt) |
| PHP | PHP **8.1 oder neuer** (läuft ab 7.4), nur für `anfrage.php` |
| PHP-Erweiterungen | `mbstring` (wird für `mb_substr` genutzt), `filter` (Standard) |
| Mailversand | PHP-`mail()` muss funktionieren (sendmail/Postfix des Hosters) |
| Zugang für Deployment | **SSH/SFTP mit Schlüssel** (bevorzugt) oder FTPS |
| Speicherplatz | ca. 10 MB, mit Reserve 100 MB |

### Mailversand / E-Mail-Zustellbarkeit

`anfrage.php` sendet an `info@schleiagentur.de` mit Absender `website@schleiagentur.de`. Beide stehen als Konstanten oben in [public/anfrage.php](../public/anfrage.php).

- Postfach **`info@schleiagentur.de`** muss existieren (oder die Empfängeradresse in der PHP-Datei anpassen).
- Der Absender **`website@schleiagentur.de`** muss vom Server aus versendet werden dürfen.
- Für die Domain **SPF**, besser auch **DKIM** und **DMARC** einrichten, sonst landen Anfragen im Spam.
- Falls der Hoster `mail()` sperrt: Bitte Bescheid geben. Dann wird auf SMTP-Versand (z. B. PHPMailer) umgestellt.

### Spamschutz (mCaptcha)

Das Formular ist mit mCaptcha geschützt (eigene Instanz `https://captcha.2sm.de`). Ohne gültiges Captcha verschickt `anfrage.php` keine E-Mail.

1. Im mCaptcha-Dashboard einen **Sitekey** für `www.schleiagentur.de` anlegen und das **Account-Secret** (Einstellungen) heraussuchen.
2. Den Sitekey in [src/data/site.ts](../src/data/site.ts) bei `mcaptcha.sitekey` eintragen (er ist öffentlich und darf ins Repository).
3. Auf dem Server **eine Ebene über dem Webroot** die Datei `anfrage-config.php` anlegen. Sie gehört **nicht** ins Repository und wird beim Deployment nicht überschrieben:

   ```php
   <?php
   return [
       'mcaptcha_instanz' => 'https://captcha.2sm.de',
       'mcaptcha_sitekey' => 'SITEKEY',
       'mcaptcha_secret'  => 'ACCOUNT-SECRET',
   ];
   ```

4. PHP muss ausgehende HTTPS-Verbindungen per `file_get_contents` aufbauen dürfen (`allow_url_fopen = On`).

Fehlt die Datei oder ist der mCaptcha-Server nicht erreichbar, lehnt das Formular Anfragen ab und verweist auf die Telefonnummer.

### Nicht nötig

Node.js auf dem Server, Datenbank, Cronjobs, Cookie-Banner (die Seite setzt keine Cookies und lädt keine externen Ressourcen).

---

## 2. Serverkonfiguration

### URL-Struktur

Jede Seite liegt als `ordner/index.html` vor:

```
/                 → index.html
/ueber-uns/       → ueber-uns/index.html
/impressum/       → impressum/index.html
/datenschutz/     → datenschutz/index.html
/danke/           → danke/index.html   (Ziel nach Formularversand)
/anfrage.php      → Formularverarbeitung (POST)
/_astro/...       → CSS, Bilder, Schriften (Dateinamen mit Hash)
/sitemap-index.xml, /robots.txt, /favicon.svg
```

`DirectoryIndex index.html` muss aktiv sein. Aufrufe ohne Schrägstrich (`/impressum`) sollen per 301 auf `/impressum/` umleiten (macht Apache mit `mod_dir` automatisch).

### Weiterleitungen

- `http://` → `https://` (301)
- `schleiagentur.de` → `www.schleiagentur.de` (301), da Canonical-URLs und Sitemap mit `www` erzeugt werden.

### Caching

- `/_astro/*`: Dateinamen enthalten einen Hash und ändern sich bei jedem Build → **1 Jahr, `immutable`**
- HTML-Dateien: **nicht cachen** bzw. immer neu validieren (`no-cache`), damit Änderungen sofort sichtbar sind

### Apache: Beispiel `.htaccess` (im Webroot)

```apache
# HTTPS + www erzwingen
RewriteEngine On
RewriteCond %{HTTPS} off [OR]
RewriteCond %{HTTP_HOST} !^www\. [NC]
RewriteRule ^ https://www.schleiagentur.de%{REQUEST_URI} [L,R=301]

DirectoryIndex index.html index.php
ErrorDocument 404 /404.html
Options -Indexes

# Kompression
<IfModule mod_deflate.c>
  AddOutputFilterByType DEFLATE text/html text/css application/javascript image/svg+xml application/xml
</IfModule>

# Caching
<IfModule mod_headers.c>
  <FilesMatch "\.(css|js|webp|avif|jpg|png|woff2?|svg)$">
    Header set Cache-Control "public, max-age=31536000, immutable"
  </FilesMatch>
  <FilesMatch "\.html$">
    Header set Cache-Control "no-cache"
  </FilesMatch>

  # Sicherheits-Header
  Header always set Strict-Transport-Security "max-age=31536000"
  Header always set X-Content-Type-Options "nosniff"
  Header always set Referrer-Policy "strict-origin-when-cross-origin"
  Header always set X-Frame-Options "SAMEORIGIN"
</IfModule>
```

Hinweis: Die `immutable`-Regel betrifft nur sinnvoll `/_astro/`. `favicon.svg` liegt im Root und ändert sich praktisch nie, daher unkritisch.

> Wird die `.htaccess` im Repo gepflegt, gehört sie nach `public/.htaccess`. Dann wird sie bei jedem Build automatisch mit nach `dist/` kopiert.

### nginx: Beispiel (falls kein Apache)

```nginx
server {
  listen 443 ssl http2;
  server_name www.schleiagentur.de;
  root /var/www/schleiagentur/html;
  index index.html;

  location / {
    try_files $uri $uri/ =404;
  }

  error_page 404 /404.html;
  location = /404.html {
    internal;
  }

  location /_astro/ {
    add_header Cache-Control "public, max-age=31536000, immutable";
  }

  location ~ \.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php8.2-fpm.sock;
  }

  add_header X-Content-Type-Options nosniff;
  add_header Referrer-Policy strict-origin-when-cross-origin;
  gzip on;
  gzip_types text/css application/javascript image/svg+xml application/xml;
}

server {
  listen 80;
  listen 443 ssl;
  server_name schleiagentur.de www.schleiagentur.de;
  return 301 https://www.schleiagentur.de$request_uri;
}
```

(Im zweiten Block müssen für Port 443 ebenfalls die Zertifikate eingetragen werden; der Hauptblock darf `www` auf 443 nicht doppelt abdecken.)

---

## 3. Veröffentlichung über GitHub

### Empfohlen: GitHub Actions + rsync über SSH

Bei jedem Push auf `main` baut GitHub die Seite und überträgt nur geänderte Dateien.

**Vorbereitung auf dem Server**

1. Deploy-Benutzer mit Schreibrecht nur auf das Webroot anlegen (oder vorhandenen SFTP-Zugang nutzen).
2. Eigenes SSH-Schlüsselpaar nur für das Deployment erzeugen:
   ```bash
   ssh-keygen -t ed25519 -C "github-deploy-schleiagentur" -f deploy_key -N ""
   ```
3. Inhalt von `deploy_key.pub` in `~/.ssh/authorized_keys` des Deploy-Benutzers eintragen.
4. `rsync` muss auf dem Server verfügbar sein (bei Shared Hosting beim Hoster nachfragen; sonst FTPS-Variante unten).

**Secrets im GitHub-Repository** (Settings → Secrets and variables → Actions):

| Secret | Inhalt |
|---|---|
| `DEPLOY_HOST` | Hostname des Servers, z. B. `ssh.hoster.de` |
| `DEPLOY_PORT` | SSH-Port, meist `22` |
| `DEPLOY_USER` | SSH-Benutzer |
| `DEPLOY_PATH` | absoluter Pfad zum Webroot, **mit** Schrägstrich am Ende, z. B. `/var/www/schleiagentur/html/` |
| `DEPLOY_KEY` | Inhalt der privaten Datei `deploy_key` |

**Workflow-Datei** `.github/workflows/deploy.yml`:

```yaml
name: Deploy schleiagentur.de

on:
  push:
    branches: [main]
  workflow_dispatch:

concurrency:
  group: deploy-production
  cancel-in-progress: false

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - uses: actions/setup-node@v4
        with:
          node-version: 22
          cache: npm

      - run: npm ci
      - run: npm run build

      - name: SSH-Schlüssel einrichten
        run: |
          mkdir -p ~/.ssh
          echo "${{ secrets.DEPLOY_KEY }}" > ~/.ssh/id_ed25519
          chmod 600 ~/.ssh/id_ed25519
          ssh-keyscan -p "${{ secrets.DEPLOY_PORT }}" "${{ secrets.DEPLOY_HOST }}" >> ~/.ssh/known_hosts

      - name: Upload per rsync
        run: |
          rsync -avz --delete \
            -e "ssh -p ${{ secrets.DEPLOY_PORT }}" \
            dist/ "${{ secrets.DEPLOY_USER }}@${{ secrets.DEPLOY_HOST }}:${{ secrets.DEPLOY_PATH }}"
```

> **Achtung `--delete`:** Löscht im Zielordner alles, was nicht im Build enthalten ist. Das Webroot darf daher **nur** diese Website enthalten. Liegen dort andere Dateien (z. B. `.well-known/`, Statistik-Ordner), diese mit `--exclude` ausnehmen, z. B. `--exclude '.well-known'`.

### Alternative: FTPS (wenn kein SSH verfügbar ist)

Statt der beiden letzten Schritte:

```yaml
      - uses: SamKirkland/FTP-Deploy-Action@v4.3.5
        with:
          server: ${{ secrets.FTP_HOST }}
          username: ${{ secrets.FTP_USER }}
          password: ${{ secrets.FTP_PASSWORD }}
          protocol: ftps
          local-dir: ./dist/
          server-dir: ${{ secrets.FTP_PATH }}
```

Benötigt die Secrets `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_PATH`. Bitte **FTPS**, nicht unverschlüsseltes FTP.

### Nicht empfohlen

`git pull` + Build direkt auf dem Server: Dafür bräuchte der Server Node.js und `node_modules`, und ein fehlgeschlagener Build kann die Live-Seite beschädigen.

---

## 4. DNS

| Eintrag | Ziel |
|---|---|
| `schleiagentur.de` A/AAAA | IP des Webservers |
| `www.schleiagentur.de` CNAME oder A/AAAA | Webserver |
| MX | Mailserver für `info@schleiagentur.de` |
| TXT (SPF), DKIM, DMARC | passend zum versendenden Mailserver |

Falls Cloudflare vorgeschaltet wird: SSL-Modus **„Full (strict)“** verwenden. Die Datenschutzerklärung erwähnt Cloudflare bereits; wird es **nicht** genutzt, bitte Bescheid geben, damit der Abschnitt entfernt wird.

---

## 5. Abnahme nach dem ersten Deployment

- [ ] `https://www.schleiagentur.de/` lädt, Bilder und Schriften erscheinen
- [ ] `http://` und `schleiagentur.de` ohne `www` leiten per 301 auf `https://www.schleiagentur.de/` um
- [ ] `/ueber-uns/`, `/impressum/`, `/datenschutz/` laden; `/impressum` (ohne `/`) leitet um
- [ ] Testanfrage über das Kontaktformular → Weiterleitung auf `/danke/` und **E-Mail kommt an** (auch Spam-Ordner prüfen)
- [ ] Formular mit leerem Pflichtfeld abschicken → Fehlerseite „Angaben unvollständig“
- [ ] `/_astro/…`-Dateien liefern `Cache-Control: immutable`, HTML nicht (`curl -I`)
- [ ] `https://www.schleiagentur.de/sitemap-index.xml` erreichbar
- [ ] Verzeichnislisting ist aus (`/_astro/` zeigt keine Dateiliste)

## 6. Ansprechpartner / Offene Punkte

- Fachlich: Jan Sommer, 04642 921422
- Vom Administrator zu klären und zurückzumelden:
  - Hoster bestätigen (2spirits media?) und ob SSH/rsync oder nur FTPS möglich ist
  - Pfad zum Webroot
  - Funktioniert PHP-`mail()` und darf `website@schleiagentur.de` versenden?
  - Wird Cloudflare genutzt?
