<?php

require_once __DIR__ . '/config.php';

date_default_timezone_set('Europe/Paris');

$newsFile = NEWS_JSON;
$newsDir = NEWS_DIR;

if (!is_dir($newsDir)) {
    mkdir($newsDir, 0755, true);
}

function loadNews() {
    global $newsFile;

    if (!file_exists($newsFile)) {
        return [];
    }

    return json_decode(
        file_get_contents($newsFile),
        true
    ) ?: [];
}

function saveNews($news) {
    global $newsFile;

    file_put_contents(
        $newsFile,
        json_encode(
            $news,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        ),
        LOCK_EX
    );
}

function escape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function formatSize($bytes) {

    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' Mo';
    }

    return round($bytes / 1024, 2) . ' Ko';
}

function formatDuration($file) {

    if (!is_file($file)) {
        return '--:--';
    }

    // Estimation impossible sans analyse du fichier.
    return 'Audio';
}

$message = '';
$error = '';

/*
 * Actions
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    // Actualisation
    if ($action === 'refresh') {

        $scheme = (
            !empty($_SERVER['HTTPS']) &&
            $_SERVER['HTTPS'] !== 'off'
        ) ? 'https' : 'http';

        $url = $scheme . '://' .
            $_SERVER['HTTP_HOST'] .
            '/infos/api.php?route=refresh';

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 240,
            CURLOPT_USERAGENT => 'ActualitesAdmin/1.0'
        ]);

        $result = curl_exec($ch);

        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($result === false) {

            $error = "Erreur de connexion : " . $curlError;

        } else {

            $response = json_decode($result, true);

            if ($httpCode === 200 && !empty($response['success'])) {

                $message = "Journal téléchargé avec succès : " .
                    ($response['episode']['title'] ?? '');

            } else {

                $error = "Erreur HTTP : " . $httpCode;

                if (!empty($response['error'])) {
                    $error .= " - " . $response['error'];
                } else {
                    $error .= " - Réponse serveur : " .
                        substr($result, 0, 500);
                }
            }
        }
    }

    // Suppression
    if ($action === 'delete') {

        $id = $_POST['id'] ?? '';

        $news = loadNews();

        if (isset($news[$id])) {

            $filename = basename($news[$id]['filename']);
            $file = $newsDir . '/' . $filename;

            if (is_file($file)) {
                unlink($file);
            }

            unset($news[$id]);

            saveNews($news);

            $message = 'Journal supprimé.';

        } else {
            $error = 'Journal introuvable.';
        }
    }
}


/*
 * Chargement des données
 */

$news = array_values(loadNews());

usort($news, function($a, $b) {
    return strtotime($b['published_at'])
        <=> strtotime($a['published_at']);
});

$totalSize = 0;
$totalFiles = 0;

foreach ($news as $item) {

    $file = $newsDir . '/' .
        basename($item['filename']);

    if (is_file($file)) {
        $totalSize += filesize($file);
        $totalFiles++;
    }
}

$latest = $news[0] ?? null;

?>

<!DOCTYPE html>
<html lang="fr">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1">

<title>Administration Actualités Audio</title>

<link rel="stylesheet" href="style.css">

</head>

<body>

<header>

    <div>
        <h1>🎧 Actualités Audio</h1>
        <p>Administration des journaux franceinfo</p>
    </div>

    <span class="badge">Administration</span>

</header>

<main>

<?php if ($message): ?>

<div class="alert success">
    ✅ <?= escape($message) ?>
</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="alert error">
    ❌ <?= escape($error) ?>
</div>

<?php endif; ?>


<!-- STATISTIQUES -->

<section class="stats">

    <div class="stat-card">
        <span>Journaux disponibles</span>
        <strong><?= $totalFiles ?></strong>
    </div>

    <div class="stat-card">
        <span>Stockage utilisé</span>
        <strong><?= formatSize($totalSize) ?></strong>
    </div>

    <div class="stat-card">
        <span>Dernier journal</span>
        <strong>
            <?= $latest
                ? date(
                    'd/m H:i',
                    strtotime($latest['published_at'])
                )
                : 'Aucun'
            ?>
        </strong>
    </div>

</section>

<!-- DERNIER JOURNAL -->

<section class="panel">

    <h2>Dernier journal disponible</h2>

    <?php if ($latest): ?>

        <h3><?= escape($latest['title']) ?></h3>

        <p>
            Source : <?= escape($latest['source']) ?>
        </p>

        <p>
            Publié le :
            <?= date(
                'd/m/Y à H:i',
                strtotime($latest['published_at'])
            ) ?>
        </p>

        <?php
        $latestFile = $newsDir . '/' .
            basename($latest['filename']);
        ?>

        <?php if (is_file($latestFile)): ?>

            <audio controls preload="none">
                <source
                    src="./api.php?route=audio&id=<?= urlencode($latest['id']) ?>"
                    type="audio/mpeg">
            </audio>

        <?php endif; ?>

    <?php else: ?>

        <p>Aucun journal disponible.</p>

    <?php endif; ?>

</section>

<!-- ACTIONS -->

<section class="panel">

    <h2>Actions</h2>

    <form method="POST">

        <input type="hidden"
        name="action"
        value="refresh">

        <button class="btn primary">
            ↻ Actualiser les journaux
        </button>

    </form>

</section>

<!-- HISTORIQUE -->

<section class="panel">

    <h2>Historique des téléchargements</h2>

    <?php if (!$news): ?>

        <p>Aucun fichier téléchargé.</p>

    <?php else: ?>

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>Journal</th>
                        <th>Date</th>
                        <th>Taille</th>
                        <th>Écouter</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($news as $item): ?>

                    <?php

                    $file = $newsDir . '/' .
                        basename($item['filename']);

                    $exists = is_file($file);

                    $size = $exists
                        ? formatSize(filesize($file))
                        : 'Absent';

                    ?>

                    <tr>

                        <td>
                            <strong>
                                <?= escape($item['title']) ?>
                            </strong>

                            <small>
                                <?= escape($item['source']) ?>
                            </small>
                        </td>

                        <td>
                            <?= date(
                                'd/m/Y H:i',
                                strtotime($item['published_at'])
                            ) ?>
                        </td>

                        <td><?= $size ?></td>

                        <td>

                            <?php if ($exists): ?>

                                <audio controls preload="none">

                                    <source
                                        src="./api.php?route=audio&id=<?= urlencode($item['id']) ?>"
                                        type="audio/mpeg">

                                </audio>

                            <?php else: ?>

                                Fichier absent

                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if ($exists): ?>

                                <a class="btn download"
                                   href="./api.php?route=audio&id=<?= urlencode($item['id']) ?>"
                                   download="<?= escape($item['filename']) ?>">
                                    Télécharger
                                </a>

                            <?php endif; ?>

                            <form method="POST"
                                  onsubmit="return confirm('Supprimer ce journal ?')">

                                <input type="hidden"
                                       name="action"
                                       value="delete">

                                <input type="hidden"
                                       name="id"
                                       value="<?= escape($item['id']) ?>">

                                <button class="btn danger">
                                    Supprimer
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</section>

</main>

<footer>
    Actualités Audio – Administration
</footer>

</body>
</html>
