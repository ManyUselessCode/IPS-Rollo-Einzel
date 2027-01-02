<?php

declare(strict_types=1);

/**
 * Tests für das Modul Rollogruppe mit echten Rollocontrollern im Nachbau von Symcon.
 *
 *   php -d disable_functions=time,microtime tests/gruppe.php
 */

require __DIR__ . '/Symcon.php';
require __DIR__ . '/../Rollocontroller/module.php';
require __DIR__ . '/../Rollogruppe/module.php';

function ROLLOCONTROLLER_Befehl(int $id, string $befehl, string $quelle): void
{
    if ($GLOBALS['kaputt'] === $id) {
        throw new Exception('kaputt');
    }
    Sym::$module[$id]->Befehl($befehl, $quelle);
}

$kaputt = 0;
$fehler = 0;
$anzahl = 0;

function gleich($ist, $soll, string $text): void
{
    global $fehler, $anzahl;
    $anzahl++;
    if ($ist !== $soll) {
        $fehler++;
        echo 'FEHLER  ' . $text . ': ist ' . json_encode($ist, JSON_UNESCAPED_UNICODE) . ', soll ' . json_encode($soll, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

/**
 * Drei Rollos mit 10, 20 und 30 s Fahrzeit und eigener Lüftungsposition, eine Gruppe.
 */
function aufbau(array $eigenschaften = []): array
{
    Sym::neu((float) strtotime('2026-12-27 12:00:00'));
    $k = $aktoren = $rollos = [];
    foreach ([10, 20, 30] as $i => $fahrzeit) {
        $r = [
            'Fahren' => Sym::knx('Fahren' . $i, 0, 1, false), 'Stopp' => Sym::knx('Stopp' . $i, 0, 1),
            'Position' => Sym::knx('Position' . $i, 0, 5), 'Status' => Sym::knx('Status' . $i, 0, 5, 0),
            'Sperren' => Sym::knx('Sperren' . $i, 0, 1, false)
        ];
        $aktoren[] = new Aktor($r, (float) $fahrzeit, 0.0);
        $id = Sym::objekt('Instanz', 0, 'Rollo' . $i);
        $m = Sym::$module[$id] = new Rollocontroller($id);
        $m->Create();
        $m->eigenschaften = [
            'FahrenID' => $r['Fahren'], 'StoppID' => $r['Stopp'], 'PositionID' => $r['Position'], 'SperrenID' => $r['Sperren'],
            'StatusID' => Sym::wert($r['Status']), 'Fahrzeit' => $fahrzeit, 'Lueftungsposition' => 70 + 5 * $i
        ] + $m->eigenschaften;
        $m->ApplyChanges();
        $rollos[] = $id;
        $k['Sperren' . $i] = $r['Sperren'];
    }
    foreach (['JungKurz', 'JungLang', 'JungUmgekehrt', 'MdtKurz', 'MdtLang', 'Blau', 'AufGruen', 'AbGruen'] as $name) {
        $k[$name] = Sym::knx($name, 0, 1);
    }
    $k['MdtAuf'] = Sym::knx('MdtAuf', 0, 5);
    $k['MdtAb'] = Sym::knx('MdtAb', 0, 5);
    $k['Leds'] = [$k['Blau'], $k['AufGruen'], $k['AbGruen'], $k['MdtAuf'], $k['MdtAb']];
    $id = Sym::objekt('Instanz', 0, 'Gruppe');
    $g = Sym::$module[$id] = new Rollogruppe($id);
    $g->Create();
    $w = fn (string $n, bool $um = false): array => ['Name' => $n, 'VariableID' => Sym::wert($k[$n]), 'Invertiert' => $um];
    $l = fn (string $n): string => json_encode([['InstanceID' => $k[$n]]]);
    $g->eigenschaften = $eigenschaften + [
        'Rollos' => json_encode(array_map(fn (int $r): array => ['InstanceID' => $r], $rollos)),
        'JungWippenKurz' => json_encode([$w('JungKurz'), $w('JungUmgekehrt', true)]), 'JungWippenLang' => json_encode([$w('JungLang')]),
        'MdtWippenKurz' => json_encode([$w('MdtKurz')]), 'MdtWippenLang' => json_encode([$w('MdtLang')]),
        'JungLedsBlau' => $l('Blau'), 'JungLedsAufGruen' => $l('AufGruen'), 'JungLedsAbGruen' => $l('AbGruen'),
        'MdtLedsAuf' => $l('MdtAuf'), 'MdtLedsAb' => $l('MdtAb')
    ];
    $g->ApplyChanges();
    Sym::verarbeite();
    return [$g, $k, $aktoren, $rollos];
}

$druck = function (int $knx, bool $wert): int {
    $ab = count(Sym::$telegramme);
    Sym::telegramm($knx, $wert);
    Sym::verarbeite();
    return $ab;
};
$stand = fn (array $aktoren): array => array_map(fn (Aktor $a): int => (int) round($a->jetzt()), $aktoren);

foreach ([true, false] as $echo) {
    Sym::$echo = $echo;
    [$g, $k, $a] = aufbau();
    gleich($g->status, 102, 'aktiv');
    gleich(Sym::gesendet(0, $k['Leds']), ['MdtAuf=4', 'MdtAb=4', 'Blau=an', 'AufGruen=aus', 'AbGruen=aus'], 'Übernehmen setzt alle LEDs');
    gleich(Sym::$objekte[$g->GetIDForIdent('Grund')]['Hidden'], true, 'Grund versteckt');

    // ab, LEDs bis zum letzten Rollo
    $ab = $druck($k['JungKurz'], false);
    gleich(Sym::gesendet($ab), array_values(array_filter(Sym::gesendet($ab), fn ($t) => !str_contains($t, 'auf'))), 'nur ab');
    gleich(array_values(preg_grep('/^Fahren/', Sym::gesendet($ab))), ['Fahren0=an', 'Fahren1=an', 'Fahren2=an'], 'kurz unten: alle ab');
    gleich(Sym::gesendet($ab, $k['Leds']), ['MdtAb=3', 'Blau=aus', 'AbGruen=an'], 'LED Ab Grün, einmal gesendet');
    gleich($g->GetValue('Grund'), 'Ab: JungKurz', 'Grund Ab');
    $folge = Sym::gesendet($ab);
    gleich(array_search('AbGruen=an', $folge) < array_search('Fahren1=an', $folge), true, 'LED Grün schon vor dem zweiten Rollo');
    $ab = count(Sym::$telegramme);
    Sym::weiter(25);
    gleich($stand($a), [100, 100, 83], 'zwei fertig, eines fährt noch');
    gleich(Sym::gesendet($ab, $k['Leds']), [], 'LED bleibt Grün, solange ein Rollo fährt');
    Sym::weiter(6);
    gleich($stand($a), [100, 100, 100], 'alle zu');
    gleich(Sym::gesendet($ab, $k['Leds']), ['MdtAb=4', 'Blau=an', 'AbGruen=aus'], 'das letzte steht: Blau');

    $ab = $druck($k['JungKurz'], false);
    gleich(Sym::gesendet($ab), array_values(preg_grep('/^JungKurz/', Sym::gesendet($ab))), 'alle schon zu: nichts fährt, LEDs bleiben Blau');

    // auf, zweiter Druck stoppt alle, auch wenn eines schon steht
    $druck($k['JungKurz'], true);
    Sym::weiter(12);
    $ab = $druck($k['JungKurz'], true);
    gleich(preg_grep('/^Fahren/', Sym::gesendet($ab)), [], 'zweiter Druck fährt nicht');
    gleich($g->GetValue('Grund'), 'Stopp: JungKurz', 'Grund Stopp');
    gleich(Sym::gesendet($ab, $k['Leds']), ['MdtAuf=4', 'Blau=an', 'AufGruen=aus'], 'nach Stopp Blau');
    Sym::weiter(5);
    gleich($stand($a), [0, 40, 60], 'alle halten an');

    // Gegenrichtung während der Fahrt
    $druck($k['JungKurz'], true);
    Sym::weiter(3);
    $ab = $druck($k['JungKurz'], false);
    gleich(count(preg_grep('/^Fahren.=an/', Sym::gesendet($ab))), 3, 'Gegenrichtung: alle ab');
    gleich(Sym::gesendet($ab, $k['Leds']), ['MdtAb=3', 'AbGruen=an', 'MdtAuf=4', 'AufGruen=aus'], 'LEDs: neue Richtung mit dem ersten Rollo an, alte mit dem letzten aus');
    Sym::weiter(40);
    gleich($stand($a), [100, 100, 100], 'alle zu');

    // Lüften mit eigener Position je Rollo
    $druck($k['JungLang'], false);
    gleich($g->GetValue('Grund'), 'Lüften: JungLang', 'Grund Lüften');
    Sym::weiter(20);
    gleich($stand($a), [70, 75, 80], 'jedes in seiner Lüftungsposition');
    $ab = $druck($k['JungLang'], true);
    gleich(Sym::gesendet($ab), [], 'lang oben ohne Funktion');

    // Sperre
    Sym::telegramm($k['Sperren1'], true);
    Sym::verarbeite();
    $druck($k['JungUmgekehrt'], false);
    Sym::weiter(40);
    gleich($stand($a), [0, 75, 0], 'gesperrtes Rollo bleibt, umgekehrte Wippe fährt auf');
    Sym::telegramm($k['Sperren1'], false);

    // MDT umgekehrt zu Jung
    $druck($k['MdtKurz'], true);
    Sym::weiter(40);
    gleich($stand($a), [100, 100, 100], 'MDT an = ab');
    $druck($k['MdtLang'], true);
    Sym::weiter(40);
    gleich($stand($a), [70, 75, 80], 'MDT lang an = Lüften');
    $druck($k['MdtKurz'], false);
    Sym::weiter(40);
    gleich($stand($a), [0, 0, 0], 'MDT aus = auf');
}

// eine Fahrt ohne die Gruppe zeigt sie auch
[$g, $k, $a, $r] = aufbau();
$ab = count(Sym::$telegramme);
Sym::$module[$r[1]]->RequestAction('Fahrt', 2);
Sym::verarbeite();
gleich(Sym::gesendet($ab, $k['Leds']), ['MdtAb=3', 'Blau=aus', 'AbGruen=an'], 'ein einzelnes Rollo fährt: LED Grün');

// ein kaputtes Rollo hält die anderen nicht auf
[$g, $k, $a, $r] = aufbau();
$kaputt = $r[0];
$druck($k['JungKurz'], false);
Sym::weiter(40);
gleich($stand($a), [0, 100, 100], 'die anderen fahren');
gleich($g->log, [[KL_ERROR, 'Rollo ' . $r[0] . ': kaputt']], 'Fehler im Log');
$kaputt = 0;

// Start von Symcon
[$g, $k] = aufbau();
$ab = count(Sym::$telegramme);
$g->MessageSink(0, 0, IPS_KERNELMESSAGE, [KR_READY]);
Sym::weiter(370);
gleich(Sym::gesendet($ab, $k['Leds']), [], 'nach dem Start erst warten');
Sym::weiter(10);
gleich(count(Sym::gesendet($ab, $k['Leds'])), 5, 'dann alle LEDs setzen');
Sym::weiter(100);
gleich(count(Sym::gesendet($ab, $k['Leds'])), 5, 'nur einmal');
$g->MessageSink(0, 0, IPS_KERNELMESSAGE, [KR_READY]);
$g->RequestAction('Startzustand', 0);
Sym::verarbeite();
gleich(count(Sym::gesendet($ab, $k['Leds'])), 10, 'Anstoß von außen: sofort alle LEDs');
$g->RequestAction('Startzustand', 0);
Sym::weiter(400);
gleich(count(Sym::gesendet($ab, $k['Leds'])), 10, 'der Anstoß wirkt nur einmal');

// Einstellungen
[$g] = aufbau(['Rollos' => '[]']);
gleich($g->status, 104, 'ohne Rollos inaktiv');
[$g] = aufbau(['Rollos' => '[{"InstanceID":10000}]']);
gleich($g->status, 201, 'kein Rollocontroller: Fehler');
[$g] = aufbau(['JungLedsBlau' => '[{"InstanceID":99999}]']);
gleich($g->status, 201, 'LED fehlt: Fehler');

echo $anzahl . ' Prüfungen, ' . $fehler . " Fehler\n";
exit($fehler > 0 ? 1 : 0);
