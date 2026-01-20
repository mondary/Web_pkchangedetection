<?php
require_once 'config.php';

$db = getDB();
$results = [];
$isCli = php_sapi_name() === 'cli';

// Si un ID est passé, ne vérifier que ce site
$siteId = $_GET['id'] ?? ($argv[1] ?? null);

if ($siteId && is_numeric($siteId)) {
    $stmt = $db->prepare("SELECT * FROM sites WHERE id = ? AND status = 'active'");
    $stmt->execute([$siteId]);
    $sites = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $sites = $db->query("SELECT * FROM sites WHERE status = 'active'")->fetchAll(PDO::FETCH_ASSOC);
}

foreach ($sites as $site) {
    $result = [
        'id' => $site['id'],
        'name' => $site['name'] ?: parse_url($site['url'], PHP_URL_HOST),
        'url' => $site['url'],
        'changed' => false,
        'error' => null
    ];

    // Récupérer le contenu actuel
    $content = fetchUrl($site['url']);

    if ($content === null) {
        $result['error'] = 'Impossible d\'accéder à l\'URL';
        $results[] = $result;
        continue;
    }

    $cleanContent = cleanHtml($content);
    $newHash = md5($cleanContent);

    // Récupérer le dernier snapshot
    $stmt = $db->prepare("
        SELECT * FROM snapshots
        WHERE site_id = ?
        ORDER BY created_at DESC
        LIMIT 1
    ");
    $stmt->execute([$site['id']]);
    $lastSnapshot = $stmt->fetch(PDO::FETCH_ASSOC);

    // Comparer avec le précédent
    if ($lastSnapshot && $lastSnapshot['content_hash'] !== $newHash) {
        $result['changed'] = true;

        // Créer un nouveau snapshot
        $snapshotFile = $site['id'] . '_' . time() . '.txt';
        file_put_contents(SNAPSHOTS_PATH . $snapshotFile, $cleanContent);

        $stmt = $db->prepare("INSERT INTO snapshots (site_id, content_hash, snapshot_file) VALUES (?, ?, ?)");
        $stmt->execute([$site['id'], $newHash, $snapshotFile]);

        // Mettre à jour la date de changement
        $stmt = $db->prepare("UPDATE sites SET last_check = datetime('now'), last_change = datetime('now') WHERE id = ?");
        $stmt->execute([$site['id']]);
    } elseif (!$lastSnapshot) {
        // Premier snapshot
        $snapshotFile = $site['id'] . '_' . time() . '.txt';
        file_put_contents(SNAPSHOTS_PATH . $snapshotFile, $cleanContent);

        $stmt = $db->prepare("INSERT INTO snapshots (site_id, content_hash, snapshot_file) VALUES (?, ?, ?)");
        $stmt->execute([$site['id'], $newHash, $snapshotFile]);

        $stmt = $db->prepare("UPDATE sites SET last_check = datetime('now') WHERE id = ?");
        $stmt->execute([$site['id']]);
    } else {
        // Juste mettre à jour la date de vérification
        $stmt = $db->prepare("UPDATE sites SET last_check = datetime('now') WHERE id = ?");
        $stmt->execute([$site['id']]);
    }

    $results[] = $result;
}

// Affichage selon le contexte
if ($isCli) {
    echo "=== Change Detection - Vérification ===\n";
    echo "Date: " . date('Y-m-d H:i:s') . "\n\n";

    foreach ($results as $r) {
        $status = $r['error'] ? 'ERREUR' : ($r['changed'] ? 'MODIFIE' : 'OK');
        echo "[$status] {$r['name']}\n";
        if ($r['error']) {
            echo "  -> {$r['error']}\n";
        }
    }

    echo "\nTerminé.\n";
} else {
    // Rediriger vers l'index si appelé via le web
    if (isset($_GET['id'])) {
        header('Location: index.php');
    } else {
        header('Location: index.php?checked=1');
    }
    exit;
}
