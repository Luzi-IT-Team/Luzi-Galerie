<?php
/**
 * Shared by migrate-survey.php and migrate-copy.php: access to the old Chevereto gallery.
 */
declare(strict_types=1);

// Set $alt before including this file to use another path to the old gallery.
$alt = rtrim($alt ?? __DIR__ . '/../../altgalerie.stluzi.ch', '/');
if (!function_exists('exif_read_data')) {
    echo "The PHP extension exif is missing, the date taken comes only from the database.\n";
}
if (!is_dir("$alt/images")) {
    exit("No images/ folder in $alt. Pass the path of the old gallery as an argument.\n");
}

// Chevereto 3 keeps the login in app/settings.php, Chevereto 4 in app/env.php.
if (is_file("$alt/app/settings.php")) {
    $settings = [];
    include "$alt/app/settings.php";
    $db = [$settings['db_host'] ?? 'localhost', $settings['db_port'] ?? '', $settings['db_name'] ?? '',
        $settings['db_user'] ?? '', $settings['db_pass'] ?? '', $settings['db_table_prefix'] ?? 'chv_'];
} elseif (is_file("$alt/app/env.php")) {
    $env = include "$alt/app/env.php";
    $db = [$env['CHEVERETO_DB_HOST'] ?? 'localhost', $env['CHEVERETO_DB_PORT'] ?? '', $env['CHEVERETO_DB_NAME'] ?? '',
        $env['CHEVERETO_DB_USER'] ?? '', $env['CHEVERETO_DB_PASS'] ?? '', $env['CHEVERETO_DB_TABLE_PREFIX'] ?? 'chv_'];
} else {
    exit("Neither app/settings.php nor app/env.php found in $alt.\n");
}
[$host, $port, $name, $user, $pass, $p] = $db;
$pdo = new PDO("mysql:host=$host" . ($port ? ";port=$port" : '') . ";dbname=$name;charset=utf8mb4", $user, $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
echo "Database: $name, tables {$p}*\n";

// The columns of $want that this Chevereto version has, for a SELECT.
$pick = fn(string $table, array $want) => implode(', ', array_intersect($want,
    array_column($pdo->query("SHOW COLUMNS FROM `$p$table`")->fetchAll(), 'Field')));

// Where Chevereto put the original file. Tries every layout it has used.
function findFile(string $alt, array $i): ?string
{
    $file = $i['image_name'] . '.' . $i['image_extension'];
    $tries = [];
    if (!empty($i['image_path'])) {
        $tries[] = rtrim($i['image_path'], '/') . "/$file";
    }
    foreach (['image_date', 'image_date_gmt'] as $c) {
        if (!empty($i[$c])) {
            $tries[] = "images/" . date('Y/m/d', strtotime($i[$c])) . "/$file";
        }
    }
    $tries[] = "images/$file";
    foreach ($tries as $t) {
        if (is_file("$alt/" . ltrim($t, '/'))) {
            return ltrim($t, '/');
        }
    }
    return null;
}

// Year the photo was taken, from the EXIF data Chevereto saved or from the file itself.
// Null when there is none or the camera clock was obviously wrong.
function takenYear(string $alt, array $i, ?string $path): ?int
{
    $exif = json_decode((string)($i['image_original_exifdata'] ?? ''), true);
    $date = is_array($exif) ? ($exif['DateTimeOriginal'] ?? $exif['DateTimeDigitized'] ?? null) : null;
    if ($date === null && $path !== null && function_exists('exif_read_data')
        && preg_match('/\.(jpe?g|tiff?)$/i', $path)) {
        $exif = @exif_read_data("$alt/$path");
        $date = $exif['DateTimeOriginal'] ?? $exif['DateTimeDigitized'] ?? null;
    }
    $y = is_string($date) ? (int)substr($date, 0, 4) : 0;
    return $y >= 1990 && $y <= (int)date('Y') ? $y : null;
}

// Every photo, with the columns both scripts need.
$images = fn() => $pdo->query("SELECT " . $pick('images', ['image_id', 'image_name', 'image_extension', 'image_date',
    'image_date_gmt', 'image_album_id', 'image_path', 'image_storage_id', 'image_original_exifdata', 'image_original_filename'])
    . " FROM `{$p}images` ORDER BY image_id");
