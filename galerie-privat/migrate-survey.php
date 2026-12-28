<?php
/**
 * Step 1 of moving the photos over from the old Chevereto gallery. Reads only, changes nothing.
 *
 *   php8.5 migrate-survey.php [path to the old gallery]
 *
 * Writes migrate/albums.csv (one row per album, to be checked and edited) and
 * migrate/unassigned.csv (photos in no album). The columns "year" and "folder" in
 * albums.csv are what the copy step will use: <year>/<folder>/.
 * Database login is read from the old gallery's own settings file.
 */
declare(strict_types=1);

$alt = rtrim($argv[1] ?? __DIR__ . '/../../altgalerie.stluzi.ch', '/');
if (!function_exists('exif_read_data')) {
    echo "The PHP extension exif is missing, the date taken comes only from the database.\n";
}
if (!is_dir("$alt/images")) {
    exit("No images/ folder in $alt. Pass the path of the old gallery as the first argument.\n");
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

$columns = fn(string $table) => array_column($pdo->query("SHOW COLUMNS FROM `$p$table`")->fetchAll(), 'Field');
$pick = fn(string $table, array $want) => implode(', ', array_intersect($want, $columns($table)));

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

// Last number in the name: "Pfila 19" -> 2019, "Sola 2008" -> 2008.
function yearFromName(string $n): ?int
{
    if (!preg_match('/(\d+)\D*$/', $n, $m)) {
        return null;
    }
    $d = $m[1];
    if (strlen($d) === 4 && $d >= 1990 && $d <= date('Y')) {
        return (int)$d;
    }
    if (strlen($d) === 2) {
        return (int)$d <= (int)date('y') ? 2000 + (int)$d : 1900 + (int)$d;
    }
    return null;
}

function folderName(string $n): string
{
    $n = preg_replace('/[\/\\\\:*?"<>|\x00-\x1F]+/u', '-', html_entity_decode($n, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return trim(preg_replace('/[\s_]+/u', ' ', $n), " .-") ?: 'Ohne Namen';
}

$users = [];
foreach ($pdo->query("SELECT user_id, user_username FROM `{$p}users`") as $u) {
    $users[$u['user_id']] = $u['user_username'];
}

$albums = [];
$sql = "SELECT " . $pick('albums', ['album_id', 'album_name', 'album_user_id', 'album_date', 'album_parent_id'])
    . " FROM `{$p}albums` ORDER BY album_name ASC";
foreach ($pdo->query($sql) as $a) {
    $albums[$a['album_id']] = $a + ['images' => 0, 'missing' => 0, 'years' => [], 'taken' => []];
}

$unassigned = [];   // "upload year;taken year" => [count, missing]
$storage = $pick('images', ['image_storage_id']);
$sql = "SELECT " . $pick('images', ['image_id', 'image_name', 'image_extension', 'image_date', 'image_date_gmt',
        'image_album_id', 'image_path', 'image_storage_id', 'image_original_exifdata']) . " FROM `{$p}images`";
$total = $missingTotal = $external = 0;
foreach ($pdo->query($sql) as $i) {
    $total++;
    if ($storage && !empty($i['image_storage_id'])) {
        $external++;   // stored on an external storage, not on this server
    }
    $path = findFile($alt, $i);
    $found = $path !== null;
    $missingTotal += $found ? 0 : 1;
    $year = (int)substr((string)$i['image_date'], 0, 4);
    $taken = takenYear($alt, $i, $path) ?? 'none';
    $a = $i['image_album_id'] ?? null;
    if ($a !== null && isset($albums[$a])) {
        $albums[$a]['images']++;
        $albums[$a]['missing'] += $found ? 0 : 1;
        $albums[$a]['years'][$year] = ($albums[$a]['years'][$year] ?? 0) + 1;
        $albums[$a]['taken'][$taken] = ($albums[$a]['taken'][$taken] ?? 0) + 1;
    } else {
        $k = "$year;$taken";
        $unassigned[$k][0] = ($unassigned[$k][0] ?? 0) + 1;
        $unassigned[$k][1] = ($unassigned[$k][1] ?? 0) + ($found ? 0 : 1);
    }
}

// Suggest a year and a folder per album, then mark what needs a decision.
$targets = [];
foreach ($albums as $id => &$a) {
    ksort($a['years']);
    $fromName = yearFromName((string)$a['album_name']);
    ksort($a['taken']);
    $uploadYears = array_keys($a['years']);
    $known = array_filter($a['taken'], fn($y) => $y !== 'none', ARRAY_FILTER_USE_KEY);
    arsort($known);
    $mostTaken = array_key_first($known);
    $a['from_name'] = $fromName;
    $a['folder'] = folderName((string)$a['album_name']);
    $notes = [];
    if ($fromName !== null) {
        $a['year'] = $fromName;
        if ($known && !isset($known[$fromName])) {
            $notes[] = 'year in name differs from date taken';
        } elseif (!$known && $uploadYears && $fromName > max($uploadYears)) {
            $notes[] = 'year in name is after the upload';
        } elseif (!$known && $uploadYears && max($uploadYears) - $fromName > 1) {
            $notes[] = 'uploaded more than a year later, no date taken';
        }
    } elseif ($mostTaken !== null) {
        $a['year'] = $mostTaken;
        $notes[] = count($known) > 1 ? 'no year in name, most common year taken used' : 'no year in name, year taken used';
    } else {
        $a['year'] = count($uploadYears) === 1 ? $uploadYears[0] : '';
        $notes[] = 'no year in name and no date taken, upload year used';
    }
    if ($a['images'] === 0) {
        $notes[] = 'empty';
    }
    if ($a['missing']) {
        $notes[] = "{$a['missing']} files missing";
    }
    if (!empty($a['album_parent_id'])) {
        $notes[] = "inside album {$a['album_parent_id']}";
    }
    $a['notes'] = $notes;
    $targets[mb_strtolower("{$a['year']}/{$a['folder']}")][] = $id;
}
unset($a);
foreach ($targets as $ids) {
    if (count($ids) > 1) {
        foreach ($ids as $id) {
            $albums[$id]['notes'][] = 'same folder as album ' . implode(', ', array_diff($ids, [$id]));
        }
    }
}

@mkdir(__DIR__ . '/migrate', 0700);
$out = fopen(__DIR__ . '/migrate/albums.csv', 'w');
fwrite($out, "\xEF\xBB\xBF");   // so that Excel reads it as UTF-8
fputcsv($out, ['album_id', 'album_name', 'user', 'images', 'upload_years', 'taken_years', 'year_from_name', 'year', 'folder', 'note'], ';');
foreach ($albums as $id => $a) {
    $years = implode(' ', array_map(fn($y, $n) => "$y:$n", array_keys($a['years']), $a['years']));
    $taken = implode(' ', array_map(fn($y, $n) => "$y:$n", array_keys($a['taken']), $a['taken']));
    fputcsv($out, [$id, $a['album_name'], $users[$a['album_user_id']] ?? '', $a['images'], $years, $taken,
        $a['from_name'] ?? '', $a['year'], $a['folder'], implode('; ', $a['notes'])], ';');
}
fclose($out);

ksort($unassigned);
$out = fopen(__DIR__ . '/migrate/unassigned.csv', 'w');
fputcsv($out, ['upload_year', 'taken_year', 'images', 'missing_files', 'folder'], ';');
foreach ($unassigned as $k => [$n, $m]) {
    [$y, $t] = explode(';', (string)$k);
    fputcsv($out, [$y, $t, $n, ($t === 'none' ? $y : $t) . '/Ohne Album'], ';');
}
fclose($out);

$open = count(array_filter($albums, fn($a) => $a['notes']));
echo "Photos: $total, of which ", array_sum(array_column($unassigned, 0)), " in no album, $missingTotal files not found",
    $external ? ", $external on an external storage" : '', "\n";
echo 'Albums: ', count($albums), ", of which $open need a look (column note)\n";
echo "Written: migrate/albums.csv and migrate/unassigned.csv\n";
