#!/bin/bash
# Install the Disruptarian Radio panel on this server.
#
#   installers/install-panel.sh            install / refresh
#   installers/install-panel.sh --check    lint only, change nothing
#
# Installs the engine layer, the shared panel library, the cPanel plugin pages
# and the WHM companion. Safe to re-run: it only copies files and re-lints.
set -euo pipefail

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LIB=/usr/local/upr/lib
ENG=/usr/local/upr/engine
PLUGIN=/usr/local/cpanel/base/frontend/jupiter/uprpanel
WHM=/usr/local/cpanel/whostmgr/docroot/uprpanel
HELPER=/usr/local/sbin/dradio-ctl
PHP="${PHP:-/opt/cpanel/ea-php84/root/usr/bin/php}"
[ -x "$PHP" ] || PHP="$(command -v php)"

CHECK=0
[ "${1:-}" = "--check" ] && CHECK=1

lint() {
  local f
  for f in "$@"; do
    [ -f "$f" ] || continue
    "$PHP" -l "$f" >/dev/null || { echo "LINT FAIL $f"; exit 1; }
  done
}

echo "source: $SRC"

# ---------------------------------------------------------------- lint first
lint "$SRC"/engine/*.php "$SRC"/panel/lib/*.php "$SRC"/panel/pages/*.php "$SRC"/panel/api/*.php
[ "$CHECK" -eq 1 ] && { echo "lint ok, nothing changed"; exit 0; }

[ "$(id -u)" -eq 0 ] || { echo "run as root"; exit 1; }

install -d -m 0755 "$LIB" "$ENG" "$PLUGIN/api" "$PLUGIN/assets" "$WHM"

# ---------------------------------------------------------------- engine layer
install -m 0644 "$SRC"/engine/Engine.php "$SRC"/engine/ShoutcastAdapter.php \
                "$SRC"/engine/IcecastAdapter.php "$ENG"/

# ---------------------------------------------------------------- panel library
install -m 0644 "$SRC"/panel/lib/*.php "$LIB"/

# ---------------------------------------------------------------- cPanel pages
install -m 0644 "$SRC"/panel/pages/*.php "$PLUGIN"/
install -m 0644 "$SRC"/panel/api/*.php "$PLUGIN"/api/
if compgen -G "$SRC/panel/assets/*" >/dev/null; then
  install -m 0644 "$SRC"/panel/assets/* "$PLUGIN"/assets/
fi
[ -f "$SRC/panel/uprpanel.png" ] && install -m 0644 "$SRC/panel/uprpanel.png" "$PLUGIN"/

# ---------------------------------------------------------------- WHM companion
if compgen -G "$SRC/panel/whm/*.php" >/dev/null; then
  install -m 0644 "$SRC"/panel/whm/*.php "$WHM"/
fi

# ---------------------------------------------------------------- service helper
for h in dradio-ctl dradio-create dradio-remove; do
  [ -f "$SRC/provision/bin/$h" ] && install -m 0755 "$SRC/provision/bin/$h" "/usr/local/sbin/$h"
done

# Self-service policy: never overwrite a policy the host already set.
install -d -m 0755 /etc/dradio
if [ -f "$SRC/provision/selfservice.json" ] && [ ! -f /etc/dradio/selfservice.json ]; then
  install -m 0644 "$SRC/provision/selfservice.json" /etc/dradio/selfservice.json
  echo "  policy  : /etc/dradio/selfservice.json (default, enabled)"
fi
if [ -f "$SRC/provision/sudoers/dradio-panel" ]; then
  install -m 0440 "$SRC/provision/sudoers/dradio-panel" /etc/sudoers.d/dradio-panel
  visudo -c -f /etc/sudoers.d/dradio-panel >/dev/null || { echo "SUDOERS FAIL"; exit 1; }
fi

# ---------------------------------------------------------------- verify
lint "$ENG"/*.php "$LIB"/*.php "$PLUGIN"/*.php "$PLUGIN"/api/*.php
echo "installed"
echo "  engine  : $ENG"
echo "  library : $LIB"
echo "  cPanel  : $PLUGIN"
echo "  WHM     : $WHM"
echo "  helper  : $HELPER"
