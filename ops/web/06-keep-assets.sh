#!/bin/sh
# Keeps the built SPA files (/spa-assets/) of earlier releases in a volume. A CRM tab that was opened before an update
# still asks for them, for example the text editor of a screen that is already open; without the file that part stays
# empty while someone is typing. nginx looks here when the current build does not have the file.
# Files stay KEEP_ASSETS_DAYS days after the last start at which their release was replaced. A failure only means that
# older files are missing, so it never stops nginx from starting.
set -u
kept="${KEPT_ASSETS_DIR:-/srv/spa-releases}"
built="${BUILT_ASSETS_DIR:-/usr/share/nginx/html/spa-assets}"
days="${KEEP_ASSETS_DAYS:-14}"
list="$kept/current-release.txt"

keep_assets() {
  mkdir -p "$kept/spa-assets" || return 1
  # The release that ran until now was in use until now: its files count from today.
  if [ -f "$list" ]; then
    while IFS= read -r name; do touch -c "$kept/spa-assets/$name"; done < "$list"
  fi
  (cd "$built" && find . -type f | sed 's|^\./||') > "$list.part" || return 1
  while IFS= read -r name; do
    if [ -f "$kept/spa-assets/$name" ]; then
      touch "$kept/spa-assets/$name"
      continue
    fi
    mkdir -p "$(dirname "$kept/spa-assets/$name")" \
      && cp "$built/$name" "$kept/copy.part" \
      && mv "$kept/copy.part" "$kept/spa-assets/$name" || return 1
  done < "$list.part"
  mv "$list.part" "$list" || return 1
  find "$kept/spa-assets" -type f -mtime "+$days" -exec rm -f {} +
}

keep_assets || echo "06-keep-assets.sh: could not keep the SPA files of this release in $kept" >&2
exit 0
