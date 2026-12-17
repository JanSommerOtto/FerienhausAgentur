# SchleiAgentur – Website für Eigentümer

Landingpage der SchleiAgentur (www.schleiagentur.de) für **Eigentümer von Ferienhäusern an der Schlei**. Ziel: Eigentümer gewinnen, die ihr Haus von uns vermieten und betreuen lassen. Gäste buchen später über www.schleiblick.de.

Gebaut mit [Astro](https://astro.build) als statische Seite, das Kontaktformular läuft über PHP beim eigenen Webhoster.

## Schnellstart

Voraussetzung: [Node.js](https://nodejs.org) ab Version 22.

```bash
npm install       # einmalig
npm run dev       # Entwicklungsserver auf http://localhost:4321
npm run build     # fertige Website nach dist/ bauen
npm run preview   # gebaute Seite lokal ansehen
```

## Inhalte pflegen

| Was                                    | Wo                                   |
| -------------------------------------- | ------------------------------------ |
| Telefon, E-Mail, Adresse, Ansprechperson | `src/data/site.ts`                 |
| Texte der einzelnen Abschnitte         | `src/components/*.astro`             |
| Häufige Fragen                         | `src/components/FAQ.astro`           |
| Stimmen von Eigentümern                | `src/components/Stimmen.astro`       |
| Impressum / Datenschutz                | `src/pages/impressum.astro`, `src/pages/datenschutz.astro` |
| Formular-Empfänger                     | `public/anfrage.php` (oben)          |
| Bilder                                 | `src/assets/` (werden beim Build automatisch verkleinert) |

Offene Platzhalter stehen in `<spitzen Klammern>` oder sind mit `TODO` markiert.

Der Abschnitt „Stimmen“ bleibt ausgeblendet, bis echte Zitate eingetragen sind.

## Aufbau der Startseite

1. Hero mit Kernbotschaft und Call-to-Action
2. Vertrauensleiste (65+ Häuser, Büro, Reinigung, Hausmeister vor Ort)
3. „Kennen Sie das?“ – Sorgen der Eigentümer und unsere Antworten
4. Leistungen „Alles aus einer Hand“
5. Moderne Technik (KI-Assistent, Objekt-Wiki, Heizung, Preise)
6. Ablauf in vier Schritten
7. Region / Team vor Ort
8. Stimmen von Eigentümern
9. Häufige Fragen
10. Kontaktformular

## Veröffentlichen

Server-Anforderungen und Veröffentlichung über GitLab CI/CD (`.gitlab-ci.yml`): siehe [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

Manuell:

1. `npm run build`
2. Den **Inhalt** des Ordners `dist/` per FTP/SFTP in das Web-Verzeichnis des Hosters laden.
3. Prüfen, dass PHP aktiv ist und `mail()` funktioniert: Formular einmal testweise absenden.

## Ordnerstruktur

```
src/
  components/   Abschnitte der Seite
  layouts/      Grundgerüst (Head, Header, Footer)
  pages/        Startseite, Impressum, Datenschutz, Danke
  styles/       Farben, Schriften, Grundlayout
  data/site.ts  Firmendaten an einer Stelle
  assets/       Logo und Fotos
public/
  anfrage.php   Formularversand
```
