<?php
/**
 * Configuration et connexion à la base de données
 */

define('DB_PATH', __DIR__ . '/data/changedetection.db');
define('SNAPSHOTS_PATH', __DIR__ . '/data/snapshots/');

// Créer les dossiers si nécessaire
if (!file_exists(__DIR__ . '/data')) {
    mkdir(__DIR__ . '/data', 0755, true);
}
if (!file_exists(SNAPSHOTS_PATH)) {
    mkdir(SNAPSHOTS_PATH, 0755, true);
}

// Connexion SQLite
function getDB(): PDO {
    $db = new PDO('sqlite:' . DB_PATH);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Créer les tables si elles n'existent pas
    $db->exec("
        CREATE TABLE IF NOT EXISTS sites (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            url TEXT NOT NULL,
            name TEXT,
            last_check DATETIME,
            last_change DATETIME,
            status TEXT DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS snapshots (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            content_hash TEXT NOT NULL,
            snapshot_file TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );
    ");

    return $db;
}

// Fonction pour récupérer le contenu d'une URL
function fetchUrl(string $url): ?string {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        CURLOPT_SSL_VERIFYPEER => false
    ]);

    $content = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode >= 200 && $httpCode < 400 && $content !== false) {
        return $content;
    }

    return null;
}

// Fonction pour nettoyer le HTML (garder uniquement le texte pertinent)
function cleanHtml(string $html): string {
    // Supprimer les scripts et styles
    $html = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html);
    $html = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $html);

    // Convertir en texte
    $text = strip_tags($html);

    // Décoder les entités HTML (&nbsp; -> espace, &eacute; -> é, etc.)
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // Nettoyer les espaces multiples
    $text = preg_replace('/\s+/', ' ', $text);
    $text = trim($text);

    return $text;
}

// Fonction pour calculer les différences entre deux textes
function getDiff(string $old, string $new): array {
    $oldLines = explode("\n", wordwrap($old, 80, "\n", true));
    $newLines = explode("\n", wordwrap($new, 80, "\n", true));

    $diff = [];
    $maxLines = max(count($oldLines), count($newLines));

    for ($i = 0; $i < $maxLines; $i++) {
        $oldLine = $oldLines[$i] ?? '';
        $newLine = $newLines[$i] ?? '';

        if ($oldLine !== $newLine) {
            if (!empty($oldLine)) {
                $diff[] = ['type' => 'removed', 'content' => $oldLine];
            }
            if (!empty($newLine)) {
                $diff[] = ['type' => 'added', 'content' => $newLine];
            }
        } else {
            $diff[] = ['type' => 'unchanged', 'content' => $oldLine];
        }
    }

    return $diff;
}

// Fonction pour générer l'URL de screenshot via thum.io
function getScreenshotUrl(string $url): string {
    return 'https://image.thum.io/get/width/1280/' . urlencode($url);
}
