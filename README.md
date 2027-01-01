# Luzi-Galerie

Eine kleine Fotogalerie für die [Pfadi St. Luzi](https://stluzi.ch), mit Anmeldung über MiData. Sie ersetzt die bisherige Chevereto-Galerie und läuft unter galerie.stluzi.ch.

- **Leitende** laden Fotos in Nextcloud (cloud.stluzi.ch) hoch und ordnen sie dort in Ordnern.
- **Mitglieder** melden sich mit ihrem MiData-Konto an und können die Fotos nur ansehen. Die Galerie hat keinen Upload und keine Verwaltung.
- **Eine Regel für den Zugang:** Wer in einer der freigegebenen MiData-Gruppen eine Rolle hat, sieht alle Fotos.

Die ganze Galerie ist eine PHP-Datei (`galerie/index.php`, rund 650 Zeilen), ohne Framework, Datenbank oder Build-Schritt. So läuft sie auf einem gewöhnlichen Shared Hosting mit Plesk.

## Anmeldung über MiData

Die Galerie nutzt OAuth 2.0 von hitobito, wie es in der [hitobito-Dokumentation](https://github.com/hitobito/hitobito/blob/master/doc/developer/people/oauth.md) beschrieben ist.

| | |
|---|---|
| Ablauf | Authorization Code mit PKCE (S256) und `state` |
| Scope | `with_roles` |
| Endpunkte | `/oauth/authorize`, `/oauth/token`, `/oauth/profile` (mit `X-Scope: with_roles`) |
| Redirect-URI | Die in MiData registrierte URI, exakt gleich in `redirect_uri` einzutragen (Standard: `base_url` + `/index.php`) |
| Gelesene Felder | nur `roles[].group_id` |

Die Galerie vergleicht die Gruppen-IDs der Rollen mit einer festen Liste in der Einstellungsdatei. Untergruppen sind nicht automatisch dabei, deshalb steht jede Stufe einzeln in der Liste. Die Mitgliedschaft wird nur bei der Anmeldung geprüft. Danach gilt die Anmeldung 12 Stunden.

## Datenschutz

- **Von MiData wird nichts gespeichert.** Weder Name, E-Mail noch Token landen in einer Datei, einer Datenbank oder einem Log. Das Access Token wird nur für die eine Abfrage des Profils gebraucht und dann verworfen.
- **Das Login-Cookie enthält nur ein Ablaufdatum**, signiert mit HMAC-SHA256. Es ist `HttpOnly`, `Secure` und `SameSite=Lax`.
- **Die Fotos liegen ausserhalb jedes Web-Ordners** und werden nur über `index.php` nach der Prüfung des Logins ausgeliefert. Ohne Login gibt es nur die Anmeldeseite.
- **Besucherinnen und Besucher erhalten verkleinerte Kopien ohne Metadaten**, also ohne GPS-Position. Es sind Fotos von Kindern und Jugendlichen.
- **Im Zweifel kein Zugang:** Antwortet MiData nicht oder fehlt etwas, wird der Zugang verweigert.
- Wer keinen Zugang erhält, sieht die eigenen Gruppen-IDs, damit die Webmaster die Liste ergänzen können. Diese werden nicht gespeichert.
- Strenge HTTP-Header (Content Security Policy ohne fremde Quellen, `noindex`, kein Caching der Seiten), keine Tracker, keine externen Schriften oder Skripte.

## Hosting

Metanet.ch, Shared Hosting mit Plesk und PHP 8.5. Plesk holt bei jedem Push auf `main` den neuen Stand aus diesem Repository.

```
galerie/          Web-Ordner der Subdomain, enthält nur index.php
galerie-privat/   config.php (nicht in git), nightly.php, cache/
galerie-fotos/    Fotos, in Nextcloud als externer Speicher eingebunden
```

`galerie-privat/nightly.php` läuft stündlich. Es verkleinert grosse JPEGs und wandelt HEIC-Fotos von iPhones in JPEG um.

## Selbst einrichten

1. Die drei Ordner wie oben nebeneinander anlegen. Die Web-Root der Subdomain zeigt auf `galerie/`.
2. `galerie-privat/config.example.php` nach `config.php` kopieren und ausfüllen. Alle Einstellungen sind dort beschrieben.
3. Eine OAuth-Applikation in MiData mit dem Scope `with_roles` erstellen. Die dort registrierte Redirect-URI muss exakt dem Wert `redirect_uri` in `config.php` entsprechen. Ohne diese Einstellung verwendet die Galerie weiterhin `base_url` + `/index.php`. Zum Testen geht das auf `https://pbs.puzzle.ch`.

Benötigt die PHP-Erweiterungen `curl` und `imagick` oder `gd` (ohne `imagick` zusätzlich `exif`).

## Tests

Es gibt noch keine automatischen Tests. GitHub Actions prüft bei jedem Push die Syntax aller PHP-Dateien. Von Hand geprüft wurde unter anderem mit einem simulierten MiData:

- Ohne Login werden Seite, Bilder und Videos abgelehnt (401).
- Mitglieder kommen rein. Andere Gruppen und Konten ohne Rollen werden abgelehnt (403).
- Gefälschte Cookies, ein falscher `state` und Tricks mit Pfaden (`../`, versteckte Dateien, Links) führen ins Leere.
- In den verkleinerten Kopien sind keine GPS-Daten mehr.
- PDFs zeigen die erste Seite als Vorschau. Ohne PDF-Unterstützung bleibt die PDF-Kachel mit einem Fallback-Symbol sichtbar.
- Das Luzi IT-Team betreibt eine Test Instanz, welche auf die hitobito Test Instanz konfiguriert ist, um OAuth zu testen.

## Lizenz

[AGPL-3.0](LICENSE)

Kontakt: Luzi IT-Team, über die Issues dieses Repositorys.
