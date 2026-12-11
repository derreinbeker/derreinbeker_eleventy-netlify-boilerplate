<?php
// Ersatz für watch_ausgaben.sh vom alten Server: Löst einen Netlify-Build aus,
// sobald im Ordner ausgaben/ eine Ausgabe hinzukommt, umbenannt oder gelöscht wird.
// Läuft als Cronjob (z. B. alle 5 Minuten) und gehört NICHT ins Webverzeichnis,
// sonst könnte jeder den Build über den Browser auslösen.
//
// Einrichtung auf dem Webhosting:
// 1. Datei außerhalb des Webverzeichnisses ablegen, z. B. ~/bin/ausgaben-watch.php
// 2. AUSGABEN_DIR und BUILD_HOOK unten eintragen
// 3. Cronjob: php ~/bin/ausgaben-watch.php
// Beim ersten Lauf wird nur der aktuelle Stand gemerkt, ohne Build.

const AUSGABEN_DIR = '/usr/home/derrei70/public_html/downloads.derreinbeker.de/ausgaben';
const BUILD_HOOK = 'https://api.netlify.com/build_hooks/HIER_DIE_ID';
const STATE_FILE = __DIR__ . '/.ausgaben-watch-state';

$dir = scandir(AUSGABEN_DIR);
if ($dir === false) {
    fwrite(STDERR, "Ordner nicht lesbar: " . AUSGABEN_DIR . "\n");
    exit(1);
}

// Nur die Dateinamen vergleichen (wie inotifywait mit create/move/delete).
// Dateigrößen bleiben außen vor, damit ein noch laufender Upload keinen
// zweiten Build auslöst.
$files = array_values(array_filter($dir, fn ($f) => preg_match('/^\d{4}-\d{2}-\d{2}\.pdf$/', $f)));
sort($files);
$current = implode("\n", $files);

$previous = @file_get_contents(STATE_FILE);
if ($previous === $current) {
    exit(0);
}

if ($previous !== false) {
    $error = triggerBuild();
    if ($error !== null) {
        // Stand nicht speichern, damit es beim nächsten Lauf erneut versucht wird
        fwrite(STDERR, "Netlify-Build-Hook fehlgeschlagen: $error\n");
        exit(1);
    }
    echo date('c') . " Ausgaben geändert, Netlify-Build ausgelöst\n";
}

file_put_contents(STATE_FILE, $current);

// Ruft den Build-Hook per POST auf. Gibt null zurück, wenn es geklappt hat,
// sonst eine Fehlerbeschreibung. Nutzt cURL und nur ohne cURL file_get_contents
// (das braucht allow_url_fopen).
function triggerBuild(): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init(BUILD_HOOK);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '{}',
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            return 'cURL: ' . curl_error($ch);
        }
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return $status >= 200 && $status < 300 ? null : "HTTP $status " . trim($body);
    }

    if (!ini_get('allow_url_fopen')) {
        return 'weder cURL noch allow_url_fopen verfügbar';
    }
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => 'Content-Type: application/json',
        'content' => '{}',
        'timeout' => 30,
        'ignore_errors' => true,
    ]]);
    $body = @file_get_contents(BUILD_HOOK, false, $context);
    if ($body === false) {
        return 'Verbindung fehlgeschlagen: ' . (error_get_last()['message'] ?? 'unbekannt');
    }
    $status = (int) (explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
    return $status >= 200 && $status < 300 ? null : "HTTP $status " . trim($body);
}
