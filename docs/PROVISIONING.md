# Provisioning

How a station comes into existence on a Disruptarian Radio host.

## What a station is

| Piece | Path |
|---|---|
| Registry record (the panel reads this) | `/etc/dradio/stations/<account>.json` |
| Generated Icecast config | `/etc/dradio/icecast/<account>.xml` |
| Logs | `/var/lib/dradio/<account>/logs/` |
| Media root for AutoDJ | `/var/lib/dradio/<account>/music/` |
| Icecast process | `dradio@<account>.service` |
| Optional supervised source | `dradio-testsrc@<account>.service` |

The stack itself lives at `/opt/disruptarian-radio/stack/icecast-2.5.0`,
with `/opt/disruptarian-radio/stack/current` as a symlink. Upgrading Icecast
means installing a new versioned tree and moving the symlink; station configs
never change.

## Install the stack (once per host)

Icecast 2.5.0 is not in EPEL 9, so it is built from source.

```bash
# build deps
dnf -y --disablerepo='imunify360*' install \
  gcc make libvorbis-devel libogg-devel libtheora-devel speex-devel \
  libcurl-devel openssl-devel libxslt-devel libxml2-devel rhash-devel \
  pkgconf-pkg-config

# libigloo (required by Icecast 2.5)
cd /root/src
curl -sSL -o ig.tgz \
  'https://gitlab.xiph.org/api/v4/projects/gilou%2Ficecast-libigloo/repository/archive.tar.gz?sha=master'
mkdir -p libigloo && tar xzf ig.tgz -C libigloo --strip-components=1
cd libigloo && bash ./autogen.sh && ./configure --prefix=/opt/disruptarian-radio/stack/icecast-2.5.0
make -j"$(nproc)" && make install

# Icecast 2.5.0
cd /root/src
git clone --recursive --depth 1 -b v2.5.0 https://github.com/xiph/Icecast-Server.git
cd Icecast-Server
# 2.5.0 asks for libigloo >= 0.9.4, which was never published (0.9.3 is newest).
sed -i 's/igloo >= 0\.9\.4/igloo >= 0.9.3/g' configure.ac configure
export PKG_CONFIG_PATH=/opt/disruptarian-radio/stack/icecast-2.5.0/lib/pkgconfig
./configure --prefix=/opt/disruptarian-radio/stack/icecast-2.5.0 \
  --sysconfdir=/etc/icecast --localstatedir=/var --with-curl
make -j"$(nproc)" && make install
ln -sfn /opt/disruptarian-radio/stack/icecast-2.5.0 /opt/disruptarian-radio/stack/current
```

Notes that cost time to discover:

- `/tmp` is mounted `noexec` on this host. Build in `/root/src`, not `/tmp`.
- `download.icecast.org` does not resolve here. Use the GitHub tag and the
  GitLab API for libigloo.
- The libigloo project is `gilou/icecast-libigloo` on gitlab.xiph.org, not
  `xiph/libigloo`.
- Icecast 2.5.0's `configure.ac` demands libigloo 0.9.4. The newest public
  release is 0.9.3, so the bound is relaxed to 0.9.3. Rebuilt and tested;
  no missing symbols or runtime faults.

## Install the provisioner (once per host)

```bash
mkdir -p /etc/dradio/stations /etc/dradio/icecast /var/lib/dradio
useradd -r -s /sbin/nologin -d /var/lib/dradio dradio

install -m 755 provision/units/dradio@.service       /etc/systemd/system/
install -m 755 provision/units/dradio-testsrc@.service /etc/systemd/system/
install -m 755 provision/bin/dradio-ctl              /usr/local/sbin/
ln -sfn /opt/disruptarian-radio/provision/bin/dr-provision /usr/local/sbin/dr-provision

printf 'ALL ALL=(root) NOPASSWD: /usr/local/sbin/dradio-ctl\n' > /etc/sudoers.d/dradio-panel
chmod 440 /etc/sudoers.d/dradio-panel
visudo -c -f /etc/sudoers.d/dradio-panel

systemctl daemon-reload
```

## Create a station

```bash
dr-provision provision <account> [--port N] [--hostname H] [--max-listeners N]
```

It allocates the next free loopback port from 8001, generates both passwords,
writes the config and registry record, enables and starts the unit, then waits
for the port to accept connections before returning. If Icecast does not come
up it stops the unit and reports the log path.

Other commands:

```bash
dr-provision list                 # every station with port and state
dr-provision show <account>       # full registry record
dr-provision start|stop|restart <account>
dr-provision remove <account> [--purge]
dr-provision ports                # claimed ports and the next free one
```

## Port allocation

One Icecast process per station, each bound to `127.0.0.1` on its own port.
The allocator skips ports that a registry record already claims and ports that
something is already listening on, so a leftover process cannot cause a
collision. Range is 8001 to 8999.

## Service control and privilege

The panel never calls `systemctl` directly. It calls
`/usr/local/sbin/dradio-ctl <account> <action>` through sudo. The helper:

- rejects anything but `start`, `stop`, `restart`, `status`
- refuses account names outside `[a-z0-9_-]`
- requires root
- compares `SUDO_USER` to the account and refuses if they differ, so an
  account cannot restart another account's station

## Config generator

`provision/IcecastConfig.php` renders one `icecast.xml` per station. Notable
settings:

- `source-timeout` is 30 seconds, not the default 10. A source client that
  pauses briefly (encoder buffering, a DJ switching inputs) must not be
  dropped mid-show.
- `bind-address` is `127.0.0.1`. The public listener path is the site's own
  web server proxying `/listen/`, not an exposed Icecast port.
- CORS headers are set on the stream so HTML5 players on the station's own
  domain work without a proxy.
- Logs go to the station's own directory, so one station cannot read another's.

## Testing a station

`dr-test-source <account> [track]` pushes a looping MP3 into the station with
ffmpeg. `-vn` is required: tracks with embedded cover art carry an MJPEG video
stream, and encoding it starves the audio source until Icecast times it out.

Run it under `dradio-testsrc@<account>.service` so it restarts when Icecast
restarts. ffmpeg's `-reconnect` flags apply to HTTP inputs, not to the Icecast
output, so supervision is what provides reconnect.

## Verified on server4, 2026-12-13

```
station      test1
engine       icecast
stream       http://127.0.0.1:8001/stream
adapter      IcecastAdapter
health       online
--- all stations ---
utahpradio     shoutcast  port 9300  ON AIR
test1          icecast    port 8001  ON AIR
```

- Station provisioned on 8001 with generated passwords, unit enabled and active.
- Audio served: HTTP 200 with `icy-*` headers, ~36 KB/s sustained.
- Adapter reports online through `/admin/stats`, peak listener count tracked.
- `restart` through `dradio-ctl` succeeds; the supervised source reconnects and
  the station returns to ON AIR without intervention.
- Ownership guard: a non-root caller gets `must run as root`; a different
  account gets `not your station`.
- utahpradio on SHOUTcast 9300 was not touched throughout.

## Known gaps

- Bitrate reads 0 for ffmpeg-fed stations because the source does not publish
  `icy-br`. The panel should fall back to the bitrate in the registry record.
- Icecast does not expose a per-listener roster on `/admin/stats`, so
  `listeners()` returns empty for Icecast stations. Kick is a no-op.
- No AutoDJ yet. The next phase is a Liquidsoap unit per station
  (`dradio-autodj@.service`) reading the station's music directory and
  playlists.

## Account-owned stations

A customer station belongs to the cPanel account that runs it, not to a
shared service user. `dr-provision` picks the model automatically:

| Condition | Base dir | Unit runs as |
|---|---|---|
| `/home/<account>` exists | `/home/<account>/radio` | `<account>` |
| no such home | `/var/lib/dradio/<account>` | `dradio` |

Override either with `--run-as USER` and `--base-dir PATH`. The base dir must
sit under the owner's home or under `/var/lib/dradio`; anything else, a
relative path, or a path containing `..` is refused.

What changes for an account-owned station:

- `/etc/systemd/system/dradio@<account>.service.d/override.conf` sets
  `User=`/`Group=` to the account and turns `ProtectHome` off, because the
  base unit hides `/home` from the process. Removed on deprovision.
- The config and the registry record are `root:<account> 0640`, so the panel,
  running as that account, can read its own station and nothing else.
- The station tree (logs, music, web) is owned by the account, so uploads and
  logs need no root step.

Verified 2026-12-13 with a throwaway account `drtest`: provisioned on 8002,
unit ran as `drtest`, ON AIR through the panel bridge as `drtest`, other
accounts got "No station", `dradio-ctl` refused a foreign account, and
`remove --purge` cleared the tree, the drop-in, the config and the record.

---

## 9. Self-service stations (P5)

Every cPanel account gets the panel icon, so the panel has to be useful to an
account that has no radio at all. `station.php` is that landing page.

It resolves the signed-in account with `upr_login_user()` (in
`panel/lib/selfservice.php`), which unlike `upr_account()` does not require an
existing radio. It then renders one of three branches:

| Account state | Page shows |
|---|---|
| Icecast station record | engine, port, mount, stream URL, links to the controls |
| WHMSonic SHOUTcast radio | the engine, live status, and a note that it can be converted |
| neither | the engine chooser and a create button |

### Policy file

`/etc/dradio/selfservice.json` decides what accounts may do. Root is never
limited by it.

```json
{"enabled": true, "engines": ["icecast"], "max_stations_per_account": 1}
```

The installer writes this default only when the file does not exist, so a host
that has turned self-service off keeps it off across upgrades.

### The two root helpers

Both follow the `dradio-ctl` pattern: they check `SUDO_USER` against the
account they are asked to act on, so an account can only ever touch its own
station. Every rule is re-checked there, never only in the page.

| Helper | Does | Exit codes |
|---|---|---|
| `dradio-create <acct> --engine icecast [--public-url URL] [--json]` | provisions a station | 2 bad args, 3 not your account, 4 already has one, 5 self-service off, 6 engine not offered, 7 no such account, 8 provisioning failed |
| `dradio-remove <acct> [--purge] [--json]` | removes a Disruptarian station, never a WHMSonic one | 3 not your account, 4 nothing to remove, 5 self-service off, 8 failed |

`api/station.php` is deliberately separate from `api/panel.php`, because that
endpoint requires an existing radio.

### The CGI PHP trap

`dr-provision` has `#!/usr/bin/env php`. Under `sudo` the environment is reset
and `env php` can resolve to cPanel's **CGI** binary, which refuses CLI
scripts with `Status: 403 Forbidden / CLI only`. The provisioner then exits 0
with no station record, which looks like a silent failure.

Both helpers now resolve a CLI PHP explicitly (`find_cli_php`) and fail loudly
if the record is missing afterwards. Any new helper that shells out to a PHP
script must do the same.

### Verify

```
php tools/verify-p5.php          # page branches, create-button gating, page sweep
php tools/test-p5-api.php drtest4   # full create/status/remove through the API
```

`test-p5-api.php` needs an account with no station; it creates and removes one.
