<?php
/**
 * Compresses large JPEGs and turns HEIC into JPEG in the photo folder.
 * Run it in Plesk: Geplante Aufgaben > PHP-Skript ausführen.
 * Mode 'test' in config.php only lists what would happen.
 *
 * A photo is replaced only after its new version was written and checked.
 */
declare(strict_types=1);

const QUALITY = 85;
const WAIT = 600;          // leave files alone for 10 minutes, they may still be uploading
const MAX_SECONDS = 900;   // then stop and continue at the next run

$config = require __DIR__ . '/config.php';
$root = realpath($config['photos'] ?? '');
$live = ($config['nightly'] ?? 'test') === 'on';
$max = max(800, (int)($config['max_side'] ?? 2560));
$wait = (int)($config['nightly_wait'] ?? WAIT);
$started = time();
@set_time_limit(0);
@ini_set('memory_limit', '1024M');

if ($root === false || !is_dir($root)) {
    exit("Photo folder not found. Check 'photos' in config.php and open_basedir.\n");
}
if (!extension_loaded('imagick')) {
    exit("The PHP extension imagick is missing. Turn it on in Plesk or ask the hosting support.\n");
}
$heic = (bool)Imagick::queryFormats('HEIC');
echo 'Mode: ', $live ? 'on' : "test (nothing is changed)", "\n";
echo 'HEIC: ', $heic ? 'supported' : 'NOT supported by this server, HEIC photos are left as they are', "\n";

$lock = fopen(__DIR__ . '/nightly.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Another run is still active.\n");
}

$files = [];
$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    fn($item) => $item->getFilename()[0] !== '.' && !$item->isLink()
), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
foreach ($walk as $item) {
    if (preg_match('/^(jpe?g|heic|heif)$/i', $item->getExtension()) && $item->getCTime() <= time() - $wait) {
        $files[] = $item->getPathname();
    }
}

$done = $failed = $before = $after = 0;
foreach ($files as $file) {
    if (time() - $started > MAX_SECONDS) {
        echo "Time is up, the rest follows at the next run.\n";
        break;
    }
    $isHeic = (bool)preg_match('/\.hei[cf]$/i', $file);
    if ($isHeic) {
        if (!$heic) {
            continue;
        }
        $target = substr($file, 0, -5) . '.jpg';
        // Never overwrite another photo with the same name
        for ($i = 1; file_exists($target); $i++) {
            $target = substr($file, 0, -5) . "-heic$i.jpg";
        }
    } else {
        $info = @getimagesize($file);
        if (!$info || $info[2] !== IMAGETYPE_JPEG || max($info[0], $info[1]) <= $max) {
            continue; // small enough already, so nothing is compressed twice
        }
        $target = $file;
    }
    $name = substr($file, strlen($root) + 1);
    $old = (int)filesize($file);
    $modified = (int)filemtime($file);
    if (!$live) {
        echo 'would ', $isHeic ? 'convert ' : 'compress', " $name (", mb($old), ")\n";
        $done++;
        continue;
    }
    $temp = dirname($file) . '/.galerie-' . bin2hex(random_bytes(6)) . '.tmp';
    try {
        [$width, $height] = convert($file, $temp, $max, $isHeic);
        clearstatcache();
        $check = @getimagesize($temp);
        if (!$check || $check[2] !== IMAGETYPE_JPEG || $check[0] !== $width || $check[1] !== $height) {
            throw new RuntimeException('the new file is not valid');
        }
        if (filesize($file) !== $old) {
            throw new RuntimeException('the photo changed meanwhile');
        }
        @chmod($temp, fileperms($file) & 0777);
        if (!rename($temp, $target)) {
            throw new RuntimeException('cannot write to this folder');
        }
        clearstatcache();
        if ($isHeic) {
            @touch($target, $modified);
        }
        if ($isHeic && !unlink($file)) {
            throw new RuntimeException('converted, but the HEIC file could not be removed');
        }
        $new = (int)filesize($target);
        echo $isHeic ? 'converted  ' : 'compressed ', "$name: ", mb($old), ' -> ', mb($new), "\n";
        $done++;
        $before += $old;
        $after += $new;
    } catch (Throwable $error) {
        @unlink($temp);
        echo "FAILED     $name: ", $error->getMessage(), "\n";
        $failed++;
    }
}
echo "$done photos, $failed failed", $live ? ', saved ' . mb($before - $after) : '', "\n";

/** @return array{0: int, 1: int} size of the new photo. Keeps the date taken and the colour profile. */
function convert(string $file, string $temp, int $max, bool $isHeic): array
{
    $image = new Imagick();
    $image->setFormat($isHeic ? 'heic' : 'jpeg');
    $image->readImageBlob((string)file_get_contents($file));
    $image->setIteratorIndex(0);
    $image = $image->getImage();
    if (!$isHeic) {
        $image->autoOrient(); // the HEIC decoder has already done this
    }
    // Some HEIC decoders deliver the EXIF data without its header, and the date would get lost
    $exif = $isHeic ? ($image->getImageProfiles('exif', true)['exif'] ?? '') : '';
    if ($exif !== '' && !str_starts_with($exif, "Exif\0\0")) {
        $image->setImageProfile('exif', "Exif\0\0" . $exif);
    }
    $image->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
    if (max($image->getImageWidth(), $image->getImageHeight()) > $max) {
        $image->resizeImage($max, $max, Imagick::FILTER_LANCZOS, 1, true);
    }
    $image->setImageFormat('jpeg');
    $image->setImageCompression(Imagick::COMPRESSION_JPEG);
    $image->setImageCompressionQuality(QUALITY);
    if (!$image->writeImage('jpeg:' . $temp)) {
        throw new RuntimeException('cannot write the new file');
    }
    return [$image->getImageWidth(), $image->getImageHeight()];
}

function mb(int $bytes): string
{
    return number_format($bytes / 1e6, 1) . ' MB';
}
