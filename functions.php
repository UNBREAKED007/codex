<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

session_start();

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function consume_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function user(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = :id');
    $stmt->execute(['id' => (int)$_SESSION['user_id']]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function require_auth(): array
{
    $currentUser = user();
    if ($currentUser === null) {
        header('Location: ?page=login');
        exit;
    }
    return $currentUser;
}

function bmr(array $user): float
{
    $weight = (float)$user['weight_kg'];
    $height = (float)$user['height_cm'];
    $age = (int)$user['age'];

    return $user['sex'] === 'F'
        ? (10 * $weight) + (6.25 * $height) - (5 * $age) - 161
        : (10 * $weight) + (6.25 * $height) - (5 * $age) + 5;
}

function calculate_targets(array $user): array
{
    $maintenance = (int)round(bmr($user) * (float)$user['activity_factor']);
    $goal = $user['goal'];

    $calories = match ($goal) {
        'cut' => $maintenance - 400,
        'bulk' => $maintenance + 350,
        default => $maintenance,
    };

    $protein = (int)round((float)$user['weight_kg'] * ($goal === 'bulk' ? 2.0 : 2.2));
    $fat = (int)round((float)$user['weight_kg'] * 0.9);
    $carbs = (int)round(($calories - ($protein * 4) - ($fat * 9)) / 4);

    return [
        'calories' => max($calories, 1200),
        'protein' => max($protein, 60),
        'carbs' => max($carbs, 60),
        'fat' => max($fat, 30),
        'maintenance' => $maintenance,
    ];
}

function day_summary(int $userId, string $date): array
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(calories), 0) calories,
                COALESCE(SUM(protein), 0) protein,
                COALESCE(SUM(carbs), 0) carbs,
                COALESCE(SUM(fats), 0) fats
           FROM meals
          WHERE user_id = :uid
            AND date(eaten_at) = :date'
    );
    $stmt->execute(['uid' => $userId, 'date' => $date]);

    return $stmt->fetch() ?: ['calories' => 0, 'protein' => 0, 'carbs' => 0, 'fats' => 0];
}

function weekly_weight_stats(int $userId): array
{
    $stmt = db()->prepare('SELECT weight_kg, logged_at FROM weight_logs WHERE user_id = :uid ORDER BY logged_at ASC');
    $stmt->execute(['uid' => $userId]);
    $rows = $stmt->fetchAll();

    if (count($rows) < 2) {
        return ['change' => 0.0, 'trend' => 'Estável'];
    }

    $first = (float)$rows[0]['weight_kg'];
    $last = (float)$rows[count($rows) - 1]['weight_kg'];
    $delta = $last - $first;

    $trend = $delta > 0.2 ? 'Ganho de peso' : ($delta < -0.2 ? 'Perda de peso' : 'Estável');

    return ['change' => $delta, 'trend' => $trend];
}
