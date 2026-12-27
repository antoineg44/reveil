<?php date_default_timezone_set('Europe/Paris'); // URL absolue de l'API 
$apiUrl = 'https://reveil.partitions.ovh/saints/api.php';
$date = $_GET['date'] ?? date('Y-m-d'); // Validation de la date 
$dateObj = DateTime::createFromFormat('!Y-m-d', $date);
if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
    $date = date('Y-m-d');
} // Construction de l'URL 
$url = $apiUrl . '?date=' . urlencode($date); // Appel HTTP avec CURL 
$start = microtime(true);
$ch = curl_init();
curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'SaintDuJourDashboard/1.0']);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);
$duration = round((microtime(true) - $start) * 1000);
$data = null;
$error = null;
if ($response === false) {
    $error = "Erreur CURL : " . $curlError;
} else {
    $data = json_decode($response, true);
    if ($httpCode !== 200) {
        $error = $data['error'] ?? 'Erreur HTTP : ' . $httpCode;
        if (!empty($data['details'])) {
            $error .= ' - ' . $data['details'];
        }
    } elseif (!isset($data['saint'])) {
        $error = "La réponse JSON ne contient pas les données du saint.";
    }
}
$success = !$error && $httpCode === 200; // Protection HTML 
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
} ?>

<!DOCTYPE html>

<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Saint du jour - Tableau de bord API</title>

    <style>
        :root {
            --primary: #635bdb;
            --background: #f4f5fa;
            --card: #ffffff;
            --text: #25263a;
            --muted: #77798c;
            --success: #16a36a;
            --danger: #dc4545;
            --border: #e8e9f0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: var(--background);
            color: var(--text);
        }

        header {
            background: linear-gradient(135deg, #5149c8, #8378ed);
            color: white;
            padding: 35px 20px;
        }

        .header-content {
            max-width: 1150px;
            margin: auto;
        }

        header h1 {
            margin: 0 0 10px;
            font-size: 28px;
        }

        header p {
            margin: 0;
            opacity: .85;
        }

        .container {
            max-width: 1150px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .card {
            background: var(--card);
            border-radius: 14px;
            padding: 25px;
            margin-bottom: 22px;
            box-shadow: 0 3px 15px rgba(0, 0, 0, .04);
        }

        .card h2 {
            margin-top: 0;
            font-size: 19px;
        }

        .search-form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: end;
        }

        .form-group {
            flex: 1;
            min-width: 200px;
        }

        label {
            display: block;
            font-size: 13px;
            color: var(--muted);
            margin-bottom: 8px;
        }

        input[type="date"] {
            width: 100%;
            padding: 13px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 15px;
        }

        button,
        .button {
            border: none;
            border-radius: 8px;
            padding: 14px 22px;
            background: var(--primary);
            color: white;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        button:hover,
        .button:hover {
            opacity: .85;
        }

        .status-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 15px;
        }

        .status-item {
            background: #f8f8fc;
            padding: 18px;
            border-radius: 10px;
        }

        .status-label {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 10px;
        }

        .status-value {
            font-size: 20px;
            font-weight: bold;
        }

        .success {
            color: var(--success);
        }

        .danger {
            color: var(--danger);
        }

        .saint-name {
            font-size: 30px;
            color: var(--primary);
            margin: 15px 0;
        }

        .description {
            color: var(--muted);
            line-height: 1.7;
        }

        .resume {
            background: #f3f1ff;
            border-left: 4px solid var(--primary);
            padding: 18px;
            border-radius: 6px;
            line-height: 1.7;
            margin: 20px 0;
        }

        .biography {
            line-height: 1.8;
            white-space: normal;
            color: #55576b;
        }

        pre {
            background: #202133;
            color: #b7f5cb;
            padding: 20px;
            border-radius: 10px;
            overflow-x: auto;
            font-size: 13px;
            line-height: 1.6;
        }

        .error-box {
            background: #fff0f0;
            color: var(--danger);
            border: 1px solid #ffd1d1;
            padding: 18px;
            border-radius: 10px;
        }

        .source {
            color: var(--muted);
            font-size: 13px;
        }

        footer {
            text-align: center;
            color: var(--muted);
            padding: 25px;
            font-size: 12px;
        }

        @media(max-width:600px) {
            header h1 {
                font-size: 23px;
            }

            .saint-name {
                font-size: 24px;
            }

            .card {
                padding: 18px;
            }

            button {
                width: 100%;
            }
        }
    </style>

</head>

<body>

    <header>

        <div class="header-content">

            <h1>✝️ Saint du jour</h1>

            <p>Tableau de bord de contrôle et de visualisation de l'API Nominis</p>

        </div>


    </header>

    <div class="container">

        <!-- RECHERCHE -->

        <div class="card">

            <h2>📅 Tester une date</h2>

            <form method="GET" class="search-form">

                <div class="form-group">

                    <label for="date">Date à consulter</label>

                    <input
                        type="date"
                        id="date"
                        name="date"
                        value="<?= e($date) ?>"
                        required>

                </div>

                <button type="submit">
                    Rechercher
                </button>

            </form>

        </div>


        <!-- STATUT API -->

        <div class="card">

            <h2>📡 État de l'API</h2>

            <div class="status-grid">

                <div class="status-item">

                    <div class="status-label">Statut</div>

                    <div class="status-value <?= $success ? 'success' : 'danger' ?>">

                        <?= $success ? '● En ligne' : '● Erreur' ?>

                    </div>

                </div>

                <div class="status-item">

                    <div class="status-label">Code HTTP</div>

                    <div class="status-value">

                        <?= e($httpCode ?: 'N/A') ?>

                    </div>

                </div>

                <div class="status-item">

                    <div class="status-label">Temps de réponse</div>

                    <div class="status-value">

                        <?= $duration ?> ms

                    </div>

                </div>

                <div class="status-item">

                    <div class="status-label">Date testée</div>

                    <div class="status-value">

                        <?= e(date('d/m/Y', strtotime($date))) ?>

                    </div>

                </div>

            </div>

        </div>


        <?php if ($success): ?>

            <!-- SAINT -->

            <div class="card">

                <h2>✝️ Saint du jour</h2>

                <div class="saint-name">

                    <?= e($data['saint']['nom'] ?? '') ?>

                </div>

                <div class="description">

                    <?= e($data['saint']['description'] ?? '') ?>

                </div>

                <div class="resume">

                    <strong>📝 Résumé</strong>

                    <p>

                        <?= e($data['saint']['resume'] ?? '') ?>

                    </p>

                </div>

            </div>

            <!-- LECTEUR AUDIO -->

<div class="card">

    <h2>🎧 Écouter le saint du jour</h2>

    <?php if (!empty($data['audio']['disponible'])): ?>

        <p class="description">
            Découvrez la vie de <?= e($data['saint']['nom']) ?>
            racontée par notre voix française.
        </p>

        <audio controls preload="metadata" style="width:100%;">

            <source
                src="<?= e($data['audio']['url']) ?>?v=<?= time() ?>"
                type="audio/mpeg"
            >

            Votre navigateur ne supporte pas la lecture audio.

        </audio>

        <br><br>

        <a
            href="<?= e($data['audio']['url']) ?>"
            class="button"
            download
        >
            ⬇ Télécharger le MP3
        </a>

        <p class="source">
            Format MP3 ·
            <?= round(($data['audio']['taille'] ?? 0) / 1024) ?> Ko
        </p>

    <?php else: ?>

        <div class="error-box">

            L'enregistrement audio n'est pas disponible.

            <?php if (!empty($data['audio']['erreur'])): ?>
                <br>
                <?= e($data['audio']['erreur']) ?>
            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>



            <!-- BIOGRAPHIE -->

            <div class="card">

                <h2>📖 Biographie complète</h2>

                <div class="biography">

                    <?= nl2br(e($data['saint']['biographie'] ?? '')) ?>

                </div>

            </div>


            <!-- SOURCE -->

            <div class="card">

                <h2>🔗 Source</h2>

                <p class="source">

                    <?= e($data['source'] ?? '') ?>

                </p>

                <?php if (!empty($data['saint']['url'])): ?>

                    <a
                        class="button"
                        href="<?= e($data['saint']['url']) ?>"
                        target="_blank"
                        rel="noopener noreferrer">
                        Consulter sur Nominis ↗
                    </a>

                <?php endif; ?>

            </div>

        <?php else: ?>

            <div class="card">

                <h2>⚠️ Erreur de récupération</h2>

                <div class="error-box">

                    <?= e($error) ?>

                </div>

            </div>

        <?php endif; ?>


        <!-- JSON BRUT -->

        <div class="card">

            <h2>🔍 Réponse JSON brute</h2>

            <p class="source">

                Réponse directement retournée par api.php

            </p>

            <pre><?php

                    if ($response !== false) {

                        $decoded = json_decode($response, true);

                        if ($decoded !== null) {

                            echo e(json_encode(
                                $decoded,
                                JSON_PRETTY_PRINT |
                                    JSON_UNESCAPED_UNICODE |
                                    JSON_UNESCAPED_SLASHES
                            ));
                        } else {

                            echo e($response);
                        }
                    } else {

                        echo 'Aucune réponse disponible.';
                    }

                    ?></pre>

        </div>


        <!-- INFORMATIONS TECHNIQUES -->

        <div class="card">

            <h2>⚙️ Informations techniques</h2>

            <div class="status-grid">

                <div class="status-item">

                    <div class="status-label">API appelée</div>

                    <div class="status-value" style="font-size:14px">

                        <?= e($url) ?>

                    </div>

                </div>

                <div class="status-item">

                    <div class="status-label">Horodatage du test</div>

                    <div class="status-value" style="font-size:14px">

                        <?= date('d/m/Y H:i:s') ?>

                    </div>

                </div>

                <div class="status-item">

                    <div class="status-label">Format</div>

                    <div class="status-value">

                        JSON UTF-8

                    </div>

                </div>

            </div>

        </div>


    </div>

    <footer>

        Saint du jour API · Nominis · Conférence des évêques de France


    </footer>

</body>

</html>