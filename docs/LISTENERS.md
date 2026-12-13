# Listener map contract

The listener map on disruptarian.com (`api/listener-locations.php`) consumes
one JSON shape. `listeners/Listeners.php` produces that shape from either
engine, so a panel on Icecast or SHOUTcast feeds the existing map front end
unchanged.

Installed at `/usr/local/dpr/listeners` by `installers/install-panel.sh`.

## Endpoint

    GET /listeners/api.php?station=<account>

`station` is the name of `/etc/dradio/stations/<account>.json`. Unknown names
return 404, anything outside `[a-z0-9_-]` returns 400, and a name outside
`^[a-z0-9][a-z0-9_-]{0,31}$` is rejected before any path is built.

## Payload

    ok, generated_at, stale, privacy,
    total_listeners, location_count, locations[],
    recent_listeners[], measurement_started_at, total_tunes,
    unique_listeners, top_countries[], top_cities[]

`locations[]` is `{lat, lng, country, city, count}` grouped by rounded
coordinate and city. Coordinates are rounded to one decimal, IP addresses and
player strings are never returned.

## Privacy

The payload is aggregates only, and the module is built so a future caller
cannot leak by accident: `dpr_listener_geo()` does not return the address it
was given. A caller that wants it has to keep its own copy.

The geolocation cache at `<state_dir>/geo-cache.json` is keyed by a SHA-256
of the address, so the file never contains an address either. Entries expire
after six hours.

## Engine readers

| Engine | Source | Real address |
|---|---|---|
| Icecast | `GET /admin/listclients?mount=<mount>` with basic auth | `<ip>`, from X-Forwarded-For when the peer is a trusted proxy |
| SHOUTcast DNAS v2 | `GET /admin.cgi?sid=1&mode=viewxml&page=3&pass=<admin>` | `<XFF>` when present, else `<HOSTNAME>` |
| SHOUTcast DNAS v1 | `GET /admin.cgi?mode=viewxml&page=3&pass=<admin>` | `<HOSTNAME>` (v1 has no XFF field) |

DNAS v1 has no `sid` parameter. The reader tries the v2 URL first and falls
back to the v1 shape when that yields no roster, so one code path covers both
without a version probe. v1 behind a relay will report the relay address,
because v1 cannot carry the original one.

Icecast listener blocks are normally child elements. Some builds emit a
self-closing `<listener ... />` instead, which would drop that listener
silently; both shapes are parsed.

## Cost per poll

Geolocation is one `mmdblookup` process per unseen address, not one per field.
The whole record comes back from a single call and is parsed once. A repeat
listener inside the six-hour cache window costs no process at all. Before
this change a 100-listener poll forked 600 processes.

## State and locking

The endpoint is world-callable, so the read-modify-write of the running totals
runs under an exclusive lock on `<state_file>.lock`. Two concurrent polls
would otherwise double-count countries and cities.

An unreadable state file is preserved as `<state_file>.corrupt-<timestamp>`
and logged, instead of silently resetting the measurement window.

## Failure behaviour

A station that is off, unreachable, or answers 401 gives an empty roster and a
valid zero payload. The streams fallback checks the HTTP status line, so a
200 HTML error page cannot be parsed as a roster.

## Trusted proxy on Icecast (required behind a cPanel relay)

Icecast 2.5 does not take an address in `<trusted-proxy>`. It takes the ID of
another listen socket, and the address to trust is that socket's
`<client-address>`:

    <listen-socket id="localproxy">
        <port>13001</port>
        <bind-address>127.0.0.1</bind-address>
        <client-address>127.0.0.1</client-address>
    </listen-socket>

    <listen-socket>
        <port>8001</port>
        <bind-address>127.0.0.1</bind-address>
        <trusted-proxy>#localproxy</trusted-proxy>
    </listen-socket>

Verified on Icecast 2.5.0: a request carrying `X-Forwarded-For: 1.1.1.1` is
recorded as `1.1.1.1` with `<listensocketeffective>localproxy</listensocketeffective>`,
and geolocates to Australia. Without it every listener behind the relay is
127.0.0.1 and the map is empty.

`provision/IcecastConfig.php` emits this pair, with the marker socket on
station port + 5000 (or port - 1000 above 60535).
