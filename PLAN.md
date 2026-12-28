# Pfadi Galerie: plan and handoff

As of 28 December 2026. Repository: `Luzi-IT-Team/Luzi-Galerie` (private).

## Goal

A simple, self-hosted, read-only photo gallery for a Pfadi group. It replaces Chevereto.

- **Admins** upload and organise photos as folders in Nextcloud.
- **Members** log in with MiData and can only view. There is no upload or management in the gallery.
- **One access rule:** anyone with a role in one of the allowed MiData groups may view everything.

## Status

| Part | Status |
|---|---|
| Gallery (`galerie/index.php`) | Built, tested locally |
| Photo job (`galerie-privat/nightly.php`) | Built, tested locally with real HEIC and JPEG files |
| MiData login | Worked on galerie2 with the test instance. galerie.stluzi.ch is set to live MiData (db.scout.ch), waiting for client ID and secret |
| Installation on Metanet | galerie.stluzi.ch, deployed from git by Plesk. galerie2 is no longer deployed |
| Nextcloud external storage | Done (Local, `/home/httpd/vhosts/stluzi.ch/galerie-fotos`) |
| MiData OAuth app | Test app on pbs.puzzle.ch; live app not requested yet |

## Hosting limits

- Metanet.ch shared hosting with Plesk: PHP only. **No Docker and no Node.js.**
- PHP 8.2 to 8.5 available. Scheduled tasks and SSH (port 2121) are available according to Metanet's documentation.
- The default `php` on the command line may be an old version. Choose the version explicitly.
- `open_basedir` may have to include the photo folder and `galerie-privat`.

## Architecture

```
Admins  -> Nextcloud -> galerie-fotos/ (plain folder, outside every web folder)
                             |
                             |-- nightly.php compresses JPEG, converts HEIC (scheduled task)
                             |
Members -> MiData login -> index.php (reads only) -> smaller copies in galerie-privat/cache/
```

Layout on the server. The first two folders must sit next to each other, because `index.php` looks for `../galerie-privat/config.php`.

```
/home/httpd/vhosts/DOMAIN/
  galerie/            web folder of the subdomain, contains only index.php
  galerie-privat/     config.php, nightly.php, cache/ (created automatically)
  galerie-fotos/      photos, connected to Nextcloud as "Local" external storage
```

## Files

### `galerie/index.php`
The whole gallery in one file, with no framework, database or build step. German interface.

| Address | Purpose |
|---|---|
| `?d=path` | Show a folder |
| `?t=path&s=s` or `s=l` | Smaller copy, 480 or 2048 px |
| `?o=path` | Video or PDF, or original photo if `allow_originals` is on |
| `?login=1`, `?logout=1` | Log in, log out |
| `?code=...&state=...` | Return from MiData |

Folder order: `Cervelou` first, then the years newest first, then `Archiv`, then all other folders alphabetically (`FOLDERS_FIRST` and `FOLDERS_AFTER_YEARS` at the top of the file). A photo named `Titelbild` (any image type) is used as its folder's cover and is not listed with the photos, for example `Cervelou/Titelbild.jpg`, because that folder holds only PDFs.

The login button looks like the MiData button on cloud.stluzi.ch (Nextcloud app "hitobitologin"): colour `#521d3a`, white bold text, and the white PBS logo. The logo is inline SVG in `MIDATA_ICON`, because the content security policy (`img-src 'self'`) would block it as a `data:` image in the CSS.

Uses the PHP extension `curl`, plus `imagick` or `gd`. Without `imagick`, `exif` is needed to rotate photos correctly.

### `galerie-privat/config.php`
While a setting is missing or the photo folder is not found, the page shows a maintenance notice (503) with the contact address, and the problem in small text for admins.

Not in git. Copy `config.example.php` to `config.php` on the server and fill it in. All settings, with comments. `nightly.php` also accepts `nightly_wait` (seconds a file must be left alone, default 600), which is not listed in the file.

### `galerie-privat/nightly.php`
Needs `imagick`. HEIC also needs an ImageMagick build that can read it. The script prints whether the server supports it.

- `'nightly' => 'test'` only lists what would happen. `'on'` **replaces the originals for good**.
- Shrinks JPEGs whose longest side is over `max_side` (2560 px), with quality 85.
- Converts HEIC to JPEG and removes the HEIC file. It never overwrites a photo with the same name.
- Keeps the date taken. GPS data stays in the stored file.
- Stops after 15 minutes and continues at the next run. A lock prevents two runs at once.

## Deploy

- Live: `galerie.stluzi.ch` (moved from the test subdomain `galerie2.stluzi.ch` on 28 December 2026).
- Plesk "Bereitstellen über Git" pulls this repo into `/galerie.stluzi.ch`. The subdomain's web root is `/galerie.stluzi.ch/galerie`, so `galerie-privat/` sits next to it and can't be reached from the web.
- Photos: `/galerie-fotos` at the top level of the webspace, next to `cloud.stluzi.ch` (Nextcloud).
- GitHub Actions runs `php -l` on every push. It does not stop the Plesk deploy.
- A GitHub webhook tells Plesk to pull on every push to `main`.
- Server: PHP 8.5, imagick with HEIC support, no `open_basedir`.
- Scheduled task in Plesk: `galerie-privat/nightly.php` hourly with PHP 8.5, mode `'on'`.
- Nextcloud needs `'files_external_allow_create_new_local' => true` for the "Local" storage.

## Decisions to keep

- **Photos stay outside every web folder.** They are served only through `index.php`, after the login check.
- **No MiData data is stored.** The signed login cookie holds only an expiry time: no name, email or token.
- **Membership is checked at login only.** A login lasts `login_hours` (12), so a removed member can keep access for up to that long.
- **The cookie key comes from the client secret and the group list.** Changing either logs everyone out.
- **Every failure means no access**, for example when MiData doesn't answer.
- **Visitors get smaller copies without metadata**, so no GPS position. These are photos of children.
- **Hidden files, linked files and paths outside the photo folder** are never shown.
- **At most two smaller copies are created at once**, to protect the shared hosting.
- **The photo job writes and checks a new file before replacing the old one.**
- **Compressed JPEGs get a new modification time on purpose**, so that Nextcloud notices the changed size.

## MiData (hitobito)

- Test: `https://pbs.puzzle.ch`. Live: `https://db.scout.ch`.
- Endpoints used: `/oauth/authorize`, `/oauth/token`, `/oauth/profile` (with the header `X-Scope: with_roles`).
- Scope: `with_roles`. Authorization code flow with PKCE (S256).
- Redirect address: `https://GALLERY-ADDRESS/index.php`. It must match exactly.
- The profile contains `roles: [{group_id, group_name, role_name, role_class, permissions}]`.
- **Subgroups are not included automatically.** Someone in a Meute usually has the Meute's `group_id`, not the Abteilung's, so every subgroup must be listed. The page shown to a blocked person lists their group IDs.
- Anyone can create an app on the test instance. The live app is requested through a PBS form, which asks about data protection, expected use, hosting and testing.
- Documentation: https://github.com/hitobito/hitobito/blob/master/doc/developer/people/oauth.md

## Next steps

1. [x] Confirm that Nextcloud runs in the same Metanet webspace as the gallery (`cloud.stluzi.ch`).
2. [x] Create the subdomain with HTTPS and PHP 8.2 or newer. Turn on `imagick`.
3. [x] Set up the Plesk Git deploy, create `galerie-fotos/` and `galerie-privat/config.php`.
4. [x] In Nextcloud, turn on "External storage support" and add `galerie-fotos` as "Local", for the admin group only.
5. [x] Create a MiData app on the test instance and fill in `config.php`.
6. [ ] Test with one allowed and one other account. Check that `config.php` and the photos can't be opened directly by address.
7. [x] Run `nightly.php` in test mode and check the HEIC line in its output.
8. [x] Set up the scheduled task (suggestion: hourly) and set `nightly` to `'on'`.
9. [ ] Request the live MiData app, then change `midata_url`, `client_id`, `client_secret` and `allowed_groups`.
10. [x] Move the photos over from Chevereto (altgalerie.stluzi.ch). Done on 28 December 2026: 4953 photos copied, see "Photo move" below. Old image links will stop working once Chevereto is switched off.

## Photo move from Chevereto

One-time scripts in `galerie-privat/`, run over SSH with `/opt/plesk/php/8.3/bin/php` (the SSH shell is chrooted, the webspace root is `/`).

- `migrate-survey.php` reads the Chevereto database (login from its own `app/settings.php` or `app/env.php`) and writes `migrate/albums.csv` and `migrate/unassigned.csv` with a suggested year per album: the year in the album name, else the most common year taken (EXIF).
- The decided mapping is in git: `migrate-albums.csv` (columns `year` and `folder`) and `migrate-unassigned.csv` (photos in no album, by upload year and year taken).
- `migrate-copy.php` copies into `<year>/<album>/`, test mode unless called with `run`. It never overwrites, and remembers copied photos in `migrate/copied.csv`.
- Decisions: the year in the album name wins over the camera date. Underscores became spaces. Photos in no album go to `<year>/Ohne Album`. Undatable things go to `Archiv/` (`1970er`, `Beach Volleyball Turnier`, `Ohne Album`). The 70th anniversary was in 2014.
- Chevereto titles and descriptions of photos were not carried over.
- The old gallery was only read and is unchanged.

## Open questions

- Which MiData group IDs may view? One Abteilung, or a region or Kantonalverband? For many groups, looking up subgroups automatically would be worth building.
- Do other websites embed images from the old Chevereto?
- Does the photo consent cover everyone in the listed groups?
- Should originals be kept somewhere before compression is turned on?

## Known limits

- No tags, albums or search. Folders do the organising.
- Videos are sent unchanged and can contain a GPS position.
- PDFs are listed with an icon, opened in a new tab, and sent unchanged (with their metadata). No preview image.
- When a photo is deleted, its small copies can stay in `galerie-privat/cache/` for months. They can't be reached in the gallery. Empty the folder if someone asks for a photo to be removed.
- Nextcloud may show old file sizes until someone opens the folder. `occ files:scan` updates them.
- Folder covers are looked up on every page view, which may become slow with very many folders. Not measured.
- Colours use the CSS function `light-dark()`, so old browsers show the page without them.

## Tests so far

There are no automated tests in the project yet. These cases were checked by hand with a simulated MiData, and are a good basis for a test suite:

- Without a login: page, image and video are refused (401).
- Member gets in. Other group and no roles are refused (403). Group 12345 does not match 1234.
- Forged cookie, wrong `state` and the temporary login cookie used as a login are refused.
- Path tricks (`../`, null byte, hidden files, linked files) give 404.
- Broken images give 415. Text files and originals give 404.
- Rotation is correct, and GPS data is gone from smaller copies, with both `imagick` and `gd`.
- Video requests for part of a file work (206).
- Photo job: test mode changes nothing, fresh files are skipped, a second run does nothing, broken files are reported, name clashes are safe, date and rotation are kept.

A simulated MiData needs only `/oauth/authorize`, `/oauth/token` (checking the PKCE code and accepting each code once) and `/oauth/profile`.

## Options already ruled out

| Option | Reason |
|---|---|
| Chevereto 5 | No general OAuth provider or group mapping found |
| PiGallery2 with oauth2-proxy | Needs Docker or Node.js |
| Piwigo with its OpenID Connect plugin | Expects groups as plain text, but MiData sends role objects. More than is needed here |
| Phoca Gallery (Joomla) | Tried, not good |
| Lychee | Ignores groups at login |

## Notes for Claude Code

- Keep it small: plain PHP without dependencies, unless there is a strong reason.
- Never commit a filled-in `config.php`. It contains the client secret. Commit an example file and ignore the real one.
- Don't run `nightly.php` in mode `'on'` against real photos without a copy.
- Keep the gallery read-only. It must never write to the photo folder.
- Interface texts are in German with Swiss spelling (ss, not ß).
