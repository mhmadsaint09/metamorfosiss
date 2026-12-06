<?php
/**
 * API Backend PHP + MySQL untuk Media Pembelajaran IPA: Materi Metamorfosis
 * Kompatibel dengan XAMPP (htdocs/metamorfosis/) maupun shared hosting PHP + MySQL.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function sendJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function loadDbConfig(): ?array
{
    $envHost = getenv('DB_HOST');
    $envName = getenv('DB_NAME');
    $envUser = getenv('DB_USER');
    $envPass = getenv('DB_PASS');

    if ($envHost !== false && $envName !== false && $envUser !== false) {
        return [
            'db_host' => $envHost,
            'db_name' => $envName,
            'db_user' => $envUser,
            'db_pass' => $envPass === false ? '' : $envPass,
        ];
    }

    $configFile = __DIR__ . '/config.php';
    if (is_file($configFile)) {
        $loaded = require $configFile;
        if (is_array($loaded)) {
            return $loaded;
        }
    }

    return null;
}

function getPdo(): PDO
{
    $cfg = loadDbConfig();
    if ($cfg === null) {
        sendJson(503, [
            'ok' => false,
            'error' => 'Database configuration not found. Copy config.example.php to config.php.',
        ]);
    }

    $host = (string)($cfg['db_host'] ?? 'localhost');
    $dbname = (string)($cfg['db_name'] ?? 'db_metamorfosis');
    $user = (string)($cfg['db_user'] ?? '');
    $pass = (string)($cfg['db_pass'] ?? '');

    $dsn = "mysql:host={$host};dbname={$dbname};charset=utf8mb4";
    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        sendJson(400, ['ok' => false, 'error' => 'Invalid JSON payload']);
    }
    return $decoded;
}

function sanitizeName($value): string
{
    $clean = trim(strip_tags((string)$value));
    if ($clean === '') {
        return '';
    }
    return mb_substr($clean, 0, 50, 'UTF-8');
}

function sanitizeRole($value): string
{
    return $value === 'guru' ? 'guru' : 'siswa';
}

function sanitizeStringArray($list): array
{
    if (!is_array($list)) {
        return [];
    }
    $result = [];
    foreach ($list as $item) {
        if (is_string($item) && preg_match('/^[a-zA-Z0-9_-]{1,40}$/', $item)) {
            $result[] = $item;
        }
    }
    return array_values(array_unique($result));
}

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = getPdo();

    switch ($action) {
        case 'health':
            sendJson(200, ['ok' => true, 'database' => 'connected']);
            break;

        case 'sync_user':
            if ($method !== 'POST') {
                sendJson(405, ['ok' => false, 'error' => 'Method not allowed']);
            }
            $body = readJsonBody();
            $name = sanitizeName($body['name'] ?? '');
            $role = sanitizeRole($body['role'] ?? 'siswa');

            if ($name === '') {
                sendJson(400, ['ok' => false, 'error' => 'Name is required']);
            }

            $stmt = $pdo->prepare('SELECT id, name, role, points, avatar_variant FROM users WHERE name = ? AND role = ? LIMIT 1');
            $stmt->execute([$name, $role]);
            $userRow = $stmt->fetch();

            if (!$userRow) {
                $variant = (crc32($name) % 3) + 1;
                $ins = $pdo->prepare('INSERT INTO users (name, role, points, avatar_variant) VALUES (?, ?, 0, ?)');
                $ins->execute([$name, $role, $variant]);
                $userId = (int)$pdo->lastInsertId();

                $progIns = $pdo->prepare('INSERT INTO learning_progress (user_id, completed_topics_json, completed_puzzles_json, reviewed_flashcards_json) VALUES (?, ?, ?, ?)');
                $progIns->execute([$userId, '[]', '[]', '[]']);

                $userRow = [
                    'id' => $userId,
                    'name' => $name,
                    'role' => $role,
                    'points' => 0,
                    'avatar_variant' => $variant,
                ];
            }

            $userId = (int)$userRow['id'];

            $progStmt = $pdo->prepare('SELECT completed_topics_json, completed_puzzles_json, reviewed_flashcards_json FROM learning_progress WHERE user_id = ? LIMIT 1');
            $progStmt->execute([$userId]);
            $progRow = $progStmt->fetch();

            $quizStmt = $pdo->prepare('SELECT id, score, correct_count, total_questions, points_earned, duration_seconds, answers_json, created_at FROM quiz_attempts WHERE user_id = ? ORDER BY created_at DESC LIMIT 30');
            $quizStmt->execute([$userId]);
            $quizRows = $quizStmt->fetchAll();

            $quizHistory = array_map(static function (array $row): array {
                $answers = json_decode((string)($row['answers_json'] ?? '[]'), true);
                return [
                    'id' => 'db-' . $row['id'],
                    'date' => gmdate('c', strtotime((string)$row['created_at'])),
                    'score' => (int)$row['score'],
                    'correctCount' => (int)$row['correct_count'],
                    'totalQuestions' => (int)$row['total_questions'],
                    'pointsEarned' => (int)$row['points_earned'],
                    'durationSeconds' => (int)$row['duration_seconds'],
                    'answers' => is_array($answers) ? $answers : [],
                ];
            }, $quizRows);

            sendJson(200, [
                'ok' => true,
                'user' => [
                    'name' => $userRow['name'],
                    'role' => $userRow['role'],
                    'points' => (int)$userRow['points'],
                    'completedTopicIds' => json_decode((string)($progRow['completed_topics_json'] ?? '[]'), true) ?: [],
                    'completedPuzzleAnimalIds' => json_decode((string)($progRow['completed_puzzles_json'] ?? '[]'), true) ?: [],
                    'reviewedFlashcardIds' => json_decode((string)($progRow['reviewed_flashcards_json'] ?? '[]'), true) ?: [],
                    'quizHistory' => $quizHistory,
                ],
            ]);
            break;

        case 'save_progress':
            if ($method !== 'POST') {
                sendJson(405, ['ok' => false, 'error' => 'Method not allowed']);
            }
            $body = readJsonBody();
            $name = sanitizeName($body['name'] ?? '');
            $role = sanitizeRole($body['role'] ?? 'siswa');
            $points = max(0, min(1000000, (int)($body['points'] ?? 0)));
            $topics = sanitizeStringArray($body['completedTopicIds'] ?? []);
            $puzzles = sanitizeStringArray($body['completedPuzzleAnimalIds'] ?? []);
            $flashcards = sanitizeStringArray($body['reviewedFlashcardIds'] ?? []);

            if ($name === '') {
                sendJson(400, ['ok' => false, 'error' => 'Name is required']);
            }

            $stmt = $pdo->prepare('SELECT id FROM users WHERE name = ? AND role = ? LIMIT 1');
            $stmt->execute([$name, $role]);
            $userRow = $stmt->fetch();
            if (!$userRow) {
                sendJson(404, ['ok' => false, 'error' => 'User not found']);
            }
            $userId = (int)$userRow['id'];

            $updUser = $pdo->prepare('UPDATE users SET points = GREATEST(points, ?) WHERE id = ?');
            $updUser->execute([$points, $userId]);

            $upsertProg = $pdo->prepare(
                'INSERT INTO learning_progress (user_id, completed_topics_json, completed_puzzles_json, reviewed_flashcards_json)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   completed_topics_json = VALUES(completed_topics_json),
                   completed_puzzles_json = VALUES(completed_puzzles_json),
                   reviewed_flashcards_json = VALUES(reviewed_flashcards_json)'
            );
            $upsertProg->execute([
                $userId,
                json_encode($topics),
                json_encode($puzzles),
                json_encode($flashcards),
            ]);

            sendJson(200, ['ok' => true]);
            break;

        case 'save_quiz':
            if ($method !== 'POST') {
                sendJson(405, ['ok' => false, 'error' => 'Method not allowed']);
            }
            $body = readJsonBody();
            $name = sanitizeName($body['name'] ?? '');
            $role = sanitizeRole($body['role'] ?? 'siswa');
            $score = max(0, min(100, (int)($body['score'] ?? 0)));
            $correctCount = max(0, min(50, (int)($body['correctCount'] ?? 0)));
            $totalQuestions = max(1, min(50, (int)($body['totalQuestions'] ?? 10)));
            $pointsEarned = max(0, min(500, (int)($body['pointsEarned'] ?? 0)));
            $durationSeconds = max(0, min(7200, (int)($body['durationSeconds'] ?? 0)));
            $answers = is_array($body['answers'] ?? null) ? $body['answers'] : [];

            if ($name === '') {
                sendJson(400, ['ok' => false, 'error' => 'Name is required']);
            }

            $stmt = $pdo->prepare('SELECT id FROM users WHERE name = ? AND role = ? LIMIT 1');
            $stmt->execute([$name, $role]);
            $userRow = $stmt->fetch();
            if (!$userRow) {
                sendJson(404, ['ok' => false, 'error' => 'User not found']);
            }
            $userId = (int)$userRow['id'];

            $pdo->beginTransaction();
            $insQuiz = $pdo->prepare(
                'INSERT INTO quiz_attempts (user_id, score, correct_count, total_questions, points_earned, duration_seconds, answers_json)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $insQuiz->execute([
                $userId,
                $score,
                $correctCount,
                $totalQuestions,
                $pointsEarned,
                $durationSeconds,
                json_encode($answers),
            ]);

            $updPts = $pdo->prepare('UPDATE users SET points = points + ? WHERE id = ?');
            $updPts->execute([$pointsEarned, $userId]);
            $pdo->commit();

            sendJson(200, ['ok' => true]);
            break;

        case 'leaderboard':
            $stmt = $pdo->prepare(
                "SELECT id, name, role, points, avatar_variant
                 FROM users
                 WHERE role = 'siswa'
                 ORDER BY points DESC, id ASC
                 LIMIT 20"
            );
            $stmt->execute();
            $rows = $stmt->fetchAll();

            $entries = array_map(static function (array $row): array {
                return [
                    'id' => 'db-' . $row['id'],
                    'name' => $row['name'],
                    'role' => $row['role'],
                    'points' => (int)$row['points'],
                    'avatarVariant' => (int)$row['avatar_variant'],
                ];
            }, $rows);

            sendJson(200, ['ok' => true, 'entries' => $entries]);
            break;

        default:
            sendJson(404, ['ok' => false, 'error' => 'Unknown action']);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Metamorfosis API error: ' . $e->getMessage());
    sendJson(500, ['ok' => false, 'error' => 'Server error occurred']);
}
