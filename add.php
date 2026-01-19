<?php
require_once 'config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $url = trim($_POST['url'] ?? '');
    $name = trim($_POST['name'] ?? '');

    if (empty($url)) {
        $error = 'L\'URL est requise.';
    } elseif (!filter_var($url, FILTER_VALIDATE_URL)) {
        $error = 'L\'URL n\'est pas valide.';
    } else {
        // Vérifier que l'URL est accessible
        $content = fetchUrl($url);
        if ($content === null) {
            $error = 'Impossible d\'accéder à cette URL.';
        } else {
            $db = getDB();

            // Vérifier si l'URL existe déjà
            $stmt = $db->prepare("SELECT id FROM sites WHERE url = ?");
            $stmt->execute([$url]);
            if ($stmt->fetch()) {
                $error = 'Cette URL est déjà surveillée.';
            } else {
                // Ajouter le site
                $stmt = $db->prepare("INSERT INTO sites (url, name) VALUES (?, ?)");
                $stmt->execute([$url, $name ?: null]);
                $siteId = $db->lastInsertId();

                // Créer le premier snapshot
                $cleanContent = cleanHtml($content);
                $hash = md5($cleanContent);
                $snapshotFile = $siteId . '_' . time() . '.txt';
                file_put_contents(SNAPSHOTS_PATH . $snapshotFile, $cleanContent);

                $stmt = $db->prepare("INSERT INTO snapshots (site_id, content_hash, snapshot_file) VALUES (?, ?, ?)");
                $stmt->execute([$siteId, $hash, $snapshotFile]);

                // Mettre à jour la date de vérification
                $stmt = $db->prepare("UPDATE sites SET last_check = datetime('now') WHERE id = ?");
                $stmt->execute([$siteId]);

                header('Location: index.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter un site - Change Detection</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Ajouter un site</h1>
            <a href="index.php" class="back-link">&larr; Retour</a>
        </header>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="form">
            <div class="form-group">
                <label for="url">URL à surveiller *</label>
                <input type="url" id="url" name="url" required
                       placeholder="https://exemple.com/page-a-surveiller"
                       value="<?= htmlspecialchars($_POST['url'] ?? '') ?>">
                <small>L'URL complète de la page à surveiller</small>
            </div>

            <div class="form-group">
                <label for="name">Nom (optionnel)</label>
                <input type="text" id="name" name="name"
                       placeholder="Ex: Taux prêt immobilier Banque X"
                       value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
                <small>Un nom pour identifier facilement ce site</small>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Ajouter et capturer</button>
                <a href="index.php" class="btn btn-secondary">Annuler</a>
            </div>
        </form>
    </div>
</body>
</html>
