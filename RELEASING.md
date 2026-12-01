# Releasing Black Box

How to cut a release that Community Applications (CA) and the unRAID **Plugins →
Check for Updates** flow will accept. **Always release with `./release.sh`.** A
hand-edit + plain `git push` *looks* fine but silently breaks the update on every
user's box — see [Why not just edit + push](#why-not-just-edit--push) below.

## The one workflow

From **Git Bash** (not PowerShell — `release.sh` is a bash script):

1. Make your code changes (`*.php`, `*.js`, `*.css`, `event/…`, icons).
2. In `blackbox.plg`, **bump the version** and **add a `<CHANGES>` entry**:
   ```xml
   <!ENTITY version "2026.12.07">
   ```
   ```xml
   <CHANGES>
   ###2026.12.07
   - What changed, in plain language.
   ...
   ```
3. Run:
   ```bash
   ./release.sh
   ```

That's it. `release.sh` recomputes each file's MD5, writes them into the plg,
commits, tags the version, and pushes **branch + tag together**. On Tower:
**Plugins → Check for Updates → Update**.

## Versioning

The version is a **date string** and unRAID compares it as a string to decide
"is there a newer one?". So:

- Use `YYYY.MM.DD` (e.g. `2026.12.07`).
- **Two releases on the same day** need a suffix so the second reads as newer:
  `2026.12.07` → `2026.12.07.1` → `2026.12.07.2` (or `2026.12.07a`). Without it,
  unRAID won't offer the second build as an update.

## Why not just edit + push

Editing `blackbox.plg` by hand and doing a plain `git push` breaks updates in two
ways, and nothing warns you — it fails on the *user's* machine at install time:

1. **The tag must be pushed.** Each `<FILE>` download URL is pinned to the version
   **tag**:
   ```
   <!ENTITY src "https://raw.githubusercontent.com/hernandito/Black.Box/&version;">
   ```
   A plain `git push` sends the branch but **not** the tag, so every file URL
   `…/<version>/…` returns 404 and the update fails. `release.sh` runs
   `git push -f origin "$VERSION"` to push the tag too.

   > The *update check* uses `pluginURL` → `…/main/blackbox.plg` (always latest),
   > but the *file downloads* use the tag. You need both the branch and the tag
   > pushed. `release.sh` does both.

2. **MD5 must be the git blob (LF), not the working copy (CRLF).** CA requires an
   `<MD5>` on every `<FILE>` and checks it against exactly the bytes
   raw.githubusercontent serves. `.gitattributes` normalizes text files to **LF**
   in the committed blob, while your Windows working copy is **CRLF** — so an MD5
   you compute on the saved file won't match. `release.sh` hashes the staged blob:
   ```bash
   git show ":$f" | md5sum        # LF blob — matches what GitHub serves
   ```
   (PNG icons are binary, so working-copy and blob MD5 are identical either way.)

If you ever need a one-off MD5 by hand, it's `git show <tag>:<path> | md5sum` —
never `md5sum <path>` on the Windows file.

## What a release touches (and what it preserves)

- The install INLINE does `rm -rf "$PLUGDIR"` then copies the fresh version from
  the flash cache (`/boot/config/plugins/blackbox/<version>/`), so each update is a
  clean copy.
- **User settings are preserved**: `config.json` and `creds` live in
  `/boot/config/plugins/blackbox/` directly (not the versioned subfolder), so the
  saved off-box connection survives updates.
- Old per-version cache folders are pruned by the INLINE script, so the flash
  drive doesn't accumulate every past build.

## CA listing vs. install-by-URL

- **Install by URL works today and updates normally**: Plugins → Install Plugin →
  `https://raw.githubusercontent.com/hernandito/Black.Box/main/blackbox.plg`.
  CA and the native Plugins page both read `pluginURL`, so both show the Update
  prompt once a newer version is pushed.
- **Appearing in CA's Apps search** is a separate, one-time submission to the
  Community Applications moderated feed — it does not change the release workflow
  above. (`docker-templates/BlackBox.xml` is a CA `<Plugin>` template for a
  personal templates repo; it is not the CA-search submission.)

## Pre-flight checklist

- [ ] Version bumped (and suffixed if it's a same-day re-release)
- [ ] `<CHANGES>` entry added
- [ ] Ran `./release.sh` from Git Bash (not PowerShell)
- [ ] It printed an MD5 for every file and `Released <version>`
- [ ] Tower: Plugins → Check for Updates shows the new version and updates cleanly
