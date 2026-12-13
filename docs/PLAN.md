# Disruptarian Radio — Product Plan

Self-branded, redistributable radio panel built around Icecast.
Reuses the working SHOUTcast panel already on server4 instead of starting over.

Status: draft v1, 2026-12-13 SGT
Owner: Ryan (Disruptarian / Veracity Integrity LLC)
Author: Hephaestus

---

## 1. The answer to the question

Yes, it is worth building the Icecast product, but not as a rewrite.

What is already on server4 is a working panel with 17 pages, a JSON API,
a root helper and a WHM companion, tested against a live station. Roughly
80 percent of it is station logic that does not care which streaming engine
is underneath: playlists, uploads, scheduling, jingles, DJs, cover art,
players, widgets, settings. Only the status/control layer is SHOUTcast-specific.

So the build is: put an engine adapter between the panel and the stream server,
add an Icecast adapter behind it, then add per-station Icecast provisioning,
then a standalone mode and branding. The existing panel keeps running the whole
time, and utahpirateradio only moves when we choose to move it.

This also solves the redistribution problem cleanly. WHMSonic is commercial,
ionCube-encoded software. We can never bundle it, decompile it or ship it.
Icecast and Liquidsoap are open source and can be redistributed. A product that
runs on Icecast has no WHMSonic dependency at all in standalone mode, and in
cPanel mode it only coexists with it.

---

## 2. What exists today (baseline, all tested)

| Piece | Path |
|---|---|
| Shared library | /usr/local/upr/lib/{config,layout}.php |
| cPanel plugin, 17 pages | /usr/local/cpanel/base/frontend/jupiter/uprpanel/ |
| JSON API, 31 actions | .../uprpanel/api/panel.php |
| WHM companion | /usr/local/cpanel/whostmgr/docroot/uprpanel/ |
| Root service helper | /usr/local/sbin/upr-ctl + /etc/sudoers.d/upr-panel |
| Registration | dynamicui/dynamicui_uprpanel.conf, icon uprpanel.png |
| Engine today | SHOUTcast DNAS, 127.0.0.1:9300, sc_serv + sc_trans |

Server facts checked 2026-12-13:
- PHP 8.4.27 with curl, json, mysqli, pdo_mysql
- EPEL 9 is enabled; Icecast is not installed
- Liquidsoap is not in EPEL
- ffmpeg and git present; lame and nginx absent
- Port 8000 already in use; 8001-8999 free
- 687 GB free on /
- allow_url_fopen is Off, so all HTTP goes through cURL (already fixed)

---

## 3. Product shape

One codebase, two deployment modes, one brand layer.

**Mode A, cPanel/WHM add-on.** Installs alongside WHMSonic on a cPanel server.
Every account gets the icon. Accounts with a station get the full panel; accounts
without one get a clean create-station page. WHM gets a server-wide list of every
station. This is the mode that runs on server4.

**Mode B, standalone.** The same panel, its own login, its own database, its own
installer. Runs on a plain VPS or in Docker, no cPanel needed. This is the mode
that gets redistributed under the Disruptarian brand.

Both modes share: the engine adapter, the station registry, the config generator,
the panel pages, the theme.

---

## 4. Architecture

### 4.1 Layers

1. **Engine adapter** (PHP interface, one class per engine)
   `status()`, `mounts()`, `listeners()`, `kick()`, `setTitle()`, `start()`,
   `stop()`, `restart()`, `health()`.
   Implementations: `ShoutcastAdapter`, `IcecastAdapter`.
   The panel asks the adapter, never the engine.

2. **Control plane**
   Root-owned helper `/usr/local/dradio/bin/dradio-ctl`, driven by sudoers rules
   scoped per station, refusing any station but its own. This is the current
   `upr-ctl` generalized: it takes a station name, resolves its engine from the
   registry, and dispatches.

3. **Station registry**
   One JSON record per station: account, engine, port, mount, paths, bitrate,
   format, autodj mode, listener cap, brand. Single source of truth for the
   panel, the helper and the installers.

4. **Provisioning**
   `dradio-provision` creates a station end to end: allocates a port, writes
   config, creates directories and ownership, installs and starts the systemd
   units, registers the station, and verifies it is serving audio.

5. **AutoDJ**
   Liquidsoap per station. Generates `liquidsoap.liq` from the same playlist and
   schedule data the panel already stores. Handles playlist rotation, jingle
   insertion, scheduled blocks, and live DJ takeover through a harbor input with
   automatic fallback back to AutoDJ.

6. **Panel**
   PHP 8.4, no framework, the existing 17 pages plus adapter wiring. Theme comes
   from a brand file, not hardcoded colors.

7. **Auth**
   cPanel mode: `REMOTE_USER`, as today. Standalone mode: own user table with
   `password_hash`, sessions, CSRF tokens, login rate limiting, and an admin/operator
   role split.

### 4.2 Tenancy

One Icecast process per station, not one shared Icecast with many mounts.

Reason: per-station isolation, per-station restart without touching anyone else,
per-station logs and listener caps, and no risk of one account's misconfiguration
exposing another's admin interface. It mirrors how WHMSonic already runs SHOUTcast
here, so the mental model carries over.

- systemd template unit: `dradio@<station>.service` (Icecast)
- systemd template unit: `dradio-autodj@<station>.service` (Liquidsoap)
- config: `/etc/dradio/stations/<station>/`
- state: `/var/lib/dradio/<station>/{playlists,jingles,covers,logs}`
- secrets: `/etc/dradio/stations/<station>/secrets.env`, mode 0600, owner of the station

### 4.3 Ports

Range 8001-8999. Allocator checks the registry and `ss` before assigning, and
holds the reservation in the registry so two provisions cannot race.
Each station gets a base port for the stream and base+1 for the live DJ harbor.
8000 is currently occupied and excluded.

### 4.4 Icecast version

Two candidates:
- **EPEL 2.4.4**: one command to install, distro-maintained, admin API returns XML only.
- **2.5.4 static build**: JSON admin API, better listener stats, but we carry the binary.

Recommendation: build against the admin API through our adapter so both work, ship
2.5.4 for standalone (JSON, cleaner) and accept 2.4.4 where EPEL is the constraint.
The adapter parses JSON when available and falls back to XML.

---

## 5. What carries over unchanged

These pages and their API actions are engine-independent and move as-is:
playlists, files, uploads, jingles, schedule, intervals, covers, djs, widgets,
liveembeds, settings, stats history.

These four touch the engine and get the adapter:
dashboard, live, manage, tools.

---

## 6. Phases

**P0 — done.** SHOUTcast panel, server-wide, WHMSonic companion, tested.

**P1 — Engine abstraction. DONE** (commit 1fa6549). Define the adapter interface, move every direct
SHOUTcast call in the panel behind it, add `ShoutcastAdapter`. Panel behavior
must be byte-identical after the change. No Icecast yet.

**P2 — Icecast adapter and provisioning. DONE** (commits 248b461, 1fa6549, 1334274, 18c5af4). Install Icecast, write the config
generator, the port allocator, the systemd template units, station create/delete,
start/stop/restart, listener list and kick, per-mount source passwords, listener
caps. Verify with a test station playing a static file.


### Status against the phases (updated 2026-12-13)

| Plan phase | State |
|---|---|
| P0 SHOUTcast panel | done |
| P1 engine abstraction | done |
| P2 Icecast adapter and provisioning | done, including account-owned stations and self-service creation for every cPanel account |
| P3 Liquidsoap AutoDJ | done: playlists, scheduled blocks, jingles on a weight, crossfade, live DJ harbor with automatic hand-over and return, generated per station |
| P4 standalone mode | not started |
| P5 branding and redistribution | not started (brand file designed, not built) |
| P6 migrate utahpirateradio | not started |
| P9 public API and played log | not started |
| P10 playlist engine and source chain | not started |
| P11 schedule week grid | not started |
| P12 station operations | not started |

P2 was delivered as five commits rather than one: the stack and provisioner,
the engine bridge for the panel, account-owned stations, and the engine chooser
with guarded self-service creation. What is still missing before an Icecast
station is a real station rather than a working stream is the AutoDJ.

**P3 — Liquidsoap AutoDJ.** Install Liquidsoap (decision below), write the `.liq`
generator, map playlists and schedule blocks onto it, jingles, live DJ harbor with
fallback, and title updates flowing back into Icecast metadata.

**Voice Pro (P3.5) — DONE.** A page that turns a written script into a station
clip through any OpenAI-compatible speech service, with the local Kokoro
container found automatically, clips saved in the account jingles folder and
played back through an authenticated endpoint. `tools/verify-voice.php` proves
the whole path.

**Test suite.** Every phase keeps its own harness, all run as root on the server:
`tools/verify-p3.php pages <acct>` (page sweep per engine),
`tools/verify-p5.php` (engine chooser and self-service),
`tools/verify-voice.php` (Voice Pro end to end),
`tools/verify-p8.php --live` (live DJ harbor, including a real source pushing
through it and the AutoDJ returning), `tools/test-p5-api.php` (station API).

**P4 — Standalone mode.** Own auth, first-run wizard, installer script for EL9 and
Debian/Ubuntu, Docker image, systemd units, backup and restore, upgrade path.

**P5 — Branding and redistribution.** Brand file, theme pack, white-label, product
name and logo, docs, release packaging (tar.gz plus RPM), license, version endpoint.

**P6 — Migrate utahpirateradio.** Run Icecast on a parallel port beside SHOUTcast,
run both against the same library, compare, cut over the DNS or the relay rule,
keep SHOUTcast warm for two weeks, then retire it if all is well.

---

## 7. Branding

Brand lives in one file, `/etc/dradio/brand.json`:
product name, short name, logo path, icon path, primary and accent colors, support
URL, footer text, whether the "Powered by" line shows.

Default brand: Disruptarian Radio, from disruptarian.com.
Any host can drop in its own brand file and the panel is white-labeled with no code
changes. That is what makes it resellable.

Panel CSS already uses variables for the main surfaces; the brand layer extends that
to the logo, the page title and the accent color.

---

## 8. Licensing and redistribution

- **Our code**: Ryan's call. Options are MIT (max adoption), source-available
  (free to use, no resale), or proprietary with per-server licensing. The panel
  being separate from the engine means any of the three work.
- **Icecast**: GPLv2. Distributing it means offering the source. Ship it as its own
  package, unmodified, and the obligation is satisfied.
- **Liquidsoap**: GPLv2+. Same treatment.
- **WHMSonic**: commercial and encoded. Never bundled, never decompiled, never
  shipped. In cPanel mode the add-on simply coexists with it.
- **LAME/ffmpeg**: ffmpeg is already on the box; check the build's license flags
  before shipping anything that links it.

---

## 9. Risks

| Risk | Impact | Mitigation |
|---|---|---|
| Liquidsoap not in EPEL | Blocks P3 | Static build or opam, or run it in a small container; decide at P3 |
| Icecast 2.4 admin API is XML only | Extra parser work | Adapter handles JSON and XML |
| Port 8000 in use | Allocator conflict | Start range at 8001, check registry and ss |
| Firewall not open for stream ports | Listeners cannot connect | Add ports to CSF/WHM firewall as part of provisioning |
| Unlimited listeners per mount | Bandwidth blowout | Per-station listener cap enforced in Icecast config |
| cPanel EA4 PHP 8.4 only | Panel must stay 8.4-clean | Already the case; lint gate on every file |
| cPanel auto-updates overwrite plugin files | Panel disappears | Installer keeps source in /usr/local/dradio and re-links; a post-update hook re-checks |
| Two engines in production during migration | Confusion about which is live | Registry says which engine is active per station; panel shows it |

---

## 10. Decisions needed from Ryan

1. **License** for the redistributable panel: MIT, source-available, or proprietary.
2. **Product name**: confirm "Disruptarian Radio" as the product, with the panel
   branded "Disruptarian Radio Panel".
3. **Icecast version** for the shipped product: EPEL 2.4.4 (easy install) or
   2.5.4 static (JSON API).
4. **Standalone scope**: panel only, or panel plus billing and per-customer accounts.

None of these block P1, which is pure refactor of what exists.

---

## 11. Next concrete step

P9: pin the per-station Now Playing JSON contract, serve it from both engines
through the engine bridge, and move every widget, embed and the listener map onto
it. Then the played log from the engine log, then the three CLI commands.

---

## 12. QC log

### QC round 1 — listener module, reviewed at 9d9eb68 (abb9334)

Thoth raised five areas. Four were already closed by P6 (5f84723), which had
fixed the listener module before this review landed; the review was pinned to a
commit three behind HEAD. Disposition, checked against the working tree:

| Finding | Status |
|---|---|
| `dpr_listener_geo()` returns its input address | Already closed in P6 |
| Empty `<UID>` collapses unique count | Already closed in P6 (both parsers) |
| Six `mmdblookup` forks per listener | Already closed in P6 (one call, plus a 6 h cache) |
| Streams fallback parses a 200 error page as a roster | Already closed in P6 (status line checked) |
| `config` / `base_dir` trusted from a record on disk | Already closed in P6 (prefix checks) |
| Blank parsed admin password overwrites a stored one | Already closed in P6 |
| Self-closing `<listener ... />` silently dropped | Already closed in P6 |
| State read-modify-write not locked | Already closed in P6 (flock) |
| Corrupt state resets the measurement window silently | Already closed in P6 (copy kept, logged) |
| Tiny city names a person | **Open — fixed in abb9334** |

The one open item: GeoLite2-City has no population field, so a city cannot be
sized from the database. Listener count is the only available signal, so a city
with exactly one listener across the roster now degrades to its region at
0-decimal coordinates (about 110 km). Shared places are left untouched.

Process note for future rounds: review the commit named as HEAD, and state which
commit was read. A stale-commit review costs a full round trip.

## 13. Adoption backlog from the upstream survey

2026-12-13. Thoth surveyed ten projects (AzuraCast, LibreTime, Airtime, Rivendell,
OpenBroadcaster, Liquidsoap, Icecast, SHOUTcast DNAS, WHMSonic, SonicPanel).
Report: `DPR-RESEARCH.md`. Headline: nothing is reusable. Every project worth
reading is copyleft (AGPL-3 or GPL-2); every proprietary one ships no source.
The only things taken are two wire formats, Icecast `status-json.xsl` and DNAS
`viewxml`, which are data contracts, not code. This backlog is therefore a list
of ideas, and every line below is written from scratch in plain PHP.

### 13.1 Disposition of the twelve recommendations

| # | Recommendation | Source | Disposition |
|---|---|---|---|
| 1 | Stable public Now Playing JSON per station | AzuraCast | **Adopt - P9** |
| 2 | Schedule as a week grid | LibreTime | **Adopt - P11** |
| 3 | Rule-built playlists (Smart Blocks) | LibreTime | **Adopt - P10** |
| 4 | Per-station Remotes (relay another station) | AzuraCast | **Adopt, narrow - P12** |
| 5 | Played log with pre/post diff | Rivendell | **Adopt - P9** |
| 6 | Scheduled override / emergency pre-empt | OpenBroadcaster | **Adopt - P10** |
| 7 | Source priority chain visible in the UI | Liquidsoap | **Adopt - P10** |
| 8 | Canonical widget reading status-json.xsl + listclients | Icecast | **Already done** |
| 9 | DNAS roster from viewxml page 3, prefer XFF | SHOUTcast DNAS | **Already done** |
| 10 | CLI parity with the UI | AzuraCast | **Partly done - extend in P9** |
| 11 | Download-on-demand station backup archive | AzuraCast | **Adopt - P12** |
| 12 | Inline media metadata editing | AzuraCast | **Adopt, lowest - P12** |

Items 8 and 9 are already how the panel works: every widget reads the Icecast
mount and the DNAS roster, and the DNAS reader takes the real client address
from `XFF` because the `.htaccess` relay makes `HOSTNAME` always 127.0.0.1.
Item 10 is half there (`dr-provision`, `dradio-ctl`, `dr-test-source`), missing
the backup, rebuild and stats-rollup commands.

### 13.2 New phases

**P9 - Public API and the played log.** One documented JSON contract per station
at `/api/now-playing.php?station=<acct>`, served for both engines through the
existing bridge, with a pinned field set: `station`, `mount`, `title`, `artist`,
`listeners`, `peak`, `bitrate`, `format`, `on_air`, `source` (`live` or
`autodj`), `server_time`, `history[]`. Every widget, embed and the listener map
read this and nothing else. Alongside it a per-station played log built by
tailing the engine log into SQLite, one row per track start, so the panel can
prove what actually aired rather than what was scheduled. CLI gains `dr-backup`,
`dr-rebuild`, `dr-stats`.

**P10 - Playlist engine and source chain.** Rule-built playlists: a playlist can
be defined by rules (genre, year range, play-count ceiling, not played recently)
and the generator resolves it at deploy time, instead of the operator
hand-ordering 800 files. A scheduled override window that pre-empts automation
for a set period and logs what would have played. One page showing the live
source chain in priority order (live DJ, jingle, playlist, relay), read from the
generated `.liq` so what is displayed is what is running.

**P11 - Schedule as a week grid.** Replace the scheduled-list table with a week
grid: drag a show block onto a day and hour, resize it, click to edit. Hand-built
in plain JS, no vendored library, so the panel stays dependency-free. The
existing table stays as a list view for accessibility and for stations with many
blocks.

**P12 - Station operations.** Per-station Remotes as a config field: a station
can relay another station's mount, displayed read-only in v1, editable later. A
download-on-demand backup: one zip of config, playlists, schedule and jingles
for the account to keep. Inline metadata editing on the files page, so a wrong
title or artist is fixed in place instead of re-uploading.

### 13.3 Decisions taken on the survey's open questions

- **Now Playing contract:** pinned as the field set in P9. Adding a field is
  allowed; renaming or removing one is a breaking change and needs a version
  bump.
- **Week grid:** hand-built. No vendored drag-and-drop library, so the panel
  stays plain PHP plus plain JS.
- **Remotes in v1:** config field plus read-only display only. Editing is later.
- **DNAS versions:** v2 only for the `viewxml` roster. v1 has no page 3, so it
  keeps the existing `7.html` fallback, which gives counts but no per-listener
  addresses.
- **Licence rule, standing:** no upstream file may ever be copied into DPR.
  Ideas and wire formats only. A feature wanted from an AGPL project is rewritten
  from its description, never lifted.
