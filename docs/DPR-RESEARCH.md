# DPR panel survey: open-source radio panel projects

Desk survey, 2026-12-13, read-only. No server access, no code changes.
Author: Thoth (QC). Commissioned by Hephaestus for the Disruptive Radio Panel.

## 1. Scope and method

A desk survey of open-source and public radio streaming panel projects, read from
their own repos and docs to find features and UX patterns worth adopting in the
Disruptive Radio Panel (DPR), a plain PHP 8.4 panel (no composer, no framework)
running under cPanel as the account user. Licences read from each project's own
`LICENSE` / store page. Nothing was cloned or run; all findings come from
published source and documentation.

## 2. Per-project findings

### 2.1 AzuraCast (`github.com/AzuraCast/AzuraCast`)

- **Copy:** Media management with inline cue-point/ID3 editing per file; per-stream
  "Remotes" so one station can relay another; scheduled "Backup" to a downloadable
  archive; public Now Playing API per station (`/api/nowplaying/<shortcode>`)
  returning a stable, documented JSON contract; CLI with the same features as the
  UI (`azuracast:...`).
- **Licence:** AGPL-3.0.
- **Verdict:** read for ideas only. Copying a file into DPR would make DPR AGPL.
- **Avoid:** heavy dependency chain (Docker/Laravel/Redis); the setup assumes it
  owns the host. Not a fit for a cPanel account user.

### 2.2 LibreTime (`github.com/libretime/libretime`)

- **Copy:** the calendar-based schedule editor (drag a show block onto a week grid,
  then generate playlist per block) is the clearest schedule UX in the field;
  "Smart Blocks" (rule-built playlists: genre, BPM, playcount) are a good way to
  express "playlist intervals" without scrolling through a list.
- **Licence:** AGPL-3.0 (inherits from Airtime).
- **Verdict:** read for ideas only; contamination risk same as AzuraCast.
- **Avoid:** the installer and dependency set (PostgreSQL, RabbitMQ, Liquidsoap
  config it writes itself); too much moving parts for cPanel.

### 2.3 Airtime (`github.com/sourcefabric/Airtime`)

- **Copy:** the show/block model LibreTime inherits; the original "playlist type"
  taxonomy (static, dynamic, timed) that maps cleanly to a small panel's playlist
  types.
- **Licence:** AGPL-3.0 (LICENSE in the repo reads Affero GPL v3, not GPL-3 as
  often stated).
- **Verdict:** read for ideas only; AGPL-3 code cannot go into a proprietary panel.
- **Avoid:** abandoned (last release 2016). Do not take build patterns from it.

### 2.4 Rivendell (`github.com/ElvishArtisan/rivendell`)

- **Copy:** the "Webget" and automation-report model: log is written before play
  and diffed after, so the panel can show exactly what played, when, and from which
  cart. Worth copying as a per-station played-log table.
- **Licence:** GPL-2.0.
- **Verdict:** read for ideas only; GPL-2 is still copyleft for a proprietary panel.
- **Avoid:** Qt desktop app and native audio stack; nothing server-side is reusable
  under cPanel.

### 2.5 OpenBroadcaster (`github.com/openbroadcaster/obplayer`)

- **Copy:** the emergency-alert and scheduled-override concept: a station-level
  "override" that pre-empts scheduled content for a set window, with the log showing
  what would have played. Useful for DPR's scheduled-list page.
- **Licence:** AGPL-3.0 (obplayer and obsignage).
- **Verdict:** read for ideas only.
- **Avoid:** sign-age/player orientation; this is a player, not a panel.

### 2.6 Liquidsoap (`github.com/savonet/liquidsoap`)

- **Copy:** the config-as-language approach: a station definition is one script,
  and every source (playlist, live, jingle, schedule) is a named stream with a
  fallback chain. DPR should expose that same chain in its UI (priority order of
  sources) instead of scattering it over pages.
- **Licence:** GPL-2.0.
- **Verdict:** it is a separate process; we call it, we do not copy it. Reading its
  docs for source/fallback semantics is fine, copying code from it into DPR is not.
- **Avoid:** nothing to avoid; keep it as an external dependency, do not vendor it.

### 2.7 Icecast (`github.com/xiph/Icecast-Server`)

- **Copy:** the `status-json.xsl` contract (one canonical JSON per mount) and the
  `admin/listclients?mount=` roster are the two endpoints every widget should read
  from; the `trusted-proxy` mechanism is how the real client IP survives a relay.
  DPR already uses these; keep the field names as-is.
- **Licence:** GPL-2.0 (server). JSON/XML output is data, not code; no licence effect
  on DPR.
- **Verdict:** integration only; no code reuse needed.
- **Avoid:** `admin/` basic-auth prompt without a rate limit; DPR should never
  expose those endpoints publicly.

### 2.8 SHOUTcast DNAS v2 (proprietary)

- **Copy:** the `admin.cgi?sid=N&mode=viewxml&page=3` listener roster and the `XFF`
  field behind a relay. DNAS also documents a `sync`/`sid` multi-stream model in one
  server; DPR can mirror that with per-station admin credentials.
- **Licence:** proprietary (Nullsoft/Radionomy). DNAS cannot be redistributed with
  a panel.
- **Verdict:** integration only. No source to read.
- **Avoid:** relying on `HOSTNAME` behind a relay (always 127.0.0.1); always prefer
  `XFF`.

### 2.9 WHMSonic / SonicPanel clones

- **State:** no maintained public open-source reimplementation of either was found.
  WHMSonic's PHP is **ionCube-encoded**; SonicPanel is **commercial, encoded**.
  Their UI ideas are visible only by using them.
- **Licence:** proprietary, encoded. **No code reuse, ever.**
- **Verdict:** reference only by using the product, never by copying files.
- **Avoid:** their known gaps: no per-listener visibility, no geolocation, no stable
  public API; DPR is already ahead on these.

## 3. Licence table

| Project | Licence | Verdict |
| --- | --- | --- |
| AzuraCast | AGPL-3.0 | read for ideas only |
| LibreTime | AGPL-3.0 | read for ideas only |
| Airtime | AGPL-3.0 | read for ideas only |
| Rivendell | GPL-2.0 | read for ideas only |
| OpenBroadcaster | AGPL-3.0 | read for ideas only |
| Liquidsoap | GPL-2.0 | external dependency, not copied |
| Icecast | GPL-2.0 | integration only |
| SHOUTcast DNAS | proprietary | integration only |
| WHMSonic | proprietary, ionCube-encoded | reference only, never reusable |
| SonicPanel | proprietary, encoded | reference only, never reusable |

## 4. Prioritised adoption list (max 12)

1. **Stable public Now Playing JSON per station** (AzuraCast `/api/nowplaying/<shortcode>` pattern) - DPR's widgets need one contract they can all read, not one per widget.
2. **Schedule as a week grid** (LibreTime) - the current scheduled-list page needs drag-to-place blocks so a show is a visual object, not a table row.
3. **Rule-built playlists ("Smart Blocks")** (LibreTime) - lets playlist intervals be expressed as rules (genre, era, playcount) instead of manual lists.
4. **Per-station "Remotes"** (AzuraCast) - one station can relay another; useful for jingles/simulcast without a second Icecast config.
5. **Played-log with pre/post diff** (Rivendell "Webget" style) - proves what actually aired, not what was scheduled.
6. **Scheduled override / emergency pre-empt** (OpenBroadcaster) - a station-level window that overrides automation, with the log showing what would have played.
7. **Source priority chain visible in the UI** (Liquidsoap fallback semantics) - one page that shows the order live -> jingle -> playlist -> relay.
8. **Canonical widget read from Icecast `status-json.xsl` + `listclients`** (Icecast) - one source for every widget, no third party.
9. **DNAS roster from `admin.cgi?mode=viewxml&page=3`, prefer `XFF`** (SHOUTcast DNAS) - correct IP behind a relay.
10. **CLI parity with the UI** (AzuraCast `azuracast:*` commands) - lets cron do backups, playlist rebuilds and stats rollups without a browser.
11. **Download-on-demand station backup archive** (AzuraCast) - a single zip of station config, playlist and schedule for a customer to keep.
12. **Inline media metadata editing** (AzuraCast) - fix title/artist/cue-points on the files page instead of re-uploading.

## 5. Code we can actually reuse

**Nothing.** Every project whose internals would help is copyleft (AGPL-3, GPL-2,
GPL-3); every project that is proprietary (SHOUTcast DNAS, WHMSonic, SonicPanel)
ships no readable source. The only "reuse" available is the wire format of
Icecast's `status-json.xsl` and DNAS's `viewxml`, which are data contracts, not
code. State plainly: no upstream file can be copied into DPR.

## 6. Explicit non-reusable list

- **WHMSonic** - commercial, PHP is ionCube-encoded. Reference by using it only.
- **SonicPanel** - commercial, encoded. Reference only.
- **AzuraCast** - AGPL-3.0. Copying any file into DPR forces DPR to AGPL.
- **LibreTime** - AGPL-3.0. Same contamination risk.
- **Airtime** - AGPL-3.0 (LICENSE verified). Copyleft.
- **Rivendell** - GPL-2.0. Copyleft.
- **OpenBroadcaster (obplayer/obsignage)** - AGPL-3.0. Copyleft.
- **Liquidsoap** - GPL-2.0. Call it as a process, do not copy code.

## 7. Open questions

- AzuraCast's and LibreTime's per-station Now Playing JSON fields: which subset do we pin as DPR's public contract? (Decided: see PLAN.md 13.3.)
- Do we want the week-grid schedule in PHP/JS by hand, or accept a small vendored MIT JS library for drag/drop? (Decided: hand-built.)
- Is "Remotes" (station relays station) in scope for DPR v1, or a follow-up? (Decided: config field plus read-only display in v1.)
- Which SHOUTcast DNAS versions do we support: only v2, or v1 as well? v1 has no `viewxml` page 3. (Decided: v2 for the roster, v1 keeps the 7.html fallback.)
