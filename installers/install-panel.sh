#!/bin/bash
# Install the Disruptarian Radio Panel (DPR) on this server.
#
#   installers/install-panel.sh            install / refresh
#   installers/install-panel.sh --check    lint only, change nothing
#
# Installs the engine layer, the shared panel library, the listener module,
# the cPanel plugin pages, the WHM companion and the cPanel plugin entry.
# Safe to re-run: it only copies files and re-lints.
set -euo pipefail

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PREFIX=/usr/local/dpr
LIB=$PREFIX/lib
ENG=$PREFIX/engine
LISTENERS=$PREFIX/listeners
PLUGIN=/usr/local/cpanel/base/frontend/jupiter/dprpanel
DYNAMICUI=/usr/local/cpanel/base/frontend/jupiter/dynamicui
WHM=/usr/local/cpanel/whostmgr/docroot/dprpanel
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
lint "$SRC"/engine/*.php "$SRC"/panel/lib/*.php "$SRC"/panel/pages/*.php \
     "$SRC"/panel/api/*.php "$SRC"/listeners/*.php
[ "$CHECK" -eq 1 ] && { echo "lint ok, nothing changed"; exit 0; }

[ "$(id -u)" -eq 0 ] || { echo "run as root"; exit 1; }

install -d -m 0755 "$LIB" "$ENG" "$LISTENERS" "$PLUGIN/api" "$PLUGIN/assets" "$WHM"

# ---------------------------------------------------------------- engine layer
install -m 0644 "$SRC"/engine/Engine.php "$SRC"/engine/ShoutcastAdapter.php \
                "$SRC"/engine/IcecastAdapter.php "$ENG"/

# ---------------------------------------------------------------- panel library
install -m 0644 "$SRC"/panel/lib/*.php "$LIB"/

# ---------------------------------------------------------------- listener module
install -m 0644 "$SRC"/listeners/Listeners.php "$SRC"/listeners/api.php "$LISTENERS"/

# ---------------------------------------------------------------- cPanel pages
install -m 0644 "$SRC"/panel/pages/*.php "$PLUGIN"/
install -m 0644 "$SRC"/panel/api/*.php "$PLUGIN"/api/
if compgen -G "$SRC/panel/assets/*" >/dev/null; then
  cp -a "$SRC"/panel/assets/. "$PLUGIN"/assets/
fi
[ -f "$SRC/panel/dprpanel.png" ] && install -m 0644 "$SRC/panel/dprpanel.png" "$PLUGIN"/

# ---------------------------------------------------------------- WHM companion
if compgen -G "$SRC/panel/whm/*.php" >/dev/null; then
  install -m 0644 "$SRC"/panel/whm/*.php "$WHM"/
  ln -sfn "$PLUGIN/assets" "$WHM/assets"
fi

# ---------------------------------------------------------------- service helper
for h in dradio-ctl dradio-create dradio-remove dradio-tts-discover; do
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

# ---------------------------------------------------------------- cPanel entry
# dynamicui reads these conf files directly, so the icon appears without a
# plugin rebuild. itemorder keeps it beside the other software icons.
if [ -d "$DYNAMICUI" ]; then
  cat > "$DYNAMICUI/dynamicui_dprpanel.conf" <<'CONF'
description=>Disruptarian Radio Panel,file=>dprpanel,group=>software,height=>48,imgtype=>icon,itemdesc=>Disruptarian Radio Panel,itemorder=>97,subtype=>img,type=>image,url=>dprpanel/index.php,width=>48
CONF
  chmod 0644 "$DYNAMICUI/dynamicui_dprpanel.conf"
  echo "  cpanel  : $DYNAMICUI/dynamicui_dprpanel.conf"
fi

# ---------------------------------------------------------------- verify
lint "$ENG"/*.php "$LIB"/*.php "$LISTENERS"/*.php "$PLUGIN"/*.php "$PLUGIN"/api/*.php
[ -x /usr/local/sbin/dradio-tts-discover ] && /usr/local/sbin/dradio-tts-discover || echo "  voice   : no TTS service found (page will say so)"
echo "installed"
echo "  engine   : $ENG"
echo "  library  : $LIB"
echo "  listeners: $LISTENERS"
echo "  cPanel   : $PLUGIN"
echo "  WHM      : $WHM"
echo "  helper   : $HELPER"
