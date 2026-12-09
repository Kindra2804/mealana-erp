<?php
/**
 * Systemwächter für offene Browser-Tabs (shell.js fragt stündlich nach).
 * Antwort: {erfolg: true, probleme: [{text, link}]} -- link relativ zu BASE_PATH oder null.
 * Ist der Server ganz weg, merkt das der Browser selbst (Anfrage schlägt fehl).
 */
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/../src/core/Systemwaechter.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['erfolg' => true, 'probleme' => Systemwaechter::probleme()]);
