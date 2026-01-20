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

    // Décoder les entités HTML des anciens snapshots
    $content1 = html_entity_decode($content1, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $content2 = html_entity_decode($content2, ENT_QUOTES | ENT_HTML5, 'UTF-8');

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
            <a href="index.php" class="back-link">&larr; Retour</a>
            <h1>Comparaison</h1>
            <p><?= htmlspecialchars($site['name'] ?: $site['url']) ?></p>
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

                <!-- Vue principale : modifications avec contexte -->
                <div class="diff-container">
                    <h3>Modifications detectees</h3>
                    <p class="diff-legend">
                        <span class="legend-item"><del class="diff-removed">supprime</del></span>
                        <span class="legend-item"><ins class="diff-added">ajoute</ins></span>
                        <span class="legend-item"><span class="context">...contexte...</span></span>
                    </p>
                    <div class="changes-summary">
                        <?= TextDiff::toChangeSummaryHtml($diff, 8) ?>
                    </div>
                </div>

                <!-- Texte complet avec mots modifiés surlignés -->
                <div class="diff-container">
                    <h3>Texte complet</h3>
                    <div class="diff-unified">
                        <?= TextDiff::toInlineHtml($diff) ?>
                    </div>
                </div>

                <!-- Vue côte-à-côte texte avec couleurs -->
                <div class="diff-container">
                    <h3>Comparaison cote a cote</h3>
                    <div class="content-panels">
                        <div class="panel panel-before">
                            <h4>Avant (<?= date('d/m/Y H:i', strtotime($snapshot1['created_at'])) ?>)</h4>
                            <div class="content-box"><?= TextDiff::toBeforeHtml($diff) ?></div>
                        </div>
                        <div class="panel panel-after">
                            <h4>Après (<?= date('d/m/Y H:i', strtotime($snapshot2['created_at'])) ?>)</h4>
                            <div class="content-box"><?= TextDiff::toAfterHtml($diff) ?></div>
                        </div>
                    </div>
                </div>

            <?php endif; ?>

            <!-- Screenshot actuel de la page (via thum.io) -->
            <div class="diff-container">
                <h3>Screenshot actuel</h3>
                <div class="screenshot-single">
                    <div class="screenshot-container">
                        <img src="<?= getScreenshotUrl($site['url']) ?>" alt="Screenshot actuel" class="screenshot-img" loading="lazy">
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
