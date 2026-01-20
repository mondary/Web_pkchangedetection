<?php
require_once 'config.php';
require_once 'diff.php';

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

// Récupérer tous les sites avec leurs 2 derniers snapshots
$sites = $db->query("
    SELECT s.*,
           (SELECT COUNT(*) FROM snapshots WHERE site_id = s.id) as snapshot_count
    FROM sites s
    ORDER BY s.last_change DESC, s.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Pour chaque site avec changements, récupérer un aperçu du diff
function getChangePreview($db, $siteId) {
    $stmt = $db->prepare("SELECT * FROM snapshots WHERE site_id = ? ORDER BY created_at DESC LIMIT 2");
    $stmt->execute([$siteId]);
    $snapshots = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($snapshots) < 2) return null;

    $file1 = SNAPSHOTS_PATH . $snapshots[1]['snapshot_file'];
    $file2 = SNAPSHOTS_PATH . $snapshots[0]['snapshot_file'];

    // Vérifier que les fichiers existent
    if (!file_exists($file1) || !file_exists($file2)) return null;

    // Limiter la lecture à 50KB max pour l'aperçu
    $maxSize = 50000;
    $content1 = file_get_contents($file1, false, null, 0, $maxSize);
    $content2 = file_get_contents($file2, false, null, 0, $maxSize);

    $content1 = html_entity_decode($content1, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $content2 = html_entity_decode($content2, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $diff = TextDiff::compare($content1, $content2);

    // Extraire les premiers changements (max 3)
    $changes = [];
    $count = 0;
    $i = 0;
    $diffLen = count($diff);

    while ($i < $diffLen && $count < 3) {
        if ($diff[$i]['type'] !== 'unchanged') {
            $removed = [];
            $added = [];

            while ($i < $diffLen && $diff[$i]['type'] !== 'unchanged') {
                if ($diff[$i]['type'] === 'removed') {
                    $removed[] = $diff[$i]['content'];
                } else {
                    $added[] = $diff[$i]['content'];
                }
                $i++;
            }

            $changes[] = [
                'removed' => implode(' ', $removed),
                'added' => implode(' ', $added)
            ];
            $count++;
        }
        $i++;
    }

    return $changes;
}

$sitesCount = count($sites);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Detection</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <header class="home-header">
            <div class="logo">
                <h1>Change Detection</h1>
                <span class="tagline">Surveillez les modifications de vos pages web</span>
            </div>
            <div class="header-actions">
                <a href="check.php" class="btn btn-secondary">Tout verifier</a>
                <a href="add.php" class="btn btn-primary">+ Ajouter</a>
            </div>
        </header>

        <?php if (empty($sites)): ?>
            <div class="empty-state">
                <div class="empty-icon">🔍</div>
                <h2>Aucun site surveille</h2>
                <p>Commencez par ajouter une URL a surveiller</p>
                <a href="add.php" class="btn btn-primary">+ Ajouter un site</a>
            </div>
        <?php else: ?>
            <div class="sites-list-new">
                <?php foreach ($sites as $site):
                    $hasChanges = $site['last_change'] !== null;
                    $siteName = $site['name'] ?: parse_url($site['url'], PHP_URL_HOST);
                    $preview = $hasChanges ? getChangePreview($db, $site['id']) : null;
                ?>
                <div class="site-card-new <?= $hasChanges ? 'has-changes' : '' ?>" <?php if ($site['snapshot_count'] >= 2): ?>onclick="window.location='compare.php?id=<?= $site['id'] ?>'" style="cursor:pointer"<?php endif; ?>>
                    <div class="site-header">
                        <div class="site-thumb">
                            <img src="https://image.thum.io/get/width/120/<?= htmlspecialchars($site['url']) ?>" alt="Apercu" loading="lazy">
                        </div>
                        <div class="site-info-new">
                            <div class="site-name-new"><?= htmlspecialchars($siteName) ?></div>
                            <a href="<?= htmlspecialchars($site['url']) ?>" target="_blank" class="site-url-small" onclick="event.stopPropagation()">
                                <?= htmlspecialchars($site['url']) ?>
                            </a>
                            <div class="site-snapshots"><?= $site['snapshot_count'] ?> snapshot<?= $site['snapshot_count'] > 1 ? 's' : '' ?></div>
                        </div>
                        <div class="site-status-new">
                            <?php if ($hasChanges): ?>
                                <span class="status-badge status-changed">Modifie le <?= date('d/m H:i', strtotime($site['last_change'])) ?></span>
                            <?php elseif ($site['snapshot_count'] > 0): ?>
                                <span class="status-badge status-ok">OK</span>
                                <?php if ($site['last_check']): ?>
                                    <div class="last-check"><?= date('d/m H:i', strtotime($site['last_check'])) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="status-badge status-new">Nouveau</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($preview && !empty($preview)): ?>
                    <div class="changes-preview">
                        <?php foreach ($preview as $change): ?>
                            <div class="change-item">
                                <?php if ($change['removed'] && $change['added']): ?>
                                    <del><?= htmlspecialchars(mb_substr($change['removed'], 0, 50)) ?><?= mb_strlen($change['removed']) > 50 ? '...' : '' ?></del>
                                    <span class="arrow">→</span>
                                    <ins><?= htmlspecialchars(mb_substr($change['added'], 0, 50)) ?><?= mb_strlen($change['added']) > 50 ? '...' : '' ?></ins>
                                <?php elseif ($change['removed']): ?>
                                    <del><?= htmlspecialchars(mb_substr($change['removed'], 0, 80)) ?><?= mb_strlen($change['removed']) > 80 ? '...' : '' ?></del>
                                <?php else: ?>
                                    <ins><?= htmlspecialchars(mb_substr($change['added'], 0, 80)) ?><?= mb_strlen($change['added']) > 80 ? '...' : '' ?></ins>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <div class="site-actions-new" onclick="event.stopPropagation()">
                        <?php if ($site['snapshot_count'] >= 2): ?>
                            <a href="compare.php?id=<?= $site['id'] ?>" class="btn-diff">Voir les differences</a>
                        <?php endif; ?>
                        <div class="mini-actions">
                            <a href="check.php?id=<?= $site['id'] ?>" class="btn-icon" title="Verifier">↻</a>
                            <a href="index.php?delete=<?= $site['id'] ?>" class="btn-icon btn-icon-danger" title="Supprimer" onclick="event.stopPropagation(); return confirm('Supprimer ce site ?')">✕</a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
