<?php

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

date_default_timezone_set('Europe/Paris');

set_time_limit(180);

// ----------------------------------
// CONFIGURATION
// ----------------------------------

$cacheDir = __DIR__ . '/cache/';
$audioDir = __DIR__ . '/audio/';

$cacheDuration = 43200;

// Configuration Piper
$piperPython = '/opt/voix-tts/venv/bin/python';
$piperModel = '/opt/voix-tts/voices/fr_FR-siwis-medium.onnx';
$ffmpeg = '/usr/bin/ffmpeg';

$audioBaseUrl = 'https://reveil.partitions.ovh/saints/audio/';

// ----------------------------------
// DATE
// ----------------------------------

$date = $_GET['date'] ?? date('Y-m-d');

$dateObj = DateTime::createFromFormat('!Y-m-d', $date);

if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {

    http_response_code(400);

    echo json_encode([
        'error' => 'Date invalide. Format attendu : YYYY-MM-DD'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$jour = (int) $dateObj->format('d');
$mois = (int) $dateObj->format('m');
$annee = (int) $dateObj->format('Y');

// ----------------------------------
// DOSSIERS
// ----------------------------------

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}

if (!is_dir($audioDir)) {
    mkdir($audioDir, 0755, true);
}

$cacheFile = $cacheDir . $date . '.json';
$audioFile = $audioDir . $date . '.mp3';

$forceAudio = isset($_GET['force_audio'])
    && $_GET['force_audio'] === '1';

// ----------------------------------
// GENERATION AUDIO
// ----------------------------------

function genererAudio($texte, $date) {

    global $audioDir;
    global $audioFile;
    global $piperPython;
    global $piperModel;
    global $ffmpeg;

    if (!is_dir($audioDir) || !is_writable($audioDir)) {
        return [
            'success' => false,
            'error' => 'Le dossier audio est inaccessible en écriture.'
        ];
    }

    if (!is_file($piperPython) || !is_file($piperModel)) {
        return [
            'success' => false,
            'error' => 'Piper ou son modèle vocal est introuvable.'
        ];
    }

    if (!is_file($ffmpeg)) {
        return [
            'success' => false,
            'error' => 'FFmpeg est introuvable.'
        ];
    }

    $token = bin2hex(random_bytes(6));

    $wavFile = $audioDir . '.tmp-' . $token . '.wav';
    $mp3Temp = $audioDir . '.tmp-' . $token . '.mp3';

    try {

        // ----------------------------------
        // PIPER : GENERATION WAV
        // ----------------------------------

        $command = [
            $piperPython,
            '-m',
            'piper_tts',
            '-m',
            $piperModel,
            '-f',
            $wavFile,
            '--',
            $texte
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];

        $process = proc_open(
            $command,
            $descriptors,
            $pipes
        );

        if (!is_resource($process)) {
            throw new Exception('Impossible de lancer Piper.');
        }

        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        if (
            $exitCode !== 0 ||
            !is_file($wavFile) ||
            filesize($wavFile) === 0
        ) {
            throw new Exception(
                'Erreur de génération Piper : ' . substr($stderr, 0, 1000)
            );
        }

        // ----------------------------------
        // CONVERSION WAV -> MP3
        // ----------------------------------

        $command = [
            $ffmpeg,
            '-hide_banner',
            '-loglevel',
            'error',
            '-y',
            '-i',
            $wavFile,
            '-codec:a',
            'libmp3lame',
            '-b:a',
            '128k',
            $mp3Temp
        ];

        $process = proc_open(
            $command,
            $descriptors,
            $pipes
        );

        if (!is_resource($process)) {
            throw new Exception('Impossible de lancer FFmpeg.');
        }

        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        if (
            $exitCode !== 0 ||
            !is_file($mp3Temp) ||
            filesize($mp3Temp) === 0
        ) {
            throw new Exception(
                'Erreur de conversion MP3 : ' . substr($stderr, 0, 1000)
            );
        }

        // ----------------------------------
        // ENREGISTREMENT FINAL
        // ----------------------------------

        if (!rename($mp3Temp, $audioFile)) {
            throw new Exception('Impossible d\'enregistrer le MP3.');
        }

        return [
            'success' => true,
            'size' => filesize($audioFile)
        ];

    } catch (Throwable $e) {

        return [
            'success' => false,
            'error' => $e->getMessage()
        ];

    } finally {

        if (file_exists($wavFile)) {
            unlink($wavFile);
        }

        if (file_exists($mp3Temp)) {
            unlink($mp3Temp);
        }

    }
}

// ----------------------------------
// LECTURE DU CACHE JSON
// ----------------------------------

$data = null;
$cacheHit = false;

if (
    file_exists($cacheFile) &&
    (time() - filemtime($cacheFile)) < $cacheDuration
) {

    $cached = json_decode(
        file_get_contents($cacheFile),
        true
    );

    if (
        is_array($cached) &&
        !empty($cached['saint']['nom'])
    ) {

        $data = $cached;
        $cacheHit = true;

    }

}

// ----------------------------------
// APPEL NOMINIS SI PAS DE CACHE
// ----------------------------------

if (!$cacheHit) {

    $url = "https://nominis.cef.fr/json/saintdujour.php"
         . "?jour=$jour&mois=$mois&annee=$annee";

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_USERAGENT => 'SaintDuJourAPI/1.0'
    ]);

    $response = curl_exec($ch);

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false || $httpCode !== 200) {

        http_response_code(502);

        echo json_encode([
            'error' => 'Impossible de récupérer les données de Nominis',
            'details' => $curlError
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    $apiData = json_decode($response, true);

    $saint = $apiData['response']['saintdujour'] ?? null;

    if (!$saint || empty($saint['nom'])) {

        http_response_code(404);

        echo json_encode([
            'error' => 'Aucun saint trouvé pour cette date'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    // ----------------------------------
    // NETTOYAGE BIOGRAPHIE
    // ----------------------------------

    $contenu = $saint['contenu'] ?? '';

    $texte = html_entity_decode(
        strip_tags($contenu),
        ENT_QUOTES | ENT_HTML5,
        'UTF-8'
    );

    $texte = preg_replace('/\s+/u', ' ', $texte);
    $texte = trim($texte);

    // ----------------------------------
    // CREATION RESUME
    // ----------------------------------

    $phrases = preg_split(
        '/(?<=[.!?])\s+/u',
        $texte,
        -1,
        PREG_SPLIT_NO_EMPTY
    );

    $resume = implode(' ', array_slice($phrases, 0, 3));

    if (empty($resume)) {
        $resume = $saint['description'] ?? 'Biographie non disponible.';
    }

    if (mb_strlen($resume, 'UTF-8') > 500) {
        $resume = mb_substr($resume, 0, 497, 'UTF-8') . '...';
    }

    // ----------------------------------
    // RESULTAT INITIAL
    // ----------------------------------

    $data = [
        'date' => $date,
        'saint' => [
            'nom' => $saint['nom'],
            'description' => $saint['description'] ?? '',
            'resume' => $resume,
            'biographie' => $texte,
            'url' => $saint['lien'] ?? null
        ],
        'source' => 'Nominis - Conférence des évêques de France'
    ];

}

// ----------------------------------
// PREPARATION NARRATION
// ----------------------------------

$nom = $data['saint']['nom'];

$description = trim(
    $data['saint']['description'] ?? ''
);

$resume = trim(
    $data['saint']['resume'] ?? ''
);

$dateFr = $dateObj->format('d/m/Y');

$texteNarration =
    "Bonjour et bienvenue dans votre rendez-vous quotidien. "

    . "Aujourd'hui, nous sommes le "
    . $dateObj->format('j')
    . " "
    . [
        1 => 'janvier',
        2 => 'février',
        3 => 'mars',
        4 => 'avril',
        5 => 'mai',
        6 => 'juin',
        7 => 'juillet',
        8 => 'août',
        9 => 'septembre',
        10 => 'octobre',
        11 => 'novembre',
        12 => 'décembre'
    ][$mois]
    . ". "

    . "Aujourd'hui, nous célébrons "
    . $nom
    . ". "

    . ($description ? $description . " " : "")

    . ($resume ? $resume . " " : "Sa biographie n'est pas disponible. ")

    . "Merci d'avoir partagé ce moment avec nous. "
    . "À demain pour découvrir un nouveau saint du jour.";

// ----------------------------------
// GENERATION AUDIO
// ----------------------------------

$audioExists = file_exists($audioFile)
    && filesize($audioFile) > 0;

$audioGenerated = false;
$audioError = null;

if (!$audioExists || $forceAudio) {

    $generation = genererAudio(
        $texteNarration,
        $date
    );

    if ($generation['success']) {

        $audioGenerated = true;
        $audioExists = true;

    } else {

        $audioError = $generation['error'];
        $audioExists = false;

    }

}

// ----------------------------------
// AJOUT AUDIO AU JSON
// ----------------------------------

$data['audio'] = [
    'disponible' => $audioExists,
    'format' => 'mp3',
    'url' => $audioExists
        ? $audioBaseUrl . $date . '.mp3'
        : null,
    'genere' => $audioGenerated,
    'taille' => $audioExists
        ? filesize($audioFile)
        : 0
];

if ($audioError) {
    $data['audio']['erreur'] = $audioError;
}

// ----------------------------------
// CACHE JSON
// ----------------------------------

if (!$cacheHit || $audioGenerated || $forceAudio) {

    $json = json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_PRETTY_PRINT
    );

    if ($json !== false) {
        file_put_contents($cacheFile, $json, LOCK_EX);
    }

}

// ----------------------------------
// RESULTAT FINAL
// ----------------------------------

echo json_encode(
    $data,
    JSON_UNESCAPED_UNICODE |
    JSON_UNESCAPED_SLASHES |
    JSON_PRETTY_PRINT
);

?>
