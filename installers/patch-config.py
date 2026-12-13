#!/usr/bin/env python3
"""P3: repoint the UPR panel at the engine layer.

Edits the deployed panel in place, once, with a timestamped backup. Every
replacement must match exactly one place in the file or the script aborts
before writing anything.

  /usr/local/upr/lib/config.php                  status, history, control, admin
  .../jupiter/uprpanel/api/panel.php             status payload, honest messages
"""
import pathlib
import shutil
import sys
import time

LIB = pathlib.Path('/usr/local/upr/lib/config.php')
API = pathlib.Path('/usr/local/cpanel/base/frontend/jupiter/uprpanel/api/panel.php')
MARK = '/* P3 engine bridge */'


def backup(p):
    bak = p.with_name(p.name + '.bak-' + time.strftime('%Y%m%d-%H%M%S'))
    shutil.copy2(p, bak)
    print('backup: %s' % bak)


def rep(src, old, new, label):
    n = src.count(old)
    if n != 1:
        print('ABORT %s: anchor found %d times, need 1\n%r' % (label, n, old[:120]))
        sys.exit(1)
    return src.replace(old, new, 1)


# ---------------------------------------------------------------- config.php
src = LIB.read_text()
if MARK in src:
    print('config.php already patched')
else:
    backup(LIB)

    src = rep(
        src,
        "/* ---------- boot: resolve the account, then pin every path ---------- */\n$uprAcct = upr_account();",
        "/* ---------- boot: resolve the account, then pin every path ---------- */\n"
        "require_once __DIR__ . '/engine-bridge.php';   " + MARK + "\n"
        "$uprAcct = upr_account();",
        'require bridge',
    )

    src = rep(
        src,
        '    return is_dir("/home/$u/radio") && is_file("/home/$u/radio/sc_serv.conf");',
        '    return (is_dir("/home/$u/radio") && is_file("/home/$u/radio/sc_serv.conf"))\n'
        '        || is_file("/etc/dradio/stations/$u.json");   ' + MARK,
        'radio user includes icecast stations',
    )

    src = rep(
        src,
        "function upr_ctl(string $unit, string $action): array {\n"
        "    if (!in_array($action, ['start','stop','restart','status'], true)) return [1,'bad action'];",
        "function upr_ctl(string $unit, string $action): array {\n"
        "    if (!in_array($action, ['start','stop','restart','status'], true)) return [1,'bad action'];\n"
        "    " + MARK + "\n"
        "    $__w = ($unit === UPR_SVC_AUTODJ) ? 'autodj' : 'dnas';\n"
        "    $__r = upr_engine_ctl($__w, $action);\n"
        "    if ($__r !== null) return $__r;",
        'upr_ctl dispatch',
    )

    src = rep(
        src,
        "function upr_active(string $unit): bool {\n    $out=[]; $rc=0;",
        "function upr_active(string $unit): bool {\n"
        "    " + MARK + "\n"
        "    $__e = upr_engine_active(($unit === UPR_SVC_AUTODJ) ? 'autodj' : 'dnas');\n"
        "    if ($__e !== null) return $__e;\n"
        "    $out=[]; $rc=0;",
        'upr_active dispatch',
    )

    src = rep(
        src,
        "function upr_admin(string $query): ?string {\n    $pass = upr_admin_pass();",
        "function upr_admin(string $query): ?string {\n"
        "    " + MARK + "\n"
        "    if (upr_engine_name() === 'icecast') return upr_engine_admin($query);\n"
        "    $pass = upr_admin_pass();",
        'upr_admin dispatch',
    )

    src = rep(
        src,
        "function upr_status(): array {\n    $r = ['ok'=>false,",
        "function upr_status(): array {\n"
        "    " + MARK + "\n"
        "    $__s = upr_engine_status();\n"
        "    if ($__s !== null) return $__s;\n"
        "    $r = ['ok'=>false,",
        'upr_status dispatch',
    )

    src = rep(
        src,
        "function upr_history(int $limit = 20): array {\n    $html = upr_http(",
        "function upr_history(int $limit = 20): array {\n"
        "    " + MARK + "\n"
        "    $__h = upr_engine_history($limit);\n"
        "    if ($__h !== null) return $__h;\n"
        "    $html = upr_http(",
        'upr_history dispatch',
    )

    src = rep(
        src,
        "define('UPR_DNAS_PORT', (int)($uprConf['portbase'] ?? 0) ?: 9300);\n"
        "define('UPR_PUBLIC_URL', rtrim((string)($uprConf['url'] ?? ''), '/') ?: 'https://utahpirateradio.com');",
        "$uprStation = upr_station();   " + MARK + "\n"
        "define('UPR_ENGINE',       $uprStation ? $uprStation->engine : 'shoutcast');\n"
        "define('UPR_STREAM_MOUNT', ($uprStation && $uprStation->mount !== '') ? $uprStation->mount : '');\n"
        "define('UPR_DNAS_PORT', (int)($uprStation->port ?? 0) ?: ((int)($uprConf['portbase'] ?? 0) ?: 9300));\n"
        "define('UPR_PUBLIC_URL', rtrim((string)($uprConf['url'] ?? ''), '/') ?: (upr_engine_public_url() ?? 'https://utahpirateradio.com'));",
        'station-aware port and url',
    )

    LIB.write_text(src)
    print('config.php patched')

# ---------------------------------------------------------------- api/panel.php
api = API.read_text()
if MARK in api:
    print('panel.php already patched')
else:
    backup(API)

    api = rep(
        api,
        "case 'status':\n    ok(['status' => upr_status(), 'history' => upr_history(15),\n"
        "        'autodj' => upr_active(UPR_SVC_AUTODJ), 'dnas' => upr_active(UPR_SVC_DNAS)]);",
        "case 'status':\n    ok(['status' => upr_status(), 'history' => upr_history(15),\n"
        "        'autodj' => upr_active(UPR_SVC_AUTODJ), 'dnas' => upr_active(UPR_SVC_DNAS),\n"
        "        'engine' => UPR_ENGINE, 'mount' => UPR_STREAM_MOUNT]);   " + MARK,
        'status payload',
    )

    api = rep(
        api,
        "case 'rotate-log':\n    upr_admin('mode=rip&rip=' . rawurlencode($arg !== '' ? $arg : 'all'));\n"
        "    ok(['msg' => 'Log rotated.']);",
        "case 'rotate-log':\n    $__r = upr_admin('mode=rip&rip=' . rawurlencode($arg !== '' ? $arg : 'all'));\n"
        "    if ($__r === 'UNSUPPORTED') bad('Log rotation is a SHOUTcast command. Restart the stream instead.');\n"
        "    ok(['msg' => 'Log rotated.']);",
        'rotate-log guard',
    )

    api = rep(
        api,
        "case 'clear-cache':\n    upr_admin('mode=clearcache');\n    ok(['msg' => 'Server cache cleared.']);",
        "case 'clear-cache':\n    $__r = upr_admin('mode=clearcache');\n"
        "    if ($__r === 'UNSUPPORTED') bad('The cache command is SHOUTcast only.');\n"
        "    ok(['msg' => 'Server cache cleared.']);",
        'clear-cache guard',
    )

    api = rep(
        api,
        "case 'ban-ip':\n    $ip = trim((string)($in['ip'] ?? ''));",
        "case 'ban-ip':\n    if (UPR_ENGINE === 'icecast') bad('IP bans are written by the SHOUTcast server. On Icecast the address goes in the station config.');\n"
        "    $ip = trim((string)($in['ip'] ?? ''));",
        'ban-ip guard',
    )

    API.write_text(api)
    print('panel.php patched')

print('done')
