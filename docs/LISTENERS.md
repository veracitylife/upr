# Listener map contract

The listener map on disruptarian.com (`api/listener-locations.php`) consumes
one JSON shape. `listeners/Listeners.php` produces that shape from either
engine, so a panel on Icecast or SHOUTcast feeds the existing map front end
unchanged.

## Endpoint

    GET /listeners/api.php?station=<account>

`station` is the name of `/etc/dradio/stations/<account>.json`. Unknown names
return 404, anything outside `[a-z0-9_-]` returns 400.

## Payload

    ok, generated_at, stale, privacy,
    total_listeners, location_count, locations[],
    recent_listeners[], measurement_started_at, total_tunes,
    unique_listeners, top_countries[], top_cities[]

`locations[]` is `{lat, lng, country, city, count}` grouped by rounded
coordinate and city. Coordinates are rounded to one decimal, IP addresses and
player strings are never returned.

## Engine readers

| Engine | Source | Real address |
|---|---|---|
| Icecast | `GET /admin/listclients?mount=<mount>` with basic auth | `<ip>`, from X-Forwarded-For when the peer is a trusted proxy |
| SHOUTcast DNAS | `GET /admin.cgi?sid=1&mode=viewxml&page=3&pass=<admin>` | `<XFF>` when present, else `<HOSTNAME>` |

Geolocation is `mmdblookup` against `/usr/share/GeoIP/GeoLite2-City.mmdb`, with
the Country database as a fallback. Private and loopback addresses resolve to
nothing, which is correct: a lost real address should read Unknown, not guess.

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

`provision/IcecastConfig.php` now emits this pair, with the marker socket on
station port + 5000 (or port - 1000 above 60535).
