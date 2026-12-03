<?php
/**
 * Die frühere Bedienungsanleitung im ERP ist durch das Online-Handbuch ersetzt (Auffälligkeit #50).
 * Diese Seite bleibt nur, damit alte Lesezeichen weiter funktionieren.
 */
require_once __DIR__ . '/../config/bootstrap.php';
header('Location: ' . HANDBUCH_URL, true, 301);
exit;
