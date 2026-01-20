<?php
/**
 * Classe de comparaison de textes - Diff mot par mot
 */

class TextDiff {

    // Limite de mots pour éviter dépassement mémoire (LCS = O(n*m))
    // 500 mots max = matrice 250k cellules, compatible hébergement mutualisé
    const MAX_WORDS = 500;

    /**
     * Compare deux textes mot par mot et retourne un HTML avec diff inline
     */
    public static function compare(string $old, string $new): array {
        // Normaliser les espaces
        $old = preg_replace('/\s+/', ' ', trim($old));
        $new = preg_replace('/\s+/', ' ', trim($new));

        // Découper en mots
        $oldWords = self::tokenize($old);
        $newWords = self::tokenize($new);

        // Limiter le nombre de mots pour éviter dépassement mémoire
        if (count($oldWords) > self::MAX_WORDS) {
            $oldWords = array_slice($oldWords, 0, self::MAX_WORDS);
        }
        if (count($newWords) > self::MAX_WORDS) {
            $newWords = array_slice($newWords, 0, self::MAX_WORDS);
        }

        // Calculer le diff avec LCS
        return self::computeLCS($oldWords, $newWords);
    }

    /**
     * Découpe le texte en tokens (mots + ponctuation)
     */
    private static function tokenize(string $text): array {
        // Séparer les mots tout en gardant la ponctuation attachée
        preg_match_all('/\S+/', $text, $matches);
        return $matches[0];
    }

    /**
     * Algorithme LCS pour trouver les différences mot par mot
     */
    private static function computeLCS(array $old, array $new): array {
        $oldLen = count($old);
        $newLen = count($new);

        // Matrice LCS
        $lcs = [];
        for ($i = 0; $i <= $oldLen; $i++) {
            $lcs[$i] = array_fill(0, $newLen + 1, 0);
        }

        // Remplir la matrice
        for ($i = 1; $i <= $oldLen; $i++) {
            for ($j = 1; $j <= $newLen; $j++) {
                if (self::wordsMatch($old[$i - 1], $new[$j - 1])) {
                    $lcs[$i][$j] = $lcs[$i - 1][$j - 1] + 1;
                } else {
                    $lcs[$i][$j] = max($lcs[$i - 1][$j], $lcs[$i][$j - 1]);
                }
            }
        }

        // Reconstruire le diff en remontant la matrice
        $diff = [];
        $i = $oldLen;
        $j = $newLen;

        while ($i > 0 || $j > 0) {
            if ($i > 0 && $j > 0 && self::wordsMatch($old[$i - 1], $new[$j - 1])) {
                array_unshift($diff, [
                    'type' => 'unchanged',
                    'content' => $new[$j - 1]
                ]);
                $i--;
                $j--;
            } elseif ($j > 0 && ($i === 0 || $lcs[$i][$j - 1] >= $lcs[$i - 1][$j])) {
                array_unshift($diff, [
                    'type' => 'added',
                    'content' => $new[$j - 1]
                ]);
                $j--;
            } else {
                array_unshift($diff, [
                    'type' => 'removed',
                    'content' => $old[$i - 1]
                ]);
                $i--;
            }
        }

        return $diff;
    }

    /**
     * Compare deux mots (insensible à la casse pour plus de flexibilité)
     */
    private static function wordsMatch(string $a, string $b): bool {
        return $a === $b;
    }

    /**
     * Génère un HTML avec les différences surlignées inline
     */
    public static function toInlineHtml(array $diff): string {
        $html = '';

        foreach ($diff as $item) {
            $content = htmlspecialchars($item['content']);

            switch ($item['type']) {
                case 'added':
                    $html .= '<ins class="diff-added">' . $content . '</ins> ';
                    break;
                case 'removed':
                    $html .= '<del class="diff-removed">' . $content . '</del> ';
                    break;
                default:
                    $html .= '<span class="diff-unchanged">' . $content . '</span> ';
            }
        }

        return trim($html);
    }

    /**
     * Génère un HTML compact montrant uniquement les modifications (ancien → nouveau)
     */
    public static function toCompactHtml(array $diff, int $contextWords = 5): string {
        $changes = [];
        $currentGroup = null;
        $unchangedBuffer = [];
        $diffLen = count($diff);

        for ($i = 0; $i < $diffLen; $i++) {
            $item = $diff[$i];

            if ($item['type'] === 'unchanged') {
                if ($currentGroup !== null) {
                    // Fin d'un groupe de changements
                    $currentGroup['contextAfter'] = [];
                    for ($j = $i; $j < min($i + $contextWords, $diffLen); $j++) {
                        if ($diff[$j]['type'] === 'unchanged') {
                            $currentGroup['contextAfter'][] = $diff[$j]['content'];
                        } else {
                            break;
                        }
                    }
                    $changes[] = $currentGroup;
                    $currentGroup = null;
                }
                $unchangedBuffer[] = $item['content'];
                if (count($unchangedBuffer) > $contextWords) {
                    array_shift($unchangedBuffer);
                }
            } else {
                if ($currentGroup === null) {
                    $currentGroup = [
                        'contextBefore' => $unchangedBuffer,
                        'removed' => [],
                        'added' => [],
                        'contextAfter' => []
                    ];
                }
                if ($item['type'] === 'removed') {
                    $currentGroup['removed'][] = $item['content'];
                } else {
                    $currentGroup['added'][] = $item['content'];
                }
            }
        }

        // Dernier groupe
        if ($currentGroup !== null) {
            $changes[] = $currentGroup;
        }

        if (empty($changes)) {
            return '<p class="no-changes">Aucun changement detecte.</p>';
        }

        $html = '';
        foreach ($changes as $change) {
            $html .= '<div class="change-block">';

            // Contexte avant
            if (!empty($change['contextBefore'])) {
                $html .= '<span class="context">...' . htmlspecialchars(implode(' ', $change['contextBefore'])) . '</span> ';
            }

            // Afficher le changement de manière compacte
            $removed = implode(' ', $change['removed']);
            $added = implode(' ', $change['added']);

            if (!empty($removed) && !empty($added)) {
                // Remplacement : ancien → nouveau
                $html .= '<span class="diff-replacement">';
                $html .= '<del class="diff-removed">' . htmlspecialchars($removed) . '</del>';
                $html .= '<span class="diff-arrow"> → </span>';
                $html .= '<ins class="diff-added">' . htmlspecialchars($added) . '</ins>';
                $html .= '</span> ';
            } elseif (!empty($removed)) {
                // Suppression seule
                $html .= '<del class="diff-removed">' . htmlspecialchars($removed) . '</del> ';
            } elseif (!empty($added)) {
                // Ajout seul
                $html .= '<ins class="diff-added">' . htmlspecialchars($added) . '</ins> ';
            }

            // Contexte après
            if (!empty($change['contextAfter'])) {
                $html .= '<span class="context">' . htmlspecialchars(implode(' ', $change['contextAfter'])) . '...</span>';
            }

            $html .= '</div>';
        }

        return $html;
    }

    /**
     * Retourne uniquement les changements groupés par contexte
     */
    public static function getChangesWithContext(array $diff, int $contextWords = 5): array {
        $changes = [];
        $currentChange = null;
        $buffer = [];

        foreach ($diff as $index => $item) {
            if ($item['type'] !== 'unchanged') {
                // On a trouvé un changement
                if ($currentChange === null) {
                    // Nouveau groupe de changements - ajouter le contexte avant
                    $contextBefore = [];
                    for ($i = max(0, $index - $contextWords); $i < $index; $i++) {
                        if (isset($diff[$i]) && $diff[$i]['type'] === 'unchanged') {
                            $contextBefore[] = $diff[$i]['content'];
                        }
                    }
                    $currentChange = [
                        'before' => implode(' ', $contextBefore),
                        'changes' => [],
                        'after' => ''
                    ];
                }
                $currentChange['changes'][] = $item;
            } else {
                // Mot inchangé
                if ($currentChange !== null) {
                    // On est après un changement - collecter le contexte après
                    $buffer[] = $item['content'];
                    if (count($buffer) >= $contextWords) {
                        $currentChange['after'] = implode(' ', $buffer);
                        $changes[] = $currentChange;
                        $currentChange = null;
                        $buffer = [];
                    }
                }
            }
        }

        // Dernier changement en cours
        if ($currentChange !== null) {
            $currentChange['after'] = implode(' ', $buffer);
            $changes[] = $currentChange;
        }

        return $changes;
    }

    /**
     * Compte les ajouts et suppressions
     */
    public static function getStats(array $diff): array {
        $added = 0;
        $removed = 0;

        foreach ($diff as $item) {
            if ($item['type'] === 'added') $added++;
            if ($item['type'] === 'removed') $removed++;
        }

        return [
            'added' => $added,
            'removed' => $removed,
            'total_changes' => $added + $removed
        ];
    }

    /**
     * Génère un résumé des changements avec contexte
     */
    public static function toChangeSummaryHtml(array $diff, int $contextWords = 8): string {
        $changes = self::getChangesWithContext($diff, $contextWords);

        if (empty($changes)) {
            return '<p class="no-changes">Aucun changement détecté.</p>';
        }

        $html = '';
        foreach ($changes as $change) {
            $html .= '<div class="change-block">';

            // Contexte avant (en gris)
            if (!empty($change['before'])) {
                $html .= '<span class="context">...' . htmlspecialchars($change['before']) . '</span> ';
            }

            // Les changements
            foreach ($change['changes'] as $item) {
                $content = htmlspecialchars($item['content']);
                if ($item['type'] === 'removed') {
                    $html .= '<del class="diff-removed">' . $content . '</del> ';
                } else {
                    $html .= '<ins class="diff-added">' . $content . '</ins> ';
                }
            }

            // Contexte après (en gris)
            if (!empty($change['after'])) {
                $html .= '<span class="context">' . htmlspecialchars($change['after']) . '...</span>';
            }

            $html .= '</div>';
        }

        return $html;
    }

    /**
     * Génère le HTML pour la vue "Avant" (texte original avec suppressions surlignées)
     */
    public static function toBeforeHtml(array $diff): string {
        $html = '';
        foreach ($diff as $item) {
            $content = htmlspecialchars($item['content']);
            if ($item['type'] === 'removed') {
                $html .= '<del class="diff-removed">' . $content . '</del> ';
            } elseif ($item['type'] === 'unchanged') {
                $html .= $content . ' ';
            }
            // On ignore les 'added' dans la vue "Avant"
        }
        return trim($html);
    }

    /**
     * Génère le HTML pour la vue "Après" (nouveau texte avec ajouts surlignés)
     */
    public static function toAfterHtml(array $diff): string {
        $html = '';
        foreach ($diff as $item) {
            $content = htmlspecialchars($item['content']);
            if ($item['type'] === 'added') {
                $html .= '<ins class="diff-added">' . $content . '</ins> ';
            } elseif ($item['type'] === 'unchanged') {
                $html .= $content . ' ';
            }
            // On ignore les 'removed' dans la vue "Après"
        }
        return trim($html);
    }
}
