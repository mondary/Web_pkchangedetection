<?php
require_once 'config.php';
require_once 'diff.php';

$db = getDB();

$siteId = $_GET['id'] ?? null;
if (!$siteId || !is_numeric($siteId)) {
    header('Location: index.php');
    exit;
}

// Récupérer le site
$stmt = $db->prepare("SELECT * FROM sites WHERE id = ?");
$stmt->execute([$siteId]);
$site = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$site) {
    header('Location: index.php');
    exit;
}

// Récupérer tous les snapshots
$stmt = $db->prepare("SELECT * FROM snapshots WHERE site_id = ? ORDER BY created_at DESC");
$stmt->execute([$siteId]);
$snapshots = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Sélection des snapshots à comparer (par défaut: les 2 plus récents)
$snapshot1Id = $_GET['s1'] ?? ($snapshots[1]['id'] ?? null);  // Ancien
$snapshot2Id = $_GET['s2'] ?? ($snapshots[0]['id'] ?? null);  // Nouveau

$snapshot1 = null;
$snapshot2 = null;
$diff = [];
$stats = ['added' => 0, 'removed' => 0, 'total_changes' => 0];

foreach ($snapshots as $s) {
    if ($s['id'] == $snapshot1Id) $snapshot1 = $s;
    if ($s['id'] == $snapshot2Id) $snapshot2 = $s;
}

$content1 = '';
$content2 = '';

if ($snapshot1 && $snapshot2) {
    $content1 = file_get_contents(SNAPSHOTS_PATH . $snapshot1['snapshot_file']);
    $content2 = file_get_contents(SNAPSHOTS_PATH . $snapshot2['snapshot_file']);

    // Calculer le diff mot par mot
    $diff = TextDiff::compare($content1, $content2);
    $stats = TextDiff::getStats($diff);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comparaison - <?= htmlspecialchars($site['name'] ?: $site['url']) ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>Comparaison</h1>
            <p><?= htmlspecialchars($site['name'] ?: $site['url']) ?></p>
            <a href="index.php" class="back-link">&larr; Retour</a>
        </header>

        <?php if (count($snapshots) < 2): ?>
            <div class="alert alert-info">
                Pas assez de snapshots pour comparer. Attendez la prochaine vérification ou cliquez sur "Vérifier" sur la page d'accueil.
            </div>
        <?php else: ?>
            <!-- Sélecteur de snapshots -->
            <form method="GET" class="compare-form">
                <input type="hidden" name="id" value="<?= $siteId ?>">
                <div class="compare-selectors">
                    <div class="form-group">
                        <label>Ancien (avant)</label>
                        <select name="s1" onchange="this.form.submit()">
                            <?php foreach ($snapshots as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= $s['id'] == $snapshot1Id ? 'selected' : '' ?>>
                                    <?= date('d/m/Y H:i', strtotime($s['created_at'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <span class="compare-arrow">&rarr;</span>
                    <div class="form-group">
                        <label>Nouveau (après)</label>
                        <select name="s2" onchange="this.form.submit()">
                            <?php foreach ($snapshots as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= $s['id'] == $snapshot2Id ? 'selected' : '' ?>>
                                    <?= date('d/m/Y H:i', strtotime($s['created_at'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </form>

            <?php if ($stats['total_changes'] === 0): ?>
                <div class="alert alert-success">
                    Aucune différence détectée entre ces deux snapshots.
                </div>
            <?php else: ?>
                <!-- Résumé des changements -->
                <div class="diff-summary">
                    <?php if ($stats['removed'] > 0): ?>
                        <span class="diff-count removed">- <?= $stats['removed'] ?> mot(s) supprimé(s)</span>
                    <?php endif; ?>
                    <?php if ($stats['added'] > 0): ?>
                        <span class="diff-count added">+ <?= $stats['added'] ?> mot(s) ajouté(s)</span>
                    <?php endif; ?>
                </div>

                <!-- Résumé : uniquement les changements avec leur contexte -->
                <div class="diff-container">
                    <h3>Modifications détectées</h3>
                    <p class="diff-legend">
                        <span class="legend-item"><del class="diff-removed">supprimé</del></span>
                        <span class="legend-item"><ins class="diff-added">ajouté</ins></span>
                        <span class="legend-item"><span class="context">...contexte...</span></span>
                    </p>
                    <div class="changes-summary">
                        <?= TextDiff::toChangeSummaryHtml($diff, 6) ?>
                    </div>
                </div>

                <!-- Vue complète avec tout le texte -->
                <details class="diff-details">
                    <summary>Voir le texte complet avec modifications</summary>
                    <div class="diff-container">
                        <div class="diff-unified">
                            <?= TextDiff::toInlineHtml($diff) ?>
                        </div>
                    </div>
                </details>

            <?php endif; ?>

            <!-- Vue côte-à-côte (repliable) -->
            <details class="diff-details">
                <summary>Voir la comparaison côte-à-côte</summary>
                <div class="full-content">
                    <div class="content-panels">
                        <div class="panel">
                            <h4>Avant (<?= date('d/m/Y H:i', strtotime($snapshot1['created_at'])) ?>)</h4>
                            <div class="content-box"><?= nl2br(htmlspecialchars($content1)) ?></div>
                        </div>
                        <div class="panel">
                            <h4>Après (<?= date('d/m/Y H:i', strtotime($snapshot2['created_at'])) ?>)</h4>
                            <div class="content-box"><?= nl2br(htmlspecialchars($content2)) ?></div>
                        </div>
                    </div>
                </div>
            </details>
        <?php endif; ?>
    </div>
</body>
</html>
