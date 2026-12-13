# The panel

One control panel, two streaming engines. The person using it never has to
know which engine is underneath.

## Why it is built this way

The panel is the part people actually use: playlists, uploads, schedule,
jingles, DJs, covers, players, widgets, settings. None of that cares which
server is sending the audio. Only two things do: reading live state, and
starting or stopping the service. Those two are isolated in `engine/`.

    panel/          pages, JSON API, shared library  (the UI)
    panel/lib/engine-bridge.php                     (the seam)
    engine/         Engine.php, ShoutcastAdapter, IcecastAdapter
    provision/      station creation, ports, units

The panel calls `upr_status()`, `upr_history()`, `upr_ctl()`, `upr_active()`
and `upr_admin()`. Those five functions ask the bridge which engine the
account's station runs, and the bridge answers with the same shape either way.
If the engine layer is missing or a station cannot be resolved, the bridge
returns null and the original SHOUTcast code runs unchanged. That is why an
existing WHMSonic radio kept working through the change.

## Install

    installers/install-panel.sh --check     # lint only
    installers/install-panel.sh             # install or refresh

The installer writes:

    /usr/local/upr/engine          engine layer
    /usr/local/upr/lib             panel library and bridge
    cPanel frontend .../uprpanel   account pages and JSON API
    WHM docroot /uprpanel          server-wide list
    /usr/local/sbin/dradio-ctl     service helper

`installers/patch-config.py` applies the bridge to a panel that predates it.
It is idempotent, backs up first, and aborts unless every anchor matches
exactly once.

## Engine capabilities

| Capability | SHOUTcast (WHMSonic) | Icecast |
|---|---|---|
| Live listeners, peak, max | yes | yes |
| Now playing / set title | yes | yes (metadata update) |
| Played history | yes | no (Icecast keeps no history) |
| Per-listener roster / kick one | no (server exposes none) | no |
| Kick all | yes | not implemented |
| Start / stop / restart | yes | yes |
| Log rotation, cache clear, IP ban | yes | no (server config instead) |

The panel reports an unsupported action as unsupported rather than pretending
it worked.

## Choosing an engine

`dr-provision provision <account> --engine icecast --public-url https://...`
creates an Icecast station. `--engine shoutcast` is refused on purpose: on a
cPanel server SHOUTcast stations are created by WHMSonic, and the SHOUTcast
DNAS cannot be redistributed with this panel. Icecast can, which is why it is
the engine the product ships.

## Verified

- `tools/verify-p3.php status <account> [--legacy]` prints live state through
  the engine layer, or through the old code with `--legacy`, so the two can be
  compared.
- `tools/verify-p3.php pages <account>` renders every page and fails on any PHP
  notice, warning or error, on a "no radio" page, or on a short page.
- Last run: 16 pages on utahpradio (SHOUTcast) and 16 on test1 (Icecast), zero
  failures. `--legacy` and engine output for utahpradio were identical.
