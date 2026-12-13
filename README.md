# Disruptarian Radio

Self-branded, redistributable radio panel built on Icecast.
Runs as a cPanel/WHM add-on beside WHMSonic, or standalone on a plain VPS.

## Read first
- docs/PLAN.md - product plan, architecture, phases, open decisions
- docs/ICECAST-MIGRATION-PLAN-v1.md - earlier cutover plan for utahpirateradio

## Tree
- engine/ - engine adapters (shoutcast, icecast)
- provision/ - station provisioning, config generation, port allocator
- panel/ - the panel UI and JSON API
- brand/ - brand files and theme packs
- installers/ - cPanel add-on and standalone installers

## Baseline
The working SHOUTcast panel lives at /usr/local/upr and
/usr/local/cpanel/base/frontend/jupiter/uprpanel. This project supersedes it.
