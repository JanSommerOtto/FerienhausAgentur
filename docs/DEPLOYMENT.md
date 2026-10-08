# Deployment: schleiagentur.de

Anleitung für den Administrator: Was der Webserver können muss und wie die Website über GitLab CI/CD veröffentlicht wird.

## Kurzfassung

- Die Website ist eine **statische Seite** (Astro). Gebaut wird sie in **GitLab CI/CD**, auf den Server kommen nur fertige Dateien.
- Auf dem Server werden **kein Node.js, keine Datenbank und kein CMS** gebraucht.
- Einzige dynamische Datei ist **`anfrage.php`** für das Kontaktformular. Dafür sind **PHP und ein funktionierender Mailversand** nötig.
- Ablauf: Push auf `main` → Pipeline startet → Job **build** per Knopfdruck starten → Job **deploy** lädt `dist/` per FTP nach `/web`.

| Projektdaten | |
|---|---|
| Repository | https://gitlab.2sm.de/schleiblick/schleiagentur |
| Produktions-Branch | `main` |
| Pipeline | `.gitlab-ci.yml` (eingerichtet von Oliver Niehaus) |
| Build-Befehl | `npm ci && npm run build` (Node.js 22 oder neuer) |
| Build-Ausgabe | Ordner `dist/` – dessen **Inhalt** gehört ins Webroot |
| Webroot auf dem Server | `/web` (FTP) |
| Ziel-Domain | `https://www.schleiagentur.de` (kanonisch mit `www`) |
| Hoster | 2spirits media / 2sm.de |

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

`anfrage.php` sendet an `info@schleiblick.de` mit Absender `noreply@schleiagentur.de` (eingerichtet von Oliver Niehaus). Beide stehen als Konstanten oben in [public/anfrage.php](../public/anfrage.php).

- Postfach **`info@schleiagentur.de`** muss existieren (oder Weiterleitung, z. B. auf `info@schleiblick.de`).
- Für die Domain **SPF**, besser auch **DKIM** und **DMARC** einrichten, sonst landen Anfragen im Spam.

**Versand per SMTP (empfohlen):** `anfrage.php` bringt PHPMailer 7.1.1 mit (`public/lib/phpmailer/`, keine Installation nötig). Sobald in `anfrage-config.php` ein `smtp_host` steht, wird per SMTP mit Anmeldung verschickt:

```php
'smtp_host'     => 'mail.example.de',          // SMTP-Server des Postfachs
'smtp_port'     => 587,                        // 587 = STARTTLS, 465 = SSL
'smtp_secure'   => 'tls',                      // 'tls' oder 'ssl'
'smtp_user'     => 'noreply@schleiagentur.de', // Postfach, das verschickt
'smtp_passwort' => 'PASSWORT',
// optional: 'smtp_absender' => '…', 'empfaenger' => '…'
```

- Dafür ein Postfach **`noreply@schleiagentur.de`** anlegen (oder ein vorhandenes nutzen und als `smtp_user`/`smtp_absender` eintragen).
- PHP muss ausgehende Verbindungen auf Port 587 bzw. 465 aufbauen dürfen.
- Fehler beim SMTP-Versand landen im PHP-Error-Log (`anfrage.php SMTP-Fehler: …`); der Besucher sieht eine Hinweisseite mit Telefonnummer.

Ohne `smtp_host` fällt `anfrage.php` auf PHP-`mail()` zurück. Dann muss der Server Mails als `noreply@schleiagentur.de` versenden dürfen.

### Spamschutz (mCaptcha)

Das Formular ist mit mCaptcha geschützt (eigene Instanz `https://captcha.2sm.de`). Ohne gültiges Captcha verschickt `anfrage.php` keine E-Mail.

1. Im mCaptcha-Dashboard einen **Sitekey** für `www.schleiagentur.de` anlegen und das **Account-Secret** (Einstellungen) heraussuchen.
2. Den Sitekey in [src/data/site.ts](../src/data/site.ts) bei `mcaptcha.sitekey` eintragen (er ist öffentlich und darf ins Repository).
3. Auf dem Server im Spezialverzeichnis **`/private`** (neben `/web`) die Datei `anfrage-config.php` anlegen. `anfrage.php` liest sie aus `dirname(__DIR__) . '/private/anfrage-config.php'`. Sie gehört **nicht** ins Repository und wird beim Deployment nicht überschrieben:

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

## 3. Veröffentlichung über GitLab CI/CD

### So läuft es aktuell

Die Pipeline ist in [.gitlab-ci.yml](../.gitlab-ci.yml) definiert und läuft nur auf `main`:

1. **Push auf `main`** → GitLab legt eine Pipeline an.
2. Job **`build`** (Stage *build*) startet **nicht automatisch**, sondern per Knopfdruck: *Build → Pipelines → ▶ build*. Er führt `npm ci && npm run build` im Image `node:22` aus und hält `dist/` eine Stunde als Artefakt vor.
3. Job **`deploy`** (Stage *deploy*) läuft danach automatisch und lädt den Inhalt von `dist/` mit `ncftpput` nach `/web/`.

Damit geht nichts versehentlich live: Jede Veröffentlichung braucht den bewussten Klick auf *build*.

**CI/CD-Variablen** (Settings → CI/CD → Variables, jeweils *Masked* und *Protected*):

| Variable | Inhalt |
|---|---|
| `FTP_HOST` | FTP-Server des Webspaces |
| `FTP_USER` | FTP-Benutzer |
| `FTP_PASSWORD` | FTP-Passwort |

### Empfohlene Verbesserungen am deploy-Job

Der aktuelle Job funktioniert, hat aber drei Schwächen:

1. **Unverschlüsselt:** `ncftp` nutzt einfaches FTP – Zugangsdaten und Dateien gehen im Klartext übers Netz.
2. **Alte Dateien bleiben liegen:** Der erste `ncftp`-Block soll laut Kommentar `/web` leeren, führt aber nur `ls` aus. Gelöschte oder umbenannte Dateien (z. B. alte `/_astro/…`-Bilder) sammeln sich an.
3. **Versteckte Dateien fehlen:** `dist/*` überträgt keine Dateien mit führendem Punkt – eine spätere `public/.htaccess` käme nicht an.

Alle drei löst ein Wechsel auf `lftp` mit `mirror` über FTPS:

```yaml
deploy:
  stage: deploy
  image: alpine:latest
  dependencies:
    - build
  before_script:
    - apk add --no-cache lftp
  script:
    - export LFTP_PASSWORD="$FTP_PASSWORD"
    - |
      lftp --env-password -u "$FTP_USER" "$FTP_HOST" -e "
        set ftp:ssl-force true;
        set ftp:ssl-protect-data true;
        set ssl:verify-certificate yes;
        mirror --reverse --delete --verbose --exclude-glob stats/ dist/ /web/;
        quit"
  rules:
    - if: '$CI_COMMIT_BRANCH == "main"'
      when: on_success
    - when: never
```

- `mirror --reverse` lädt hoch und überträgt auch Dateien mit Punkt am Anfang.
- `--delete` entfernt Dateien in `/web`, die es im Build nicht mehr gibt. **`stats/` ist ausgenommen.** Liegen weitere fremde Ordner in `/web` (z. B. `.well-known/`), diese ebenfalls per `--exclude-glob` ausnehmen.
- `anfrage-config.php` liegt in `/private` (außerhalb von `/web`) und wird deshalb nie angefasst.
- Unterstützt der Server kein FTPS, bitte SFTP nutzen (`lftp sftp://…`) statt auf unverschlüsseltes FTP zurückzufallen.

### Lokale Vorschau

Ohne Server: `npm install` und `npm run dev` → http://localhost:4321/ (das Kontaktformular funktioniert lokal nicht, da PHP fehlt).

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
- [ ] Formular ohne gelöstes Captcha abschicken → Fehlerseite „Spamschutz nicht bestätigt“
- [ ] Formular mit leerem Pflichtfeld abschicken → Fehlerseite „Angaben unvollständig“
- [ ] Unbekannte Adresse (z. B. `/gibt-es-nicht`) → eigene 404-Seite
- [ ] `/_astro/…`-Dateien liefern `Cache-Control: immutable`, HTML nicht (`curl -I`)
- [ ] `https://www.schleiagentur.de/sitemap-index.xml` erreichbar
- [ ] Verzeichnislisting ist aus (`/_astro/` zeigt keine Dateiliste)

## 6. Ansprechpartner / Offene Punkte

- Fachlich: Jan Sommer, 04642 921422
- Technisch: Oliver Niehaus (GitLab-Pipeline, Server)
- Vom Administrator zu klären und zurückzumelden:
  - Ist FTPS oder SFTP möglich? (siehe Empfehlung in Abschnitt 3)
  - `/private/anfrage-config.php` mit mCaptcha-Secret angelegt?
  - SMTP-Zugang für `noreply@schleiagentur.de` in `anfrage-config.php` eingetragen?
  - Wird Cloudflare genutzt? (sonst Abschnitt in der Datenschutzerklärung entfernen)

### Vor dem ersten Klick auf „build“

- [ ] Echte E-Mail-Adresse in `src/data/site.ts` eingetragen
- [ ] Einverständnis der Mitarbeiterinnen (Namen, Teambild) liegt vor
- [ ] `anfrage-config.php` liegt auf dem Server
