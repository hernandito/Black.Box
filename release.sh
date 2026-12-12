#!/usr/bin/env bash
#
# release.sh — cut a Community Applications release for Black Box.
#
# CA requires an MD5 on every downloaded <FILE>, and the MD5 must match the bytes
# raw.githubusercontent serves — i.e. the COMMITTED GIT BLOB (LF), not the Windows
# working copy (CRLF). This script recomputes each file's blob MD5, writes it into
# blackbox.plg, commits, tags the version, and pushes branch + tag together (a
# plain push does NOT send the tag, and the download URLs are pinned to the tag).
#
# Bump <!ENTITY version ...> and add a <CHANGES> entry in blackbox.plg FIRST,
# then run from Git Bash:   ./release.sh
#
set -euo pipefail
cd "$(dirname "$0")"

PLG="blackbox.plg"
# Each entry is a repo file. Use "installname=repopath" when the file is installed
# under a different name than its repo path (README.md on the Plugins page is built
# from plugins/<name>/README.md, but our GitHub landing README.md is a different,
# much larger file — so the short plugin-readme.md ships AS README.md).
FILES=(bb-lib.php BlackBox.php boot.php BlackBox.page BlackBox.css BlackBox.js event/stopping_svcs black-box-icon.png black-box-icon-dark.png README.md=plugin-readme.md)

VERSION="$(sed -n 's/.*<!ENTITY version *"\([^"]*\)".*/\1/p' "$PLG")"
[ -n "$VERSION" ] || { echo "ERROR: cannot read version from $PLG"; exit 1; }

if ! git remote get-url origin >/dev/null 2>&1; then
  echo "ERROR: no 'origin' remote. Create the GitHub repo, then:"
  echo "  git remote add origin https://github.com/hernandito/Black.Box.git"
  exit 1
fi

echo "Releasing Black Box $VERSION"

# Stage everything so 'git show :path' reflects exactly what will be committed.
git add -A

for entry in "${FILES[@]}"; do
  dest="${entry%%=*}"          # name as installed / referenced in the .plg
  src="${entry##*=}"           # path in the repo (== dest when no '=' present)
  # MD5 (CA requires it) and SHA256 (stronger; Unraid's plugin manager checks both).
  md5="$(git show ":$src" | md5sum | cut -d' ' -f1)"
  sha="$(git show ":$src" | sha256sum | cut -d' ' -f1)"
  pat="(<FILE Name=\"&cache;/${dest}\"><URL>&src;/${src}</URL>)<MD5>[a-fA-F0-9]*</MD5>(<SHA256>[a-fA-F0-9]*</SHA256>)?(</FILE>)"
  grep -qE "$pat" "$PLG" || { echo "ERROR: no <FILE> line for $dest in $PLG"; exit 1; }
  sed -i -E "s#${pat}#\1<MD5>${md5}</MD5><SHA256>${sha}</SHA256>\3#" "$PLG"
  printf "  %s  %s%s\n" "$md5" "$src" "$([ "$dest" != "$src" ] && echo " -> $dest")"
done

git add -A
if git diff --cached --quiet; then
  echo "No changes to commit; (re)tagging current HEAD as $VERSION."
else
  git commit -m "Release $VERSION"
fi
git tag -f "$VERSION"

echo "Pushing branch + tag $VERSION ..."
git push origin HEAD
git push -f origin "$VERSION"
echo "Released $VERSION. CA installs from: https://raw.githubusercontent.com/hernandito/Black.Box/main/blackbox.plg"
