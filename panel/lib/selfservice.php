<?php
declare(strict_types=1);

/**
 * Disruptarian Radio - self-service station creation, panel side.
 *
 * The panel is installed for every cPanel account, but most accounts have no
 * radio yet. This library answers the two questions such a page needs:
 *   - who is looking at this page (even when they have no station),
 *   - may they create one, and which engines does this server offer.
 *
 * The rules that actually matter are enforced by the root helper
 * /usr/local/sbin/dradio-create; this file only reads them so the page can
 * say the truth before the button is pressed.
 */

if (!defined('UPR_SS_CONFIG')) {
    define('UPR_SS_CONFIG', '/etc/dradio/selfservice.json');
}
if (!defined('UPR_STATION_DIR')) {
    define('UPR_STATION_DIR', '/etc/dradio/stations');
}

/** The logged-in cPanel account, whether or not it has a station. */
function upr_login_user(): string
{
    if (defined('UPR_ACCOUNT_RESOLVED') && UPR_ACCOUNT_RESOLVED !== '') {
        return (string) UPR_ACCOUNT_RESOLVED;
    }
    if (defined('UPR_ACCOUNT') && UPR_ACCOUNT !== '') {
        return (string) UPR_ACCOUNT;
    }
    foreach (['REMOTE_USER', 'CPANEL_USER'] as $k) {
        $v = (string) ($_SERVER[$k] ?? (getenv($k) ?: ''));
        if ($v === '' || !preg_match('/^[a-z0-9_-]{1,32}$/i', $v)) {
            continue;
        }
        if (is_dir('/home/' . $v)) {
            return $v;
        }
    }
    if (function_exists('posix_geteuid')) {
        $p = @posix_getpwuid(posix_geteuid());
        if ($p && $p['name'] !== 'root' && is_dir('/home/' . $p['name'])) {
            return (string) $p['name'];
        }
    }

    return '';
}

/** Server policy, with the same defaults the root helper uses. */
function upr_selfservice(): array
{
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    $d = ['enabled' => false, 'engines' => ['icecast'], 'max_stations_per_account' => 1];
    if (is_readable(UPR_SS_CONFIG)) {
        $j = json_decode((string) @file_get_contents(UPR_SS_CONFIG), true);
        if (is_array($j)) {
            $d = array_merge($d, $j);
        }
    }
    $d['enabled']  = (bool) ($d['enabled'] ?? false);
    $engines       = $d['engines'] ?? ['icecast'];
    $d['engines']  = is_array($engines) ? array_values(array_filter(array_map('strval', $engines))) : ['icecast'];

    return $out = $d;
}

/** Raw station record for an account, or null. */
function upr_ss_record(string $acct): ?array
{
    if ($acct === '' || !preg_match('/^[a-z0-9_-]{1,32}$/i', $acct)) {
        return null;
    }
    $f = UPR_STATION_DIR . '/' . $acct . '.json';
    if (!is_readable($f)) {
        return null;
    }
    $j = json_decode((string) @file_get_contents($f), true);

    return is_array($j) ? $j : null;
}

/** True when WHMSonic has already given this account a SHOUTcast radio. */
function upr_ss_has_shoutcast(string $acct): bool
{
    return $acct !== '' && is_file('/home/' . $acct . '/radio/sc_serv.conf');
}

/** How many stations this account owns. */
function upr_ss_owned(string $acct): int
{
    $n = 0;
    foreach (glob(UPR_STATION_DIR . '/*.json') ?: [] as $f) {
        $j = json_decode((string) @file_get_contents($f), true);
        if (is_array($j) && (string) ($j['account'] ?? '') === $acct) {
            $n++;
        }
    }

    return $n;
}

/**
 * Why this account cannot create a station right now, or '' when it can.
 * The root helper re-checks every one of these.
 */
function upr_ss_blocker(string $acct, string $engine = 'icecast'): string
{
    if ($acct === '') {
        return 'This page could not work out which cPanel account is signed in.';
    }
    if (upr_ss_record($acct) !== null) {
        return 'This account already has a Disruptarian Radio station.';
    }
    if (upr_ss_has_shoutcast($acct)) {
        return 'This account already has a SHOUTcast radio from WHMSonic.';
    }
    $ss = upr_selfservice();
    if (!$ss['enabled']) {
        return 'Self-service station creation is turned off on this server. Ask your host to enable it.';
    }
    if (!in_array($engine, $ss['engines'], true)) {
        return 'This server does not offer ' . ucfirst($engine) . ' stations.';
    }
    $max = (int) ($ss['max_stations_per_account'] ?? 1);
    if ($max > 0 && upr_ss_owned($acct) >= $max) {
        return 'This account has reached its station limit.';
    }
    if (!is_file('/opt/disruptarian-radio/provision/bin/dr-provision')) {
        return 'The station provisioner is not installed on this server.';
    }
    if (!is_executable('/usr/local/sbin/dradio-create')) {
        return 'The station helper is not installed on this server.';
    }

    return '';
}

/** Public URL to advertise for a station, derived from its record. */
function upr_ss_public_url(array $rec, string $acct): string
{
    $u = trim((string) ($rec['public_url'] ?? ''));
    if ($u !== '') {
        return rtrim($u, '/');
    }
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== '') {
        return 'https://' . $host . '/listen';
    }

    return '';
}
