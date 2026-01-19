<?php
require_once 'config.php';

$db = getDB();

// Supprimer un site si demandé
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $stmt = $db->prepare("DELETE FROM sites WHERE id = ?");
    $stmt->execute([$_GET['delete']]);
    $stmt = $db->prepare("DELETE FROM snapshots WHERE site_id = ?");
    $stmt->execute([$_GET['delete']]);
    header('Location: index.php');
    exit;
}

// Récupérer tous les sites
$sites = $db->query("
    SELECT s.*,
           (SELECT COUNT(*) FROM snapshots WHERE site_id = s.id) as snapshot_count
    FROM sites s
    ORDER BY s.last_change DESC, s.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Detection - Surveillance de sites web</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Change Detection</h1>
            <p>Surveillance des modifications de pages web</p>
        </header>

        <div class="actions">
            <a href="add.php" class="btn btn-primary">+ Ajouter un site</a>
            <a href="check.php" class="btn btn-secondary">Vérifier maintenant</a>
        </div>

        <?php if (empty($sites)): ?>
            <div class="empty-state">
                <p>Aucun site surveillé pour le moment.</p>
                <p>Cliquez sur "Ajouter un site" pour commencer.</p>
            </div>
        <?php else: ?>
            <div class="sites-list">
                <?php foreach ($sites as $site): ?>
                    <div class="site-card <?= $site['last_change'] ? 'has-changes' : '' ?>">
                        <div class="site-info">
                            <h3><?= htmlspecialchars($site['name'] ?: parse_url($site['url'], PHP_URL_HOST)) ?></h3>
                            <a href="<?= htmlspecialchars($site['url']) ?>" target="_blank" class="site-url">
                                <?= htmlspecialchars($site['url']) ?>
                            </a>
                            <div class="site-meta">
                                <?php if ($site['last_check']): ?>
                                    <span>Dernière vérification: <?= date('d/m/Y H:i', strtotime($site['last_check'])) ?></span>
                                <?php endif; ?>
                                <?php if ($site['last_change']): ?>
                                    <span class="change-badge">Modifié le <?= date('d/m/Y H:i', strtotime($site['last_change'])) ?></span>
                                <?php endif; ?>
                                <span><?= $site['snapshot_count'] ?> snapshot(s)</span>
                            </div>
                        </div>
                        <div class="site-actions">
                            <?php if ($site['snapshot_count'] >= 2): ?>
                                <a href="compare.php?id=<?= $site['id'] ?>" class="btn btn-small">Voir les différences</a>
                            <?php endif; ?>
                            <a href="check.php?id=<?= $site['id'] ?>" class="btn btn-small btn-secondary">Vérifier</a>
                            <a href="index.php?delete=<?= $site['id'] ?>" class="btn btn-small btn-danger" onclick="return confirm('Supprimer ce site ?')">Supprimer</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <footer>
            <p>Pour une vérification automatique quotidienne, configurez un cron job :</p>
            <code>0 8 * * * php <?= __DIR__ ?>/check.php</code>
        </footer>
    </div>
</body>
</html>
