# SHOUTcast DNAS to Icecast 2.4 migration plan

Station: Utah Pirate Radio (cPanel account `utahpradio`), server4.spunwebtechnology.com
Status: draft for Ryan's review. Nothing in this plan has been applied.
Written 2026-12-13.

## 1. Why migrate

- SHOUTcast DNAS 1.9 is legacy. One stream per port, no mountpoints, weak admin API, no TLS, limited listener accounting.
- Icecast 2.4.x gives multiple mountpoints on one port, a clean JSON status feed, real admin auth, TLS, and listener-level controls.
- The AutoDJ (`sc_trans`) already speaks Icecast: `outprotocol=2`. So the playlist engine and music stay exactly as they are.
- The new Radio Control Panel is already abstracted behind three functions (`upr_http`, `upr_admin`, `upr_status`), so the swap is contained.

## 2. Current state (verified 2026-12-13)

- SHOUTcast DNAS listening on `127.0.0.1:9300`, systemd unit `utahpradio-scserv`.
- AutoDJ `sc_trans` as `utahpradio-autodj`, 840 tracks across 11 playlists, `outprotocol=1`.
- Public relay: `.htaccess` rule `^listen/(.*)$ -> http://127.0.0.1:9300/$1` on utahpirateradio.com and disruptarian.com.
- Panel reads: `7.html` (status), `played.html` (history), `admin.cgi` (title, kick, ban, log rotate, cache).
- Stream URL: `https://utahpirateradio.com/listen/stream`.

## 3. Target architecture

- Icecast 2.4.4 on `127.0.0.1:9300` (same port, so the `.htaccess` relay never changes).
- Mount `/stream` fed by sc_trans; optional `/autodj` fallback mount.
- New systemd unit `utahpradio-icecast`, and `upr-ctl` gains a third target (`icecast`) so the panel controls it the same way.

## 4. Config mapping

| sc_serv.conf | icecast.xml |
|---|---|
| `portbase=9300` | `<listen-socket><port>9300</port>` |
| `password=` (source/DJ) | `<source-password>` |
| `adminpassword=` | `<admin-password>` |
| `maxuser=260` | `<limits><clients>260</clients>` |
| `name=` | `<mount><stream-name>` + `/admin/metadata` |
| `genre=` | `<genre>` / mount metadata |
| `url=` | `<hostname>` + mount URL |
| `publicserver=always` | `<yp-public>1</yp-public>` |
| `streamtitle=` | `/admin/metadata?mount=/stream&mode=updinfo&song=` |

## 5. Panel changes required

| Panel function | SHOUTcast today | Icecast replacement |
|---|---|---|
| `upr_status()` | `/7.html` + `admin.cgi` | `/status-json.xsl` (parse `icestats.source`) |
| `upr_admin('mode=updinfo')` | `admin.cgi?mode=updinfo` | `/admin/metadata?mount=/stream&mode=updinfo&song=` |
| kick all | `admin.cgi?mode=kickall` | no single call: list `/admin/listclients?mount=/stream` then `/admin/killclient?mount=/stream&id=N` per listener |
| rotate log | `mode=rip` | no equivalent; use logrotate |
| clear cache | `mode=clearcache` | not needed; drop the button |
| ban IP | `bannedips` file + `mode=banip` | `<banned-ips>` in icecast.xml + restart, or firewall |
| song history | `played.html` | no equivalent; panel keeps its own history by polling status every minute (state already exists) |

`upr_http` already uses cURL, so `status-json.xsl` and the admin endpoints work unchanged.

## 6. Cutover (about 30 minutes)

1. Install Icecast (package if available, else build 2.4.4) and confirm the binary version.
2. Write `/etc/icecast.xml` from the template above; `chown icecast` its log and webroot.
3. Start Icecast on a test port `9301` first and confirm `/status-json.xsl` answers.
4. Point sc_trans at the test port with `outprotocol=2`; confirm audio on `9301` and that metadata updates.
5. Stop `utahpradio-scserv`; move Icecast to `9300`; start it.
6. Update `upr-ctl` (add `icecast` target), and swap the three panel functions in `/usr/local/upr/lib/config.php`.
7. Verify `https://utahpirateradio.com/listen/stream` still relays through the unchanged `.htaccess`.
8. Keep the DNAS unit and `sc_serv.conf` intact for a 7-day rollback window.

## 7. Rollback

`systemctl stop utahpradio-icecast && systemctl start utahpradio-scserv`; set sc_trans back to `outprotocol=1`; restore `config.php` from the `.bak` the panel writes. Total rollback under 2 minutes.

## 8. Risks

- WHMSonic expects `sc_serv` processes. After migration its own pages and the WHMSonic status column will show OFF. The new panel replaces that view, but WHMSonic's icon becomes cosmetic.
- EPEL/Alma Icecast can be an older 2.4 build; verify version and that `status-json.xsl` is present.
- Directory listing (`publicserver=always`) maps to `yp-public`, but the SHOUTcast directory itself will no longer list the station.
- DJ source authentication changes from `password=` to `source-password`; any external DJ encoders need the new setting.

## 9. Decisions for Ryan

1. Retire WHMSonic for this station, or keep both running in parallel during a trial?
2. Stay on port `9300` (recommended, no relay changes) or move to a fresh port?
3. Do you want listener IP/geo statistics that SHOUTcast does not give today?
