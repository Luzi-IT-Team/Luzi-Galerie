<?php
/**
 * Step 2 of moving the photos over from the old Chevereto gallery: copies every photo
 * into the photo folder, sorted as decided in migrate-albums.csv and migrate-unassigned.csv.
 *
 *   php8.3 migrate-copy.php          test: copies nothing, writes the plan to migrate/plan.csv
 *   php8.3 migrate-copy.php run      copies
 *
 * A second argument gives another path to the old gallery. The old gallery is only read.
 * Existing files are never overwritten: a name that is taken gets " (2)" and so on.
 * Every copied photo is written to migrate/copied.csv, so a stopped run can simply be started again.
 */
declare(strict_types=1);

$live = ($argv[1] ?? '') === 'run';
$alt = $argv[2] ?? null;
require __DIR__ . '/migrate-lib.php';
@set_time_limit(0);

// The configured photo folder, or the one next to the gallery when the path differs here (SSH chroot).
$config = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
$photos = (($config['photos'] ?? '') !== '' ? realpath($config['photos']) : false)
    ?: realpath(__DIR__ . '/../../galerie-fotos');
if ($photos === false || !is_dir($photos)) {
    exit("Photo folder not found.\n");
}
echo 'Mode: ', $live ? 'run' : 'test (nothing is copied)', "\nPhotos go to: $photos\n";

function readCsv(string $file): array
{
    $rows = array_map(fn($l) => str_getcsv($l, ';', '"', ''),
        file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', $rows[0][0]);
    $head = array_shift($rows);
    return array_map(fn($r) => array_combine($head, array_pad($r, count($head), '')), $rows);
}

// A relative folder path from the CSV files. Refuses anything that could leave the photo folder or hide files.
function safePath(string $p): string
{
    $parts = explode('/', trim($p));
    foreach ($parts as $part) {
        if (trim($part) === '' || $part[0] === '.' || preg_match('/[\\\\\x00-\x1F]/', $part)) {
            exit("Folder \"$p\" is not allowed, check the CSV files.\n");
        }
    }
    return implode('/', array_map('trim', $parts));
}

$albumDir = [];
foreach (readCsv(__DIR__ . '/migrate-albums.csv') as $r) {
    $albumDir[$r['album_id']] = safePath($r['year'] . '/' . $r['folder']);
}
$looseDir = [];
foreach (readCsv(__DIR__ . '/migrate-unassigned.csv') as $r) {
    $looseDir[$r['upload_year'] . ';' . $r['taken_year']] = safePath($r['folder']);
}

@mkdir(__DIR__ . '/migrate', 0700);
$logFile = __DIR__ . '/migrate/copied.csv';
$done = [];
if (is_file($logFile)) {
    foreach (file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
        $done[strtok($l, ';')] = true;
    }
}
$log = $live ? fopen($logFile, 'a') : null;
$plan = fopen(__DIR__ . '/migrate/plan.csv', 'w');
fputcsv($plan, ['image_id', 'from', 'to', 'note'], ';', '"', '');

$used = [];                    // lower-case target paths taken in this run
$perFolder = $problems = [];
$copied = $skipped = $failed = 0;
foreach ($images() as $i) {
    $id = (string)$i['image_id'];
    if (isset($done[$id])) {
        $skipped++;
        continue;
    }
    $from = findFile($alt, $i);
    if ($from === null) {
        $problems[] = "Photo $id: file not found";
        continue;
    }
    $album = (string)($i['image_album_id'] ?? '');
    if (isset($albumDir[$album])) {
        $dir = $albumDir[$album];
    } else {
        $key = substr((string)$i['image_date'], 0, 4) . ';' . (takenYear($alt, $i, $from) ?? 'none');
        if (!isset($looseDir[$key])) {
            $problems[] = "Photo $id: no folder for album \"$album\" or for $key in migrate-unassigned.csv";
            continue;
        }
        $dir = $looseDir[$key];
    }

    // Original name if Chevereto kept it, else its own name. Never an existing one.
    $ext = strtolower((string)$i['image_extension']);
    $name = basename(str_replace('\\', '/', (string)($i['image_original_filename'] ?? '')));
    $name = trim(preg_replace('/[\x00-\x1F\/:*?"<>|]+/', '-', $name), " .-");
    $base = $name === '' ? (string)$i['image_name'] : preg_replace('/\.[^.]+$/', '', $name);
    $note = '';
    for ($n = 1; ; $n++) {
        $file = $base . ($n > 1 ? " ($n)" : '') . ".$ext";
        $to = "$dir/$file";
        if (!isset($used[mb_strtolower($to)]) && !file_exists("$photos/$to")) {
            break;
        }
        $note = 'name was taken';
    }
    $used[mb_strtolower($to)] = true;
    $perFolder[$dir] = ($perFolder[$dir] ?? 0) + 1;
    fputcsv($plan, [$id, $from, $to, $note], ';', '"', '');
    if (!$live) {
        continue;
    }

    // Copy under a hidden name first, so that neither the gallery nor nightly.php sees a half-written file.
    $target = "$photos/$to";
    $tmp = "$photos/$dir/.migrate-$id.tmp";
    if (!is_dir("$photos/$dir") && !mkdir("$photos/$dir", 0755, true)) {
        $problems[] = "Photo $id: cannot create folder $dir";
        $failed++;
        continue;
    }
    if (!copy("$alt/$from", $tmp) || filesize($tmp) !== filesize("$alt/$from") || !rename($tmp, $target)) {
        @unlink($tmp);
        $problems[] = "Photo $id: copy to $to failed";
        $failed++;
        continue;
    }
    touch($target, filemtime("$alt/$from"));
    fwrite($log, "$id;$to\n");
    $copied++;
}
fclose($plan);

ksort($perFolder, SORT_NATURAL | SORT_FLAG_CASE);
foreach ($perFolder as $dir => $n) {
    printf("%5d  %s%s\n", $n, $dir, is_dir("$photos/$dir") && !$live ? '  (folder exists already)' : '');
}
foreach ($problems as $p) {
    echo "$p\n";
}
echo $live ? "$copied photos copied, $failed failed" : array_sum($perFolder) . ' photos would be copied',
    ", $skipped copied in an earlier run\n";
echo "Full list: migrate/plan.csv\n";
