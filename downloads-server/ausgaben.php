<?php
// Liefert die Liste der PDF-Ausgaben im Ordner ausgaben/ als JSON,
// z. B. ["2025-10-13.pdf","2025-11-03.pdf", …] (aufsteigend sortiert).
// Wird über .htaccess unter /ausgaben.json ausgeliefert und beim Build der
// Website von _data/downloadablePrintEditions.js abgerufen.
// Berücksichtigt nur Dateien nach dem Muster JJJJ-MM-TT.pdf.

$files = [];
foreach (scandir(__DIR__ . '/ausgaben') ?: [] as $file) {
    if (preg_match('/^\d{4}-\d{2}-\d{2}\.pdf$/', $file)) {
        $files[] = $file;
    }
}
sort($files);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode($files);
