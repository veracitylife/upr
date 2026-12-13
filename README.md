# UPR — Disruptarian Radio

Self-branded, redistributable radio panel built on Icecast.
Runs as a cPanel/WHM add-on beside WHMSonic, or standalone on a plain VPS.

## Read first

- `docs/PLAN.md` — product plan, architecture, phases, open decisions
- `docs/PROVISIONING.md` — how to install the stack and create a station
- `docs/ICECAST-MIGRATION-PLAN-v1.md` — earlier cutover plan for utahpirateradio

## Tree

- `engine/` — engine adapters (SHOUTcast, Icecast) behind one interface
- `provision/` — station provisioning, config generation, port allocator, systemd units
- `panel/` — the panel UI and JSON API
- `brand/` — brand files and theme packs
- `installers/` — cPanel add-on and standalone installers

## Status

| Phase | State |
|---|---|
| P1 — engine adapter layer | Done. Verified live against utahpradio (SHOUTcast 9300). |
| P2 — Icecast stack and provisioning | Done. Icecast 2.5.0 built from source, provisioner written, test station on 8001 serving audio. |
| P3 — panel UI on the adapter layer | Not started |
| P4 — AutoDJ (Liquidsoap) | Not started |
| P5 — cPanel/WHM add-on packaging | Not started |
| P6 — standalone installer and branding | Not started |

## Quick start

```bash
# create a station (allocates the next free port, generates passwords)
dr-provision provision myaccount

# see every station
dr-provision list

# live state through the engine layer
php engine/test.php myaccount
```

## Baseline

The working SHOUTcast panel lives at `/usr/local/upr` and
`/usr/local/cpanel/base/frontend/jupiter/uprpanel`. This project supersedes it
and keeps SHOUTcast support as one engine behind the same interface.

## Notes that cost time

- Icecast is not in EPEL 9 on AlmaLinux 9; it is built from source.
- Icecast 2.5.0 asks for libigloo 0.9.4, which was never published. 0.9.3 is
  the newest release; the version bound is relaxed and the result is tested.
- `/tmp` is `noexec` on server4, so builds happen in `/root/src`.

## The panel

One control panel for SHOUTcast and Icecast stations, in cPanel, in WHM and
standalone. See [docs/PANEL.md](docs/PANEL.md) for the design, the install
steps and what each engine supports.
