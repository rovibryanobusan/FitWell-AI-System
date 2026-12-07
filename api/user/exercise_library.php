<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

/*
 * FitWell Local Exercise Library
 * Exercise metadata is read from private_uploads/exercise_library/exercises.json.
 * The endpoint makes no outbound HTTP requests.
 */

$sessionUser = $_SESSION['fitwell_user'] ?? null;
if (!$sessionUser || empty($sessionUser['id'])) {
    fitwell_json(['ok' => false, 'code' => 'authentication_required', 'message' => 'Please sign in to view exercise demonstrations.'], 401);
}

try {
    $pdo = fitwell_pdo();
    $auth = $pdo->prepare('SELECT id, role, account_status FROM users WHERE id = :id LIMIT 1');
    $auth->execute([':id' => (int)$sessionUser['id']]);
    $user = $auth->fetch(PDO::FETCH_ASSOC);

    if (!$user || ($user['account_status'] ?? '') !== 'active') {
        fitwell_json(['ok' => false, 'code' => 'account_inactive', 'message' => 'Your account is not active.'], 403);
    }

    if (($user['role'] ?? '') === 'fitness_user') {
        require_once __DIR__ . '/user/_guard.php';
        fitwell_require_user();
    } elseif (($user['role'] ?? '') === 'coach') {
        require_once __DIR__ . '/coach/_guard.php';
        fitwell_require_coach();
    } else {
        fitwell_json(['ok' => false, 'code' => 'forbidden', 'message' => 'Exercise demonstrations are available in fitness and coach workspaces only.'], 403);
    }
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    fitwell_json(['ok' => false, 'code' => 'method_not_allowed', 'message' => 'Use GET for exercise lookups.'], 405);
}

$query = trim((string)($_GET['q'] ?? ''));
$queryLength = function_exists('mb_strlen') ? mb_strlen($query, 'UTF-8') : strlen($query);
if ($query === '' || $queryLength > 100 || preg_match('/[\x00-\x1F]/u', $query)) {
    fitwell_json(['ok' => false, 'code' => 'invalid_query', 'message' => 'Enter a valid exercise name.'], 422);
}

$catalogFile = __DIR__ . '/../private_uploads/exercise_library/exercises.json';
if (!is_file($catalogFile) || !is_readable($catalogFile)) {
    error_log('[FitWell Exercise Library] Local exercises.json is missing or unreadable.');
    fitwell_json([
        'ok' => false,
        'code' => 'local_catalog_missing',
        'message' => 'FitWell’s local exercise catalog is missing. Install exercises.json in private_uploads/exercise_library and try again.',
    ], 503);
}

$raw = @file_get_contents($catalogFile);
if (!is_string($raw) || $raw === '') {
    error_log('[FitWell Exercise Library] Local exercises.json could not be read.');
    fitwell_json([
        'ok' => false,
        'code' => 'local_catalog_unreadable',
        'message' => 'FitWell could not read its local exercise catalog. Check file permissions and try again.',
    ], 503);
}

$catalog = json_decode($raw, true);
if (!is_array($catalog) || count($catalog) < 100) {
    error_log('[FitWell Exercise Library] Local exercises.json is invalid or incomplete.');
    fitwell_json([
        'ok' => false,
        'code' => 'local_catalog_invalid',
        'message' => 'FitWell’s local exercise catalog is incomplete or invalid. Replace exercises.json with the supplied dataset.',
    ], 503);
}

// Exclude exercise entries disabled by an administrator. The underlying JSON dataset remains unchanged.
try {
    $disabledStmt = $pdo->query("SELECT exercise_id FROM exercise_catalog_overrides WHERE is_enabled = 0");
    $disabledExerciseIds = array_fill_keys(array_map('strval', $disabledStmt->fetchAll(PDO::FETCH_COLUMN)), true);
    if ($disabledExerciseIds) {
        $catalog = array_values(array_filter($catalog, static fn(array $item): bool => !isset($disabledExerciseIds[(string)($item['id'] ?? '')])));
    }
} catch (Throwable $ignored) {
    // Retain the original local catalog when the optional admin migration is not installed.
}

/*
 * Normalize punctuation, spacing, diacritics (where mbstring supports them),
 * and simple plurals. Matching is intentionally strict: exact exercise names
 * and declared aliases only. This prevents a nearby but biomechanically
 * different exercise from being shown as a substitute.
 */
$lower = static function (string $value): string {
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
};
$normalize = static function (string $value) use ($lower): string {
    $value = preg_replace('/\([^)]*\)/u', ' ', $value) ?? $value;
    $tokens = preg_split('/[^\pL\pN]+/u', $lower($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $tokens = array_map(static function (string $token): string {
        if ($token === 'ups') {
            return 'up';
        }
        $length = function_exists('mb_strlen') ? mb_strlen($token, 'UTF-8') : strlen($token);
        if ($length > 3 && str_ends_with($token, 's') && !str_ends_with($token, 'ss')) {
            return function_exists('mb_substr')
                ? mb_substr($token, 0, -1, 'UTF-8')
                : substr($token, 0, -1);
        }
        return $token;
    }, $tokens);
    return implode('', $tokens);
};

$wanted = $normalize($query);
$matches = [];

foreach ($catalog as $item) {
    if (!is_array($item) || !isset($item['name']) || !is_string($item['name'])) {
        continue;
    }

    $matchedBy = '';
    if ($normalize($item['name']) === $wanted) {
        $matchedBy = 'name';
    } else {
        $aliases = is_array($item['aliases'] ?? null) ? $item['aliases'] : [];
        foreach ($aliases as $alias) {
            if (is_string($alias) && $normalize($alias) === $wanted) {
                $matchedBy = 'alias';
                break;
            }
        }
    }

    if ($matchedBy === '') {
        continue;
    }

    $videos = is_array($item['videos'] ?? null) ? $item['videos'] : [];
    $thumbnails = is_array($item['thumbnails'] ?? null) ? $item['thumbnails'] : [];
    $mediaScore = (int)!empty($videos['male'])
        + (int)!empty($videos['female'])
        + (int)!empty($thumbnails['male'])
        + (int)!empty($thumbnails['female']);
    $detailScore = count(is_array($item['steps'] ?? null) ? $item['steps'] : [])
        + count(is_array($item['formCues'] ?? null) ? $item['formCues'] : [])
        + count(is_array($item['commonMistakes'] ?? null) ? $item['commonMistakes'] : []);
    $matches[] = [
        'item' => $item,
        'matchedBy' => $matchedBy,
        'score' => ($mediaScore * 100) + $detailScore,
    ];
}

if (!$matches) {
    fitwell_json([
        'ok' => false,
        'code' => 'exercise_not_found',
        'message' => 'No exact exercise name or declared alias was found for “' . $query . '” in FitWell’s local catalog. No different exercise video will be substituted.',
    ], 404);
}

usort($matches, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
$best = $matches[0]['item'];

$allowedHost = 'pub-585d42eb1aa64a67aedf483ec328d3fe.r2.dev';

/*
 * Media values may be:
 *  - local:male/squat.mp4 (served from /media/exercise-videos/male/squat.mp4)
 *  - an HTTPS URL on the legacy allow-listed R2 host
 *
 * Local paths are restricted to the exercise video/poster directory, reject
 * traversal, and are returned only when the asset exists on disk.
 */
$validMedia = static function (mixed $url) use ($allowedHost): ?string {
    if (!is_string($url) || trim($url) === '') {
        return null;
    }
    $url = trim($url);

    if (str_starts_with($url, 'local:')) {
        $relative = substr($url, 6);
        if ($relative === '' || str_contains($relative, '..')
            || str_contains($relative, '\\\\')
            || !preg_match('#^(male|female)/[A-Za-z0-9._/-]+\\.(mp4|webm|jpg|jpeg|png|webp)$#i', $relative)
        ) {
            return null;
        }
        $baseDir = realpath(__DIR__ . '/../media/exercise-videos');
        $candidate = __DIR__ . '/../media/exercise-videos/' . $relative;
        $realFile = realpath($candidate);
        if ($baseDir === false || $realFile === false
            || !str_starts_with($realFile, $baseDir . DIRECTORY_SEPARATOR)
            || !is_file($realFile) || !is_readable($realFile)
        ) {
            return null;
        }
        return '../media/exercise-videos/' . str_replace('\\\\', '/', $relative);
    }

    $parts = parse_url($url);
    if (!is_array($parts)
        || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
        || strtolower((string)($parts['host'] ?? '')) !== $allowedHost
    ) {
        return null;
    }
    return $url;
};
$toStringArray = static function (mixed $value): array {
    if (!is_array($value)) {
        return [];
    }
    return array_values(array_filter(
        $value,
        static fn($item): bool => is_string($item) && trim($item) !== ''
    ));
};

$videos = is_array($best['videos'] ?? null) ? $best['videos'] : [];
$thumbnails = is_array($best['thumbnails'] ?? null) ? $best['thumbnails'] : [];

$result = [
    'ok' => true,
    'exercise' => [
        'id' => (string)($best['id'] ?? ''),
        'name' => (string)$best['name'],
        'target' => (string)($best['target'] ?? ''),
        'bodyPart' => (string)($best['bodyPart'] ?? ''),
        'secondaryMuscles' => $toStringArray($best['secondaryMuscles'] ?? []),
        'muscleGroup' => (string)($best['muscleGroup'] ?? ''),
        'equipment' => (string)($best['equipment'] ?? ''),
        'difficulty' => (string)($best['difficulty'] ?? ''),
        'shortDescription' => (string)($best['shortDescription'] ?? ''),
        'instructions' => (string)($best['instructions'] ?? ''),
        'steps' => $toStringArray($best['steps'] ?? []),
        'formCues' => $toStringArray($best['formCues'] ?? []),
        'commonMistakes' => $toStringArray($best['commonMistakes'] ?? []),
        'breathing' => is_string($best['breathing'] ?? null) ? $best['breathing'] : '',
        'videos' => [
            'male' => $validMedia($videos['male'] ?? null),
            'female' => $validMedia($videos['female'] ?? null),
        ],
        'thumbnails' => [
            'male' => $validMedia($thumbnails['male'] ?? null),
            'female' => $validMedia($thumbnails['female'] ?? null),
        ],
        'source' => 'Free Exercise DB with Videos · local dataset',
        'sourceUrl' => 'https://github.com/luisaraujoc/free-exercise-db-api',
    ],
];

header('Cache-Control: private, max-age=3600');
fitwell_json($result);
