<?php
/** Playback statistics for premium analyses and news videos (PHP 8.1+, MySQL/MariaDB). */
if (defined('IZBIRATEL_VIDEO_VIEWS_LOADED')) return;
define('IZBIRATEL_VIDEO_VIEWS_LOADED', true);

/** No IP addresses, user-agent strings, or playback URLs are stored. */
function izb_video_views_schema(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS video_play_views (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        content_type VARCHAR(12) NOT NULL,
        content_id BIGINT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        time_bucket INT UNSIGNED NOT NULL,
        watched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_video_view_window (content_type, content_id, user_id, time_bucket),
        KEY idx_video_view_content (content_type, content_id),
        KEY idx_video_view_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/**
 * Count a qualified play once per user/video/30-minute UTC epoch window.
 * The calling route must verify the viewer and that the content is playable.
 */
function izb_video_views_record(PDO $pdo, string $type, int $contentId, int $userId): bool {
    if (!in_array($type, ['analysis', 'news'], true) || $contentId <= 0 || $userId <= 0) {
        throw new InvalidArgumentException('Invalid playback view target.');
    }
    izb_video_views_schema($pdo);
    $bucket = intdiv(time(), 1800);
    $stmt = $pdo->prepare('INSERT IGNORE INTO video_play_views (content_type, content_id, user_id, time_bucket) VALUES (?, ?, ?, ?)');
    $stmt->execute([$type, $contentId, $userId, $bucket]);
    return $stmt->rowCount() === 1;
}

/** Aggregate all videos of a type in one query, with no per-video DB requests. */
function izb_video_views_counts(PDO $pdo, string $type): array {
    if (!in_array($type, ['analysis', 'news'], true)) {
        throw new InvalidArgumentException('Invalid playback view type.');
    }
    izb_video_views_schema($pdo);
    $stmt = $pdo->prepare('SELECT content_id, COUNT(*) AS views, COUNT(DISTINCT user_id) AS viewers, MAX(watched_at) AS last_watched
        FROM video_play_views WHERE content_type=? GROUP BY content_id');
    $stmt->execute([$type]);
    $result = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $result[(int)$row['content_id']] = [
            'views' => (int)$row['views'],
            'viewers' => (int)$row['viewers'],
            'last_watched' => $row['last_watched'],
        ];
    }
    return $result;
}

function izb_video_views_for(array $counts, int $id): array {
    return $counts[$id] ?? ['views'=>0, 'viewers'=>0, 'last_watched'=>null];
}
