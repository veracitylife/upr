<?php
declare(strict_types=1);

require_once __DIR__ . '/Engine.php';
require_once __DIR__ . '/ShoutcastAdapter.php';
require_once __DIR__ . '/IcecastAdapter.php';

$acct = $argv[1] ?? 'utahpradio';

$s = Registry::forAccount($acct);
if ($s === null) {
    fwrite(STDERR, "No station found for account: {$acct}\n");
    exit(1);
}

printf("station      %s\n", $s->name);
printf("engine       %s\n", $s->engine);
printf("stream       %s\n", $s->streamUrl());
printf("unit         %s\n", $s->unit ?? '-');
printf("autodj unit  %s\n", $s->autodjUnit ?? '-');
printf("adapter      %s\n", get_class(Registry::adapter($s)));

$a = Registry::adapter($s);
$st = $a->status();

printf("health       %s\n", $a->health() ? 'online' : 'offline');
printf("title        %s\n", $st['title'] !== '' ? $st['title'] : '-');
printf("song         %s\n", $st['song'] !== '' ? $st['song'] : '-');
printf("bitrate      %d kbps\n", $st['bitrate']);
printf("listeners    %d (peak %d, max %d)\n", $st['listeners'], $st['peak'], $st['max']);
printf("history      %d entries\n", count($st['history']));

echo "\n--- all stations ---\n";
foreach (Registry::all() as $name => $station) {
    $ad = Registry::adapter($station);
    $x  = $ad->status();
    printf("%-14s %-10s port %-5d %s\n", $name, $station->engine, $station->port, $x['online'] ? 'ON AIR' : 'off');
}

exit($a->health() ? 0 : 2);
