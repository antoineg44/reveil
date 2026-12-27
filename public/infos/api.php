<?php

require_once __DIR__ . '/config.php';

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

if (!is_dir(NEWS_DIR)) {
    mkdir(NEWS_DIR, 0755, true);
}

function output($data, $status = 200) {
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );

    exit;
}

// Récupération HTTP
function requestUrl($url) {

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 180,
        CURLOPT_USERAGENT => 'ActualitesAPI/1.0'
    ]);

    $result = curl_exec($ch);

$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);

curl_close($ch);

if ($result === false) {

    error_log("Erreur cURL : " . $error);

    return false;
}

if ($status !== 200) {

    error_log("Erreur HTTP $status sur : $url");

    return false;
}

return $result;

}

// Lecture du catalogue
function loadNews() {

    if (!file_exists(NEWS_JSON)) {
        return [];
    }

    return json_decode(
        file_get_contents(NEWS_JSON),
        true
    ) ?: [];
}

// Sauvegarde du catalogue
function saveNews($news) {

    $result = file_put_contents(
        NEWS_JSON,
        json_encode(
            $news,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        ),
        LOCK_EX
    );

    if ($result === false) {
        throw new RuntimeException(
            "Impossible d'enregistrer le catalogue actualites.json."
        );
    }
}


// Suppression des anciens fichiers
function cleanOldNews() {

    $news = loadNews();
    $limit = time() - RETENTION;

    foreach ($news as $id => $item) {

        $date = strtotime($item['published_at']);

        if (!$date || $date < $limit) {

            $file = NEWS_DIR . '/' . basename(
                $item['filename']
            );

            if (is_file($file)) {
                unlink($file);
            }

            unset($news[$id]);
        }
    }

    // Nettoyage des éventuels fichiers orphelins
    foreach (glob(NEWS_DIR . '/*') as $file) {

        if (!is_file($file)) {
            continue;
        }

        if (filemtime($file) < $limit) {
            unlink($file);
        }
    }

    saveNews($news);

    return $news;
}

// URL publique du MP3
function audioUrl($id) {

    return '/api/index.php?route=audio&id='
        . rawurlencode($id);
}

// Recherche du dernier journal
function refreshNews() {

    global $feeds;

    $now = time();
    $candidates = [];

    foreach ($feeds as $name => $url) {

        $content = requestUrl($url);

        if (!$content) {
            continue;
        }

        libxml_use_internal_errors(true);

        $xml = simplexml_load_string($content);

        if (!$xml) {
            continue;
        }

        foreach ($xml->channel->item as $item) {

            $date = strtotime((string)$item->pubDate);

            if (!$date) {
                continue;
            }

            $age = $now - $date;

            if ($age < 0 || $age > MAX_AGE) {
                continue;
            }

            $audio = (string)$item->enclosure['url'];

            if (!$audio) {
                continue;
            }

            $candidates[] = [
                'title' => (string)$item->title,
                'source' => $name,
                'date' => $date,
                'audio' => $audio
            ];
        }
    }

    if (!$candidates) {
        return false;
    }

    usort($candidates, fn($a, $b) =>
        $b['date'] <=> $a['date']
    );

    $episode = $candidates[0];

    $id = 'journal_' . date(
        'Y-m-d_H-i',
        $episode['date']
    );

    $filename = $id . '.mp3';
    $filepath = NEWS_DIR . '/' . $filename;

    if (!file_exists($filepath)) {

    // Vérification des droits d'écriture
    if (!is_writable(NEWS_DIR)) {
        error_log("Dossier non accessible en écriture : " . NEWS_DIR);

        throw new RuntimeException(
            "Le dossier de stockage n'est pas accessible en écriture."
        );
    }

    // Téléchargement
    $audio = requestUrl($episode['audio']);

    if ($audio === false) {
        throw new RuntimeException(
            "Impossible de récupérer le fichier audio distant."
        );
    }

    if (strlen($audio) < 10000) {
        throw new RuntimeException(
            "Le fichier audio reçu est vide ou trop petit."
        );
    }

    // Écriture temporaire
    $tmpFile = $filepath . '.tmp';

    $written = file_put_contents(
        $tmpFile,
        $audio,
        LOCK_EX
    );

    if ($written === false || $written !== strlen($audio)) {

        @unlink($tmpFile);

        throw new RuntimeException(
            "Impossible d'écrire le fichier MP3 sur le serveur. Vérifiez les permissions."
        );
    }

    // Vérification du fichier
    if (!is_file($tmpFile) || filesize($tmpFile) < 10000) {

        @unlink($tmpFile);

        throw new RuntimeException(
            "Le fichier MP3 enregistré est invalide."
        );
    }

    // Renommage final
    if (!rename($tmpFile, $filepath)) {

        @unlink($tmpFile);

        throw new RuntimeException(
            "Impossible de finaliser l'enregistrement du MP3."
        );
    }
}


    $news = loadNews();

    $news[$id] = [
        'id' => $id,
        'title' => $episode['title'],
        'source' => $episode['source'],
        'published_at' => date(
            DATE_ATOM,
            $episode['date']
        ),
        'filename' => $filename,
        'size' => filesize($filepath)
    ];

    saveNews($news);

    return $news[$id];
}

// Nettoyage automatique
cleanOldNews();

// Routage
$route = $_GET['route'] ?? 'latest';

// Dernier journal
if ($route === 'latest') {

    $news = array_values(loadNews());

    if (!$news) {
        output([
            'error' => 'Aucun journal disponible'
        ], 404);
    }

    usort($news, fn($a, $b) =>
        strtotime($b['published_at'])
        <=> strtotime($a['published_at'])
    );

    $latest = $news[0];

    $latest['audio_url'] = audioUrl($latest['id']);

    output($latest);
}

// Liste des journaux
if ($route === 'list') {

    $news = array_values(loadNews());

    usort($news, fn($a, $b) =>
        strtotime($b['published_at'])
        <=> strtotime($a['published_at'])
    );

    foreach ($news as &$item) {
        $item['audio_url'] = audioUrl($item['id']);
    }

    output([
        'count' => count($news),
        'episodes' => $news
    ]);
}

// Lecture audio
if ($route === 'audio') {

    $id = $_GET['id'] ?? '';

    if (!preg_match('/^journal_[0-9_-]+$/', $id)) {
        output(['error' => 'Identifiant invalide'], 400);
    }

    $news = loadNews();

    if (!isset($news[$id])) {
        output(['error' => 'Journal introuvable'], 404);
    }

    $file = NEWS_DIR . '/' .
        basename($news[$id]['filename']);

    if (!is_file($file)) {
        output(['error' => 'Fichier absent'], 404);
    }

    header_remove('Content-Type');
    header('Content-Type: audio/mpeg');
    header('Content-Length: ' . filesize($file));
    header('Accept-Ranges: bytes');

    readfile($file);
    exit;
}

// Actualisation
if ($route === 'refresh') {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        output(['error' => 'Méthode POST requise'], 405);
    }

    try {

        $result = refreshNews();

        if (!$result) {
            output([
                'success' => false,
                'error' => 'Aucun nouveau journal trouvé.'
            ], 404);
        }

        $result['audio_url'] = audioUrl($result['id']);

        output([
            'success' => true,
            'episode' => $result
        ]);

    } catch (Throwable $e) {

        error_log('Actualités API : ' . $e->getMessage());

        output([
            'success' => false,
            'error' => $e->getMessage()
        ], 500);
    }
}


output(['error' => 'Endpoint inconnu'], 404);
