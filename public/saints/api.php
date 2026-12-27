<?php

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

date_default_timezone_set('Europe/Paris');

// ----------------------------------
// CONFIGURATION
// ----------------------------------

$cacheDir = __DIR__ . '/cache/';
$cacheDuration = 43200; // 12 heures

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
// CACHE
// ----------------------------------

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}

$cacheFile = $cacheDir . $date . '.json';

if (
    file_exists($cacheFile) &&
    (time() - filemtime($cacheFile)) < $cacheDuration
) {
    readfile($cacheFile);
    exit;
}

// ----------------------------------
// APPEL API NOMINIS
// ----------------------------------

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

// ----------------------------------
// DECODAGE JSON
// ----------------------------------

$data = json_decode($response, true);

$saint = $data['response']['saintdujour'] ?? null;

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
// CREATION DU RESUME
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

// Limitation à environ 500 caractères
if (mb_strlen($resume, 'UTF-8') > 500) {
    $resume = mb_substr($resume, 0, 497, 'UTF-8') . '...';
}

// ----------------------------------
// RESULTAT FINAL
// ----------------------------------

$result = [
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

// ----------------------------------
// ENREGISTREMENT CACHE
// ----------------------------------

$json = json_encode(
    $result,
    JSON_UNESCAPED_UNICODE |
    JSON_UNESCAPED_SLASHES |
    JSON_PRETTY_PRINT
);

if ($json === false) {
    http_response_code(500);
    echo json_encode(['error' => 'Erreur de génération JSON']);
    exit;
}

file_put_contents($cacheFile, $json, LOCK_EX);

echo $json;

?>
