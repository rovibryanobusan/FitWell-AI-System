<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_ai_core.php';
require_once __DIR__ . '/../_exercise_catalog.php';

fitwell_require_post();
$user = fitwell_require_user();
fitwell_require_user_csrf();

$now = time();
$attempts = $_SESSION['fitwell_ai_generation_times'] ?? [];
$attempts = is_array($attempts)
    ? array_values(array_filter($attempts, static fn($t) => is_int($t) && $t > ($now - 3600)))
    : [];
$maxPerHour = function_exists('fitwell_ai_generation_limit') ? fitwell_ai_generation_limit() : (defined('FITWELL_AI_MAX_GENERATIONS_PER_HOUR') ? max(1, (int)FITWELL_AI_MAX_GENERATIONS_PER_HOUR) : 3);
if (count($attempts) >= $maxPerHour) {
    fitwell_json(['ok' => false, 'message' => 'You have reached the local AI generation limit. Try again later.'], 429);
}

$uid = (int)$user['id'];
try {
    $pdo = fitwell_pdo();

    $profileStmt = $pdo->prepare(
        'SELECT fitness_goal, activity_level, available_equipment, preferred_workout_days,
                preferred_session_minutes, height_cm, target_weight_kg, training_experience,
                preferred_workout_time, dietary_preferences, food_allergies, work_activity_context
         FROM fitness_profiles WHERE user_id = :uid LIMIT 1'
    );
    $profileStmt->execute([':uid' => $uid]);
    $profile = $profileStmt->fetch() ?: null;

    if (!$profile || empty($profile['fitness_goal']) || empty($profile['activity_level'])) {
        fitwell_json(['ok' => false, 'message' => 'Complete your fitness goal and activity level in Fitness profile before generating your personalized AI program.'], 422);
    }

    // Restrict AI workout choices to exercises FitWell can demonstrate locally.
    $exerciseCatalog = fitwell_exercise_catalog_for_profile(
        is_string($profile['available_equipment'] ?? null) ? $profile['available_equipment'] : null,
        is_string($profile['training_experience'] ?? null) ? $profile['training_experience'] : null,
        120
    );
    $exerciseCatalogChoices = $exerciseCatalog['choices'];
    $exerciseCatalogById = $exerciseCatalog['by_id'];
    $exerciseCatalogIds = fitwell_exercise_catalog_schema_ids($exerciseCatalogChoices);

    $identityStmt = $pdo->prepare('SELECT birth_date FROM users WHERE id = :uid AND role = \'fitness_user\' LIMIT 1');
    $identityStmt->execute([':uid' => $uid]);
    $birthDate = $identityStmt->fetchColumn();
    $age = null;
    if (is_string($birthDate) && $birthDate !== '') {
        try {
            $age = (int)(new DateTimeImmutable($birthDate))->diff(new DateTimeImmutable('today'))->y;
        } catch (Throwable $ignored) {
            $age = null;
        }
    }

    $workoutStmt = $pdo->prepare(
        'SELECT workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, weight_kg, difficulty
         FROM workout_logs WHERE user_id = :uid AND workout_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
         ORDER BY workout_date DESC, id DESC LIMIT 25'
    );
    $workoutStmt->execute([':uid' => $uid]);
    $workouts = $workoutStmt->fetchAll();

    $mealStmt = $pdo->prepare(
        'SELECT DATE(logged_at) AS logged_date, meal_type, food_name, serving_size, calories,
                protein_g, carbohydrates_g, fats_g
         FROM nutrition_logs WHERE user_id = :uid AND logged_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
         ORDER BY logged_at DESC, id DESC LIMIT 28'
    );
    $mealStmt->execute([':uid' => $uid]);
    $meals = $mealStmt->fetchAll();

    $waterStmt = $pdo->prepare(
        'SELECT DATE(consumed_at) AS logged_date, SUM(amount_ml) AS amount_ml
         FROM water_logs WHERE user_id = :uid AND consumed_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
         GROUP BY DATE(consumed_at) ORDER BY logged_date DESC'
    );
    $waterStmt->execute([':uid' => $uid]);
    $water = $waterStmt->fetchAll();

    $progressStmt = $pdo->prepare(
        'SELECT recorded_on, weight_kg, body_fat_percent, waist_cm, hip_cm, chest_cm
         FROM progress_records WHERE user_id = :uid AND recorded_on >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
         ORDER BY recorded_on DESC, id DESC LIMIT 12'
    );
    $progressStmt->execute([':uid' => $uid]);
    $progress = $progressStmt->fetchAll();

    $trendSufficient = false;
    if (count($progress) >= 3) {
        $dates = array_values(array_filter(array_map(static fn($r) => $r['recorded_on'] ?? null, $progress)));
        if (count($dates) >= 3) {
            $oldest = min($dates);
            $newest = max($dates);
            $daysSpan = (int)(new DateTimeImmutable($oldest))->diff(new DateTimeImmutable($newest))->days;
            $trendSufficient = $daysSpan >= 14;
        }
    }

    $latestWeight = null;
    foreach ($progress as $record) {
        if ($record['weight_kg'] !== null) {
            $latestWeight = (float)$record['weight_kg'];
            break;
        }
    }

    // Only structured, necessary fields are sent. Names, emails, account IDs,
    // passwords, free-text workout notes, meal notes, progress notes, and uploads are excluded.
    $context = [
        'user_context' => [
            'age_years' => ($age !== null && $age >= 18 && $age <= 30) ? $age : null,
            'height_cm' => $profile['height_cm'] !== null ? (float)$profile['height_cm'] : null,
            'current_weight_kg' => $latestWeight,
            'target_weight_kg' => $profile['target_weight_kg'] !== null ? (float)$profile['target_weight_kg'] : null,
        ],
        'fitness_profile' => [
            'goal' => (string)$profile['fitness_goal'],
            'activity_level' => (string)$profile['activity_level'],
            'available_equipment' => $profile['available_equipment'],
            'training_experience' => $profile['training_experience'],
            'preferred_workout_days_per_week' => $profile['preferred_workout_days'] !== null ? (int)$profile['preferred_workout_days'] : null,
            'preferred_session_minutes' => $profile['preferred_session_minutes'] !== null ? (int)$profile['preferred_session_minutes'] : null,
            'preferred_workout_time' => $profile['preferred_workout_time'],
            'work_activity_context' => $profile['work_activity_context'],
            'dietary_preferences' => $profile['dietary_preferences'],
            'food_allergies_to_avoid' => $profile['food_allergies'],
        ],
        'available_exercise_catalog' => $exerciseCatalogChoices,
        'catalog_selection_rules' => [
            'allowed_equipment' => $exerciseCatalog['allowed_equipment'],
            'allowed_difficulty' => $exerciseCatalog['allowed_difficulty'],
            'rule' => 'Select exercises only by an exact catalog ID from available_exercise_catalog. Do not invent an exercise name or equipment variation.',
        ],
        'recent_workout_records_last_30_days' => array_map(static fn($r) => [
            'date' => $r['workout_date'],
            'exercise' => $r['exercise_name'],
            'sets' => $r['sets_count'] !== null ? (int)$r['sets_count'] : null,
            'reps' => $r['reps_per_set'],
            'duration_minutes' => $r['duration_minutes'] !== null ? (int)$r['duration_minutes'] : null,
            'weight_kg' => $r['weight_kg'] !== null ? (float)$r['weight_kg'] : null,
            'difficulty' => $r['difficulty'],
        ], $workouts),
        'recent_nutrition_records_last_14_days' => array_map(static fn($r) => [
            'date' => $r['logged_date'],
            'meal_type' => $r['meal_type'],
            'food_name' => $r['food_name'],
            'serving_size' => $r['serving_size'],
            'calories' => $r['calories'] !== null ? (float)$r['calories'] : null,
            'protein_g' => $r['protein_g'] !== null ? (float)$r['protein_g'] : null,
            'carbohydrates_g' => $r['carbohydrates_g'] !== null ? (float)$r['carbohydrates_g'] : null,
            'fats_g' => $r['fats_g'] !== null ? (float)$r['fats_g'] : null,
        ], $meals),
        'water_intake_by_day_last_14_days' => array_map(static fn($r) => [
            'date' => $r['logged_date'],
            'amount_ml' => (int)$r['amount_ml'],
        ], $water),
        'progress_records_last_120_days' => array_map(static fn($r) => [
            'date' => $r['recorded_on'],
            'weight_kg' => $r['weight_kg'] !== null ? (float)$r['weight_kg'] : null,
            'body_fat_percent' => $r['body_fat_percent'] !== null ? (float)$r['body_fat_percent'] : null,
            'waist_cm' => $r['waist_cm'] !== null ? (float)$r['waist_cm'] : null,
            'hip_cm' => $r['hip_cm'] !== null ? (float)$r['hip_cm'] : null,
            'chest_cm' => $r['chest_cm'] !== null ? (float)$r['chest_cm'] : null,
        ], $progress),
        'trend_analysis_allowed' => $trendSufficient,
        'data_note' => $trendSufficient
            ? 'At least three dated progress entries span at least 14 days. You may describe observed trends cautiously, but do not promise outcomes.'
            : 'There is not enough longitudinal data for plateau detection or predictions. State that baseline data is limited and recommend consistent tracking; do not infer a plateau or predict changes.',
    ];

    $schema = [
        'type' => 'object',
        'additionalProperties' => false,
        'properties' => [
            'program_title' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 160],
            'program_overview' => ['type' => 'string', 'minLength' => 30, 'maxLength' => 900],
            'workout_plan' => [
                'type' => 'object', 'additionalProperties' => false,
                'properties' => [
                    'weekly_frequency' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7],
                    'plan_duration_weeks' => ['type' => 'integer', 'minimum' => 2, 'maximum' => 6],
                    'sessions' => [
                        'type' => 'array', 'minItems' => 1, 'maxItems' => 7,
                        'items' => [
                            'type' => 'object', 'additionalProperties' => false,
                            'properties' => [
                                'day_label' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 40],
                                'focus' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 100],
                                'estimated_minutes' => ['type' => 'integer', 'minimum' => 10, 'maximum' => 240],
                                'warm_up' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 350],
                                'exercises' => [
                                    'type' => 'array', 'minItems' => 2, 'maxItems' => 5,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'properties' => [
                                            'catalog_id' => ['type' => 'string', 'enum' => $exerciseCatalogIds],
                                            'sets' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                                            'reps_or_duration' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50],
                                            'rest_seconds' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 300],
                                            'coaching_cues' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 300],
                                        ],
                                        'required' => ['catalog_id', 'sets', 'reps_or_duration', 'rest_seconds', 'coaching_cues'],
                                    ],
                                ],
                                'cool_down' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 300],
                                'progression_note' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 350],
                            ],
                            'required' => ['day_label', 'focus', 'estimated_minutes', 'warm_up', 'exercises', 'cool_down', 'progression_note'],
                        ],
                    ],
                ],
                'required' => ['weekly_frequency', 'plan_duration_weeks', 'sessions'],
            ],
            'nutrition_plan' => [
                'type' => 'object', 'additionalProperties' => false,
                'properties' => [
                    'overview' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 600],
                    'principles' => ['type' => 'array', 'minItems' => 3, 'maxItems' => 5, 'items' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 220]],
                    'sample_meals' => [
                        'type' => 'array', 'minItems' => 3, 'maxItems' => 5,
                        'items' => [
                            'type' => 'object', 'additionalProperties' => false,
                            'properties' => [
                                'meal' => ['type' => 'string', 'enum' => ['Breakfast', 'Lunch', 'Dinner', 'Snack']],
                                'suggestion' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 300],
                                'portion_guidance' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 220],
                            ],
                            'required' => ['meal', 'suggestion', 'portion_guidance'],
                        ],
                    ],
                ],
                'required' => ['overview', 'principles', 'sample_meals'],
            ],
            'hydration_plan' => [
                'type' => 'object', 'additionalProperties' => false,
                'properties' => [
                    'overview' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 600],
                    'daily_habits' => [
                        'type' => 'array', 'minItems' => 3, 'maxItems' => 5,
                        'items' => [
                            'type' => 'object', 'additionalProperties' => false,
                            'properties' => [
                                'when' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 100],
                                'action' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 240],
                            ],
                            'required' => ['when', 'action'],
                        ],
                    ],
                    'tracking_tip' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 300],
                ],
                'required' => ['overview', 'daily_habits', 'tracking_tip'],
            ],
            'progress_review' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 1000],
            'additional_insights' => [
                'type' => 'array', 'minItems' => 0, 'maxItems' => 2,
                'items' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => ['plateau_alert', 'prediction']],
                        'title' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 180],
                        'content' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 1000],
                    ],
                    'required' => ['type', 'title', 'content'],
                ],
            ],
        ],
        'required' => ['program_title', 'program_overview', 'workout_plan', 'nutrition_plan', 'hydration_plan', 'progress_review', 'additional_insights'],
    ];

    $instructions = <<<'PROMPT'
You are the FitWell AI Core, the central decision-support engine of an adaptive fitness and wellness management system. Generate one coordinated, practical starter program from the supplied profile and actual records.

WORKOUT PLANNING:
- Use the stated goal, current weight if available, training experience, activity level, equipment, preferred weekly days, preferred session length, preferred time, and work/activity context.
- If preferred workout days are provided, do not schedule more sessions than that number. If unavailable, use a conservative maximum of three sessions per week.
- Respect the requested session length. Include a warm-up, 2–5 appropriate exercises, sets, reps/time, rest, simple technique cues, and cool-down for each session.
- CRITICAL CATALOG RULE: choose every workout exercise only from the supplied available_exercise_catalog. Each exercise must use one exact catalog_id from that list. The catalog provides the canonical exercise name and the demonstration, movement steps, posture cues, and common mistakes used by FitWell.
- Do not invent exercise names, catalog IDs, or equipment variations. Do not choose an exercise just because its name sounds similar to an available one. Use only the listed equipment and difficulty options in catalog_selection_rules. Do not repeat the same catalog_id twice within one session. The server will replace the exercise label with the canonical catalog name and reject IDs outside the permitted list.
- Bodyweight exercises are available as the default. Do not infer access to dumbbells, bands, barbells, cables, or machines unless the profile explicitly lists them.
- Keep beginner plans conservative. If training experience is not specified, use a beginner/returning-user approach. Progress gradually and only when the current session can be completed with comfortable form and recovery. Do not recommend max lifts, training to failure, extreme volume, or unsafe rapid progression.
- Account for occupational activity. For physically active or agricultural work, do not assume that extra high-volume training is needed; prioritize recovery, manageable sessions, and rest.
- The plan is an initial 4-week structure that can be reviewed after more logs are recorded; do not claim the AI is automatically changing live workouts.

NUTRITION GUIDANCE:
- Create balanced, practical sample meals and portions, considering dietary preferences and the user's stated food allergies. Never include a listed allergen as a suggested food. If a preference/allergy is unclear, say the user should verify ingredients and choose a safe alternative.
- Favor accessible everyday foods and balanced meals. Do not prescribe calorie deficits, strict calorie/macro targets, fasting, supplements, or aggressive weight changes. Do not diagnose or treat medical conditions.
- Treat missing nutrition records as missing data, not as proof of poor diet.

HYDRATION GUIDANCE:
- Create simple, contextual hydration habits around waking, meals, activity, and heat/sweating when relevant.
- Do not invent a fixed personal milliliter target. Fluid needs vary, and some people have clinician-directed fluid restrictions; mention that people with such restrictions should follow their clinician's advice.
- Treat missing water logs as missing data, not proof of dehydration.

ADAPTIVE ANALYSIS AND SAFETY:
- Analyze only the supplied records. Do not invent measurements, adherence, performance, or outcomes.
- If trend_analysis_allowed is false, progress_review must say there is not enough dated history for plateau detection or predictions and recommend consistent tracking. additional_insights must be an empty array.
- Only return plateau_alert or prediction when trend_analysis_allowed is true and the records genuinely support a cautious observation. Describe estimates as uncertain, never guaranteed.
- Use respectful, non-judgmental language. No diagnosis, treatment advice, unsafe exercise, medication, or guaranteed outcomes. If an exercise causes pain or unusual symptoms, advise stopping it and seeking an appropriately qualified professional.
- The three plan components must be coordinated: workout volume, nutrition suggestions, hydration habits, and work/activity context should not contradict each other.
Return only the JSON object required by the schema. Do not include any identifying information.
PROMPT;

    $decoded = fitwell_ai_generate_json(
        $instructions,
        "Create a personalized FitWell starter program using this limited, de-identified fitness summary. The user has explicitly confirmed the data-sharing notice.\n\n" . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        $schema,
        'fitwell_ai_core_v3_catalog_program',
        4600
    );

    $workout = $decoded['workout_plan'] ?? null;
    $nutrition = $decoded['nutrition_plan'] ?? null;
    $hydration = $decoded['hydration_plan'] ?? null;
    if (!is_array($workout) || !is_array($nutrition) || !is_array($hydration)
        || empty($workout['sessions']) || empty($nutrition['sample_meals']) || empty($hydration['daily_habits'])) {
        throw new FitWellAiException('The AI could not create all three parts of your personalized program. Please try again.', 502);
    }

    // Verify every exercise ID against this user's equipment/difficulty-filtered local catalog.
    fitwell_exercise_catalog_apply_ids_to_plan($workout, $exerciseCatalogById);

    // Enforce the user's preferred weekly frequency on the server even if the model
    // returns extra sessions. When unspecified, use a conservative three-session cap.
    $maxWeeklySessions = $profile['preferred_workout_days'] !== null
        ? max(1, min(7, (int)$profile['preferred_workout_days']))
        : 3;
    $workout['sessions'] = array_slice($workout['sessions'], 0, $maxWeeklySessions);
    $workout['weekly_frequency'] = count($workout['sessions']);
    if (empty($workout['sessions'])) {
        throw new FitWellAiException('The AI could not create a usable weekly workout schedule. Please try again.', 502);
    }

    $workoutContent = [];
    $workoutContent[] = 'Program overview: ' . trim((string)($decoded['program_overview'] ?? ''));
    $workoutContent[] = 'Duration: ' . (int)($workout['plan_duration_weeks'] ?? 4) . ' weeks · Frequency: ' . (int)($workout['weekly_frequency'] ?? count($workout['sessions'])) . ' days per week';
    foreach ($workout['sessions'] as $index => $session) {
        if (!is_array($session)) continue;
        $workoutContent[] = '';
        $dayLabel = trim((string)($session['day_label'] ?? ('Session ' . ($index + 1))));
        $focusLabel = trim((string)($session['focus'] ?? 'Workout'));
        $workoutContent[] = strtoupper($dayLabel) . ' — ' . $focusLabel;
        $workoutContent[] = 'Estimated duration: ' . (int)($session['estimated_minutes'] ?? 0) . ' minutes';
        $workoutContent[] = 'Warm-up: ' . trim((string)($session['warm_up'] ?? ''));
        foreach (($session['exercises'] ?? []) as $exercise) {
            if (!is_array($exercise)) continue;
            $workoutContent[] = '• ' . trim((string)($exercise['name'] ?? 'Exercise')) . ' — ' . (int)($exercise['sets'] ?? 0) . ' sets × ' . trim((string)($exercise['reps_or_duration'] ?? '')) . '; rest ' . (int)($exercise['rest_seconds'] ?? 0) . ' sec. ' . trim((string)($exercise['coaching_cues'] ?? ''));
        }
        $workoutContent[] = 'Cool-down: ' . trim((string)($session['cool_down'] ?? ''));
        $workoutContent[] = 'Progression: ' . trim((string)($session['progression_note'] ?? ''));
    }
    $workoutText = trim(implode("\n", $workoutContent));

    $nutritionContent = [
        'Guidance: ' . trim((string)($nutrition['overview'] ?? '')),
        '',
        'Balanced-meal principles:',
    ];
    foreach (($nutrition['principles'] ?? []) as $principle) {
        $nutritionContent[] = '• ' . trim((string)$principle);
    }
    $nutritionContent[] = '';
    $nutritionContent[] = 'Sample day (adapt portions and choices to preference and appetite):';
    foreach (($nutrition['sample_meals'] ?? []) as $meal) {
        if (!is_array($meal)) continue;
        $nutritionContent[] = trim((string)($meal['meal'] ?? 'Meal')) . ': ' . trim((string)($meal['suggestion'] ?? '')) . ' Portion guidance: ' . trim((string)($meal['portion_guidance'] ?? ''));
    }
    if (trim((string)($profile['food_allergies'] ?? '')) !== '') {
        $nutritionContent[] = 'Allergy safety: Check ingredient labels and food preparation to avoid cross-contact with any ingredients you listed as allergies.';
    }
    $nutritionText = trim(implode("\n", $nutritionContent));

    $hydrationContent = ['Guidance: ' . trim((string)($hydration['overview'] ?? '')), '', 'Suggested routine:'];
    foreach (($hydration['daily_habits'] ?? []) as $habit) {
        if (!is_array($habit)) continue;
        $hydrationContent[] = '• ' . trim((string)($habit['when'] ?? '')) . ': ' . trim((string)($habit['action'] ?? ''));
    }
    $hydrationContent[] = '';
    $hydrationContent[] = 'Tracking tip: ' . trim((string)($hydration['tracking_tip'] ?? ''));
    $hydrationText = trim(implode("\n", $hydrationContent));

    $programTitle = trim((string)($decoded['program_title'] ?? 'Your personalized FitWell program'));
    $recommendations = [
        ['type' => 'recommendation', 'title' => $programTitle . ' — Workout plan', 'content' => $workoutText],
        ['type' => 'nutrition_guidance', 'title' => 'Personalized nutrition guidance', 'content' => $nutritionText],
        ['type' => 'hydration_guidance', 'title' => 'Personalized hydration routine', 'content' => $hydrationText],
        ['type' => 'progress_analysis', 'title' => 'AI progress review', 'content' => trim((string)($decoded['progress_review'] ?? 'Not enough information is available for a progress review yet.'))],
    ];

    foreach (($decoded['additional_insights'] ?? []) as $item) {
        if (!is_array($item)) continue;
        $type = (string)($item['type'] ?? '');
        $title = trim((string)($item['title'] ?? ''));
        $content = trim((string)($item['content'] ?? ''));
        if ($trendSufficient && in_array($type, ['plateau_alert', 'prediction'], true)
            && mb_strlen($title) >= 3 && mb_strlen($title) <= 180
            && mb_strlen($content) >= 20 && mb_strlen($content) <= 1000) {
            $recommendations[] = ['type' => $type, 'title' => $title, 'content' => $content];
        }
    }

    // Actionable AI recommendations wait for the assigned verified coach.
    // Informational analysis types remain available directly to the client.
    $recommendationStatus = 'pending_review';

    // Validate final text before saving. Full weekly plans need more than a short insight paragraph.
    foreach ($recommendations as &$item) {
        if (mb_strlen($item['title']) < 3 || mb_strlen($item['title']) > 180) {
            throw new FitWellAiException('The generated program contained an invalid title. No recommendations were saved.', 502);
        }
        if (mb_strlen($item['content']) < 20 || mb_strlen($item['content']) > 8000) {
            throw new FitWellAiException('The generated program content was too long or incomplete. No recommendations were saved.', 502);
        }
        $item['review_status'] = in_array($item['type'], ['recommendation', 'nutrition_guidance', 'hydration_guidance'], true)
            ? $recommendationStatus
            : 'not_required';
    }
    unset($item);

    $pdo->beginTransaction();
    $insert = $pdo->prepare(
        'INSERT INTO ai_insights (user_id, insight_type, title, content, review_status)
         VALUES (:uid, :type, :title, :content, :review_status)'
    );
    $saved = [];
    foreach ($recommendations as $item) {
        // Keep previously published guidance visible until a coach approves its replacement.
        $insert->execute([
            ':uid' => $uid,
            ':type' => $item['type'],
            ':title' => $item['title'],
            ':content' => $item['content'],
            ':review_status' => $item['review_status'],
        ]);
        $saved[] = [
            'id' => (int)$pdo->lastInsertId(),
            'insight_type' => $item['type'],
            'review_status' => $item['review_status'],
            'title' => $item['title'],
            'content' => $item['content'],
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }
    $pdo->commit();

    $attempts[] = $now;
    $_SESSION['fitwell_ai_generation_times'] = $attempts;
    fitwell_json([
        'ok' => true,
        'message' => 'Your AI recommendations were generated and sent to your assigned coach for review. Previously approved guidance remains available until the coach approves a replacement.',
        'generatedCount' => count($saved),
        'pendingReviewCount' => count(array_filter($saved, static fn($item) => $item['review_status'] === 'pending_review')),
        'trendAnalysisAllowed' => $trendSufficient,
        'programTitle' => $programTitle,
        'insights' => $saved,
    ]);
} catch (FitWellAiException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_json(['ok' => false, 'message' => $e->getMessage()], $e->httpStatus());
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_safe_db_error($e);
}
