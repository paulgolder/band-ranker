<?php
// ═══════════════════════════════════════════════════════════════
//  Band Ranker — sync receiver
//  https://github.com/yourusername/band-ranker (update this)
//
//  SETUP: Fill in the config block below, then upload this file
//  to the same folder as band-ranker.html and bands.txt.
//  The database tables are created automatically on first sync.
// ═══════════════════════════════════════════════════════════════

// ── Config — edit these ────────────────────────────────────────
define('DB_HOST',         'localhost');
define('DB_PORT',         3306);
define('DB_NAME',         'your_database_name');
define('DB_USER',         'your_database_user');
define('DB_PASS',         'your_database_password');

// Optional: set a secret token to stop others POSTing to your endpoint.
// If set, the app must send it as the X-Auth-Token header.
// Leave empty to disable auth (fine for private/obscure URLs).
define('AUTH_TOKEN',      '');

// Save a timestamped JSON backup file alongside this script on every sync.
define('BACKUP_ENABLED',  true);
// ──────────────────────────────────────────────────────────────

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Auth-Token');

// Preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST only']);
    exit;
}

// ── Auth check ─────────────────────────────────────────────────
if (AUTH_TOKEN !== '') {
    $token = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    if ($token !== AUTH_TOKEN) {
        http_response_code(403);
        echo json_encode(['error' => 'Forbidden']);
        exit;
    }
}

// ── Parse incoming JSON ────────────────────────────────────────
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!$data || empty($data['rankings']) || !isset($data['matches'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payload — expected rankings and matches arrays']);
    exit;
}

// ── Connect ────────────────────────────────────────────────────
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($db->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed: ' . $db->connect_error]);
    exit;
}
$db->set_charset('utf8mb4');

// ── Create tables if they don't exist ─────────────────────────
$db->query("
    CREATE TABLE IF NOT EXISTS band_rankings (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        band_name   VARCHAR(200) NOT NULL,
        elo         INT NOT NULL DEFAULT 1500,
        wins        INT NOT NULL DEFAULT 0,
        draws       INT NOT NULL DEFAULT 0,
        losses      INT NOT NULL DEFAULT 0,
        synced_at   DATETIME NOT NULL,
        UNIQUE KEY uq_band (band_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$db->query("
    CREATE TABLE IF NOT EXISTS band_matches (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        played_at   DATETIME NOT NULL,
        band_a      VARCHAR(200) NOT NULL,
        band_b      VARCHAR(200) NOT NULL,
        result      ENUM('a','b','draw') NOT NULL,
        elo_a_after INT NOT NULL,
        elo_b_after INT NOT NULL,
        delta_a     INT NOT NULL,
        delta_b     INT NOT NULL,
        INDEX idx_played  (played_at),
        INDEX idx_band_a  (band_a),
        INDEX idx_band_b  (band_b)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Add unique index if not already present (safe to run repeatedly)
$db->query("
    ALTER TABLE band_matches
    ADD UNIQUE INDEX IF NOT EXISTS uq_match (played_at, band_a, band_b)
");

// ── Upsert rankings ────────────────────────────────────────────
$sync_time = date('Y-m-d H:i:s');
$stmt = $db->prepare("
    INSERT INTO band_rankings (band_name, elo, wins, draws, losses, synced_at)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        elo       = VALUES(elo),
        wins      = VALUES(wins),
        draws     = VALUES(draws),
        losses    = VALUES(losses),
        synced_at = VALUES(synced_at)
");

foreach ($data['rankings'] as $r) {
    $stmt->bind_param('siiiss',
        $r['name'],
        $r['elo'],
        $r['w'],
        $r['d'],
        $r['l'],
        $sync_time
    );
    $stmt->execute();
}
$stmt->close();

// ── Insert new matches (duplicates silently ignored) ───────────
$stmt = $db->prepare("
    INSERT IGNORE INTO band_matches
        (played_at, band_a, band_b, result, elo_a_after, elo_b_after, delta_a, delta_b)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
");

$new_matches = 0;
foreach ($data['matches'] as $m) {
    $played_at = date('Y-m-d H:i:s', intval($m['ts'] / 1000));
    $result    = $m['result'];
    $elo_a     = $m['eloA'];
    $elo_b     = $m['eloB'];
    $delta_a   = $m['deltaA'];
    $delta_b   = $m['deltaB'];
    $stmt->bind_param('ssssiiii',
        $played_at,
        $m['a'],
        $m['b'],
        $result,
        $elo_a,
        $elo_b,
        $delta_a,
        $delta_b
    );
    $stmt->execute();
    if ($db->affected_rows > 0) $new_matches++;
}
$stmt->close();

// ── JSON backup ────────────────────────────────────────────────
$backup_file = null;
if (BACKUP_ENABLED) {
    $backup_dir = __DIR__ . '/rankings-backups';
    if (!is_dir($backup_dir)) {
        mkdir($backup_dir, 0755, true);
        file_put_contents($backup_dir . '/.htaccess', "Options -Indexes\nDeny from all\n");
    }
    $backup_file = $backup_dir . '/rankings-' . date('Y-m-d-H-i-s') . '.json';
    file_put_contents($backup_file, json_encode($data, JSON_PRETTY_PRINT));
}

// ── Done ───────────────────────────────────────────────────────
$db->close();

echo json_encode([
    'ok'            => true,
    'synced_at'     => $sync_time,
    'bands'         => count($data['rankings']),
    'new_matches'   => $new_matches,
    'total_matches' => count($data['matches']),
    'backup'        => $backup_file ? basename($backup_file) : null,
]);
