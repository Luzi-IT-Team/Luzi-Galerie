<?php
/**
 * Small read-only photo gallery with MiData (hitobito) login.
 * Shows a folder tree, never writes to it, and serves nothing without a valid login.
 */
declare(strict_types=1);

const HEIC = ['heic', 'heif'];
// iPhone photos are shown directly if the server can read them, otherwise after nightly.php has converted them
define('IMAGES', ['jpg', 'jpeg', 'png', 'webp', 'gif',
    ...(extension_loaded('imagick') && Imagick::queryFormats('HEIC') ? HEIC : [])]);
const VIDEOS = ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm'];
// Opened in a new tab, in the browser's PDF viewer
const DOCS = ['pdf' => 'application/pdf'];
const SIZES = ['s' => 480, 'l' => 2048];
// Folder order: these first, then years (newest first), then these, then all others alphabetically
const FOLDERS_FIRST = ['cervelou'];
const FOLDERS_AFTER_YEARS = ['archiv'];
// A photo with this name (any image type) is the folder's cover and is not listed with the photos
const COVER = 'titelbild';

ini_set('display_errors', '0');
$private = dirname(__DIR__) . '/galerie-privat';
$config = is_file("$private/config.php") ? require "$private/config.php" : null;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');

if (!is_array($config)) {
    fail(500, 'Die Einstellungen fehlen (galerie-privat/config.php).');
}
foreach (['base_url', 'photos', 'midata_url', 'client_id', 'client_secret', 'allowed_groups'] as $key) {
    if (empty($config[$key])) {
        fail(500, "In config.php fehlt der Wert «{$key}».");
    }
}
$root = realpath($config['photos']);
if ($root === false || !is_dir($root)) {
    fail(500, 'Der Fotoordner wurde nicht gefunden. Stimmen der Pfad und open_basedir?');
}

// ---------------------------------------------------------------- Login

if (isset($_GET['logout'])) {
    drop_cookie('galerie');
    page('Abgemeldet', login_box('Du bist abgemeldet.'));
}
if (isset($_GET['login'])) {
    start_login((string)($_GET['d'] ?? ''));
}
if (isset($_GET['state'])) {
    finish_login();
}
if (read_cookie('galerie') === null) {
    if (isset($_GET['t']) || isset($_GET['o'])) {
        fail(401, 'Bitte melde dich an.');
    }
    http_response_code(401);
    page('Anmelden', login_box('Diese Fotos sind nur für Mitglieder.', (string)($_GET['d'] ?? '')));
}

// ---------------------------------------------------------------- Pages for members

if (isset($_GET['t'])) {
    send_image(resolve((string)$_GET['t'], false), (string)($_GET['s'] ?? 's'));
}
if (isset($_GET['o'])) {
    send_original(resolve((string)$_GET['o'], false));
}
show_folder(resolve((string)($_GET['d'] ?? ''), true));

// ---------------------------------------------------------------- Login functions

/** Changing the client secret or the groups logs everyone out. */
function key_for(string $purpose): string
{
    global $config;
    return hash_hmac('sha256', $purpose . '|' . json_encode(array_values($config['allowed_groups'])), $config['client_secret'], true);
}

function b64(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function cookie_options(int $expires): array
{
    global $config;
    return ['expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => str_starts_with($config['base_url'], 'https://')];
}

function write_cookie(string $name, array $data, int $seconds): void
{
    $data['exp'] = time() + $seconds;
    $body = b64(json_encode($data, JSON_THROW_ON_ERROR));
    setcookie($name, $body . '.' . b64(hash_hmac('sha256', $body, key_for($name), true)), cookie_options($data['exp']));
}

function read_cookie(string $name): ?array
{
    $value = $_COOKIE[$name] ?? null;
    if (!is_string($value) || substr_count($value, '.') !== 1) {
        return null;
    }
    [$body, $signature] = explode('.', $value);
    if (!hash_equals(b64(hash_hmac('sha256', $body, key_for($name), true)), $signature)) {
        return null;
    }
    $data = json_decode((string)base64_decode(strtr($body, '-_', '+/')), true);
    return is_array($data) && ($data['exp'] ?? 0) > time() ? $data : null;
}

function drop_cookie(string $name): void
{
    setcookie($name, '', cookie_options(1));
}

function start_login(string $folder): never
{
    global $config;
    $state = b64(random_bytes(24));
    $verifier = b64(random_bytes(48));
    write_cookie('galerie_login', ['state' => $state, 'verifier' => $verifier, 'd' => $folder], 600);
    redirect($config['midata_url'] . '/oauth/authorize?' . http_build_query([
        'response_type' => 'code',
        'client_id' => $config['client_id'],
        'redirect_uri' => $config['base_url'] . '/index.php',
        'scope' => 'with_roles',
        'state' => $state,
        'code_challenge' => b64(hash('sha256', $verifier, true)),
        'code_challenge_method' => 'S256',
    ]));
}

function finish_login(): never
{
    global $config, $private;
    $login = read_cookie('galerie_login');
    drop_cookie('galerie_login');
    if ($login === null || !is_string($_GET['state']) || !hash_equals($login['state'], $_GET['state'])) {
        fail(400, 'Die Anmeldung ist abgelaufen. Bitte versuche es nochmals.', true);
    }
    if (!isset($_GET['code']) || !is_string($_GET['code'])) {
        fail(403, 'Die Anmeldung wurde abgebrochen.', true);
    }
    $token = midata('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $config['client_id'],
        'client_secret' => $config['client_secret'],
        'redirect_uri' => $config['base_url'] . '/index.php',
        'code' => $_GET['code'],
        'code_verifier' => $login['verifier'],
    ]);
    $profile = isset($token['access_token']) && is_string($token['access_token'])
        ? midata('/oauth/profile', null, ['Authorization: Bearer ' . $token['access_token'], 'X-Scope: with_roles'])
        : null;
    if (!isset($profile['id']) || !is_array($profile['roles'] ?? null)) {
        fail(502, 'MiData hat nicht richtig geantwortet. Bitte versuche es später nochmals.', true);
    }
    $groups = array_map(fn($role) => (int)($role['group_id'] ?? 0), $profile['roles']);
    if (!array_intersect($groups, array_map('intval', $config['allowed_groups']))) {
        $list = implode(', ', array_unique($groups)) ?: 'keine';
        fail(403, 'Dein MiData-Konto gehört zu keiner Gruppe, die diese Fotos sehen darf. Bitte schick den Webmastern diese Gruppen-IDs mit: ' . $list, true);
    }
    // Only the expiry time is kept: no name, e-mail or MiData token
    write_cookie('galerie', [], max(1, (int)($config['login_hours'] ?? 12)) * 3600);
    redirect($config['base_url'] . '/index.php' . ($login['d'] !== '' ? '?d=' . rawurlencode($login['d']) : ''));
}

function midata(string $path, ?array $post, array $headers = []): ?array
{
    global $config;
    $curl = curl_init($config['midata_url'] . $path);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Accept: application/json', ...$headers],
    ]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($status !== 200) {
        error_log("Galerie: MiData $path answered $status " . curl_error($curl));
        return null;
    }
    $data = json_decode((string)$body, true);
    return is_array($data) ? $data : null;
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 302);
    exit;
}

// ---------------------------------------------------------------- Files

/** Turns a path from the address into a real one. Hidden files and anything outside the photo folder are "not found". */
function resolve(string $path, bool $folder): string
{
    global $root;
    $path = trim($path, '/');
    if (str_contains($path, "\0") || preg_match('~(^|/)\.~', $path)) {
        fail(404, 'Nicht gefunden.');
    }
    $real = realpath($path === '' ? $root : "$root/$path");
    if ($real === false || ($real !== $root && !str_starts_with($real, $root . DIRECTORY_SEPARATOR))
        || ($folder ? !is_dir($real) : !is_file($real)) || !is_readable($real)) {
        fail(404, 'Nicht gefunden.');
    }
    return $real;
}

function extension(string $name): string
{
    return strtolower(pathinfo($name, PATHINFO_EXTENSION));
}

function relative(string $real): string
{
    global $root;
    return ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($root))), '/');
}

function folder_rank(string $name): int
{
    $lower = mb_strtolower($name);
    return match (true) {
        in_array($lower, FOLDERS_FIRST, true) => 0,
        (bool)preg_match('/^(19|20)\d\d/', $name) => 1,
        in_array($lower, FOLDERS_AFTER_YEARS, true) => 2,
        default => 3,
    };
}

/** @return array{0: string[], 1: string[], 2: ?string} folders, photos and videos, and the cover photo if there is one */
function contents(string $folder): array
{
    $folders = $media = [];
    $cover = null;
    foreach (scandir($folder) ?: [] as $name) {
        if ($name[0] === '.' || is_link("$folder/$name")) {
            continue;
        }
        if (is_dir("$folder/$name")) {
            $folders[] = $name;
        } elseif (in_array(extension($name), IMAGES, true)
            && mb_strtolower(pathinfo($name, PATHINFO_FILENAME)) === COVER) {
            $cover = $name;
        } elseif (in_array(extension($name), IMAGES, true) || isset(VIDEOS[extension($name)]) || isset(DOCS[extension($name)])) {
            $media[] = $name;
        }
    }
    usort($folders, fn($a, $b) => (folder_rank($a) <=> folder_rank($b))
        ?: (folder_rank($a) === 1 ? strnatcasecmp($b, $a) : strnatcasecmp($a, $b)));
    natcasesort($media);
    return [$folders, array_values($media), $cover];
}

/** The folder's cover photo, else the first photo of the folder or its subfolders */
function cover(string $folder, int $depth = 0): ?string
{
    [$folders, $media, $cover] = contents($folder);
    if ($cover !== null) {
        return "$folder/$cover";
    }
    foreach ($media as $name) {
        if (in_array(extension($name), IMAGES, true)) {
            return "$folder/$name";
        }
    }
    foreach ($depth < 3 ? array_slice($folders, 0, 5) : [] as $name) {
        if (($found = cover("$folder/$name", $depth + 1)) !== null) {
            return $found;
        }
    }
    return null;
}

/** Sends a smaller copy without any metadata (no GPS position) */
function send_image(string $file, string $size): never
{
    global $private;
    if (!in_array(extension($file), IMAGES, true) || !isset(SIZES[$size])) {
        fail(404, 'Nicht gefunden.');
    }
    $cache = "$private/cache";
    if (!is_dir($cache) && !@mkdir($cache, 0700, true) && !is_dir($cache)) {
        fail(500, 'Der Ordner galerie-privat/cache kann nicht erstellt werden.');
    }
    $target = $cache . '/' . hash('sha256', $file . '|' . filemtime($file) . '|' . filesize($file)) . "-$size.jpg";
    if (!is_file($target)) {
        // At most two photos at once, so that a big folder does not overload the hosting
        $lock = fopen($cache . '/lock-' . random_int(0, 1), 'c');
        flock($lock, LOCK_EX);
        if (!is_file($target)) {
            $temp = "$target." . bin2hex(random_bytes(4));
            if (!shrink($file, $temp, SIZES[$size])) {
                @unlink($temp);
                error_log("Galerie: cannot read image $file");
                fail(415, 'Dieses Bild kann nicht angezeigt werden.');
            }
            rename($temp, $target);
        }
        flock($lock, LOCK_UN);
        if (random_int(1, 200) === 1) {
            foreach (glob("$cache/*.jpg*") ?: [] as $old) {
                if (filemtime($old) < time() - 90 * 86400) {
                    @unlink($old);
                }
            }
        }
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($target));
    header('Cache-Control: private, max-age=86400');
    readfile($target);
    exit;
}

function shrink(string $file, string $target, int $max): bool
{
    @set_time_limit(60);
    @ini_set('memory_limit', '512M');
    if (in_array(extension($file), HEIC, true)) {
        return shrink_heic($file, $target, $max);
    }
    $info = @getimagesize($file);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true) || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 120_000_000) {
        return false;
    }
    if (extension_loaded('imagick')) {
        try {
            $image = new Imagick();
            $image->setOption('jpeg:size', ($max * 2) . 'x' . ($max * 2));
            $image->readImageBlob((string)file_get_contents($file));
            $image->setIteratorIndex(0);
            $image = $image->getImage();
            $image->autoOrient();
            $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            if ($image->getImageWidth() > $max || $image->getImageHeight() > $max) {
                $image->thumbnailImage($max, $max, true);
            }
            $image->setImageBackgroundColor('white');
            $image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            $image->stripImage();
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(82);
            return $image->writeImage('jpeg:' . $target);
        } catch (Throwable) {
            // try again with GD
        }
    }
    $source = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
        IMAGETYPE_PNG => @imagecreatefrompng($file),
        IMAGETYPE_WEBP => @imagecreatefromwebp($file),
        IMAGETYPE_GIF => @imagecreatefromgif($file),
        default => false,
    };
    if (!$source) {
        return false;
    }
    $scale = min(1, $max / max($info[0], $info[1]));
    $width = max(1, (int)round($info[0] * $scale));
    $height = max(1, (int)round($info[1] * $scale));
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
    $exif = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? @exif_read_data($file) : [];
    $turn = $exif['Orientation'] ?? 1;
    if (in_array($turn, [2, 4, 5, 7], true)) {
        imageflip($image, $turn === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
    }
    $angle = [3 => 180, 5 => 90, 6 => -90, 7 => -90, 8 => 90][$turn] ?? 0;
    if ($angle !== 0) {
        $image = imagerotate($image, $angle, 0);
    }
    return imagejpeg($image, $target, 82);
}

function shrink_heic(string $file, string $target, int $max): bool
{
    if (substr((string)file_get_contents($file, false, null, 0, 12), 4, 4) !== 'ftyp') {
        return false;
    }
    try {
        $image = new Imagick();
        $image->setFormat('heic');
        $image->readImageBlob((string)file_get_contents($file));
        $image->setIteratorIndex(0);
        $image = $image->getImage(); // already turned the right way by the HEIC decoder
        $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        if ($image->getImageWidth() > $max || $image->getImageHeight() > $max) {
            $image->thumbnailImage($max, $max, true);
        }
        $image->stripImage();
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(82);
        return $image->writeImage('jpeg:' . $target);
    } catch (Throwable) {
        return false;
    }
}

/** Videos, and photos if allow_originals is on. Supports seeking. */
function send_original(string $file): never
{
    global $config;
    $type = VIDEOS[extension($file)] ?? DOCS[extension($file)] ?? null;
    $photo = in_array(extension($file), IMAGES, true);
    if ($type === null && !($photo && !empty($config['allow_originals']))) {
        fail(404, 'Nicht gefunden.');
    }
    @set_time_limit(0);
    $size = filesize($file);
    [$start, $end] = [0, $size - 1];
    if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $range) && $range[1] . $range[2] !== '') {
        $start = $range[1] === '' ? max(0, $size - (int)$range[2]) : (int)$range[1];
        $end = $range[1] === '' || $range[2] === '' ? $size - 1 : min((int)$range[2], $size - 1);
        if ($start > $end) {
            header("Content-Range: bytes */$size");
            http_response_code(416);
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Type: ' . ($type ?? 'application/octet-stream'));
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($end - $start + 1));
    header('Content-Disposition: ' . ($photo ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode(basename($file)));
    while (ob_get_level()) {
        ob_end_clean();
    }
    $handle = fopen($file, 'rb');
    fseek($handle, $start);
    for ($left = $end - $start + 1; $left > 0 && !feof($handle) && !connection_aborted(); $left -= strlen($chunk)) {
        $chunk = (string)fread($handle, min(262144, $left));
        echo $chunk;
        flush();
    }
    exit;
}

// ---------------------------------------------------------------- HTML

function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function link_to(string $parameter, string $path, string $more = ''): string
{
    return h('?' . $parameter . '=' . rawurlencode($path) . $more);
}

function show_folder(string $folder): never
{
    global $config;
    $path = relative($folder);
    [$folders, $media] = contents($folder);
    $prefix = $path === '' ? '' : "$path/";
    $parts = $path === '' ? [] : explode('/', $path);

    $html = '<nav aria-label="Ordner"><a href="?">Alle Fotos</a>';
    foreach ($parts as $i => $part) {
        $html .= ' <span>/</span> ' . ($i === count($parts) - 1 ? '<b>' . h($part) . '</b>'
                : '<a href="' . link_to('d', implode('/', array_slice($parts, 0, $i + 1))) . '">' . h($part) . '</a>');
    }
    $html .= '</nav>';

    if ($folders) {
        $html .= '<ul class="folders">';
        foreach ($folders as $name) {
            $cover = cover("$folder/$name");
            $html .= '<li><a href="' . link_to('d', $prefix . $name) . '"><span class="cover">'
                . ($cover ? '<img loading="lazy" alt="" src="' . link_to('t', relative($cover)) . '">' : '')
                . '</span><strong>' . h($name) . '</strong></a></li>';
        }
        $html .= '</ul>';
    }
    if ($media) {
        $html .= '<ul class="photos">';
        foreach ($media as $name) {
            if (isset(DOCS[extension($name)])) {
                $html .= '<li><a class="video doc" target="_blank" rel="noopener" href="' . link_to('o', $prefix . $name) . '">'
                    . '<span>📄</span><small>' . h($name) . '</small></a></li>';
                continue;
            }
            $video = isset(VIDEOS[extension($name)]);
            $target = $video ? link_to('o', $prefix . $name) : link_to('t', $prefix . $name, '&s=l');
            $original = !$video && !empty($config['allow_originals']) ? ' data-original="' . link_to('o', $prefix . $name) . '"' : '';
            $html .= '<li><a href="' . $target . '" data-name="' . h($name) . '"' . ($video ? ' data-video class="video"' : '') . $original . '>'
                . ($video ? '<span>▶</span><small>' . h($name) . '</small>'
                    : '<img loading="lazy" alt="' . h($name) . '" src="' . link_to('t', $prefix . $name) . '">') . '</a></li>';
        }
        $html .= '</ul>';
    }
    if (!$folders && !$media) {
        $html .= '<p class="empty">Hier sind noch keine Fotos.</p>';
    }
    page($parts ? end($parts) : 'Alle Fotos', $html, true);
}

function login_box(string $text, string $folder = ''): string
{
    global $config;
    $contact = (string)($config['contact'] ?? '');
    return '<section class="box"><p>' . h($text) . '</p><a class="button" href="?login=1'
        . ($folder !== '' ? h('&d=' . rawurlencode($folder)) : '') . '">Mit MiData anmelden</a>'
        . ($contact !== '' ? '<p class="contact">Kein MiData-Konto oder Probleme beim Anmelden? Schreib den Webmastern: <a href="mailto:'
            . h($contact) . '">' . h($contact) . '</a></p>' : '')
        . '</section>';
}

function fail(int $status, string $text, bool $retry = false): never
{
    http_response_code($status);
    page('Hinweis', $retry ? login_box($text) : '<section class="box"><p>' . h($text) . '</p></section>');
}

function page(string $heading, string $content, bool $member = false): never
{
    global $config;
    $title = h((string)($config['title'] ?? 'Galerie'));
    $nonce = b64(random_bytes(16));
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; base-uri 'none'; frame-ancestors 'none'");
    $logout = $member ? '<a href="?logout=1">Abmelden</a>' : '';
    $heading = h($heading);
    echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>$heading – $title</title>
<style nonce="$nonce">
:root { color-scheme: light dark; --bg: light-dark(#fafaf8, #171816); --text: light-dark(#20231f, #ecede8);
  --soft: light-dark(#62675f, #a3a89e); --tile: light-dark(#e6e7e1, #2a2c28); --accent: light-dark(#2d6a4a, #8ccfa9); }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.5 system-ui, sans-serif; }
a { color: inherit; }
a:focus-visible, button:focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }
header { display: flex; justify-content: space-between; align-items: baseline; gap: 1rem; padding: 1.25rem clamp(1rem, 3vw, 2.5rem) .5rem; }
header strong { font-size: 1.25rem; }
header a { color: var(--soft); font-size: .9rem; }
main { padding: 0 clamp(1rem, 3vw, 2.5rem) 3rem; }
nav { padding: .25rem 0 1.25rem; color: var(--soft); overflow-wrap: anywhere; }
nav b { color: var(--text); }
ul { list-style: none; margin: 0 0 2rem; padding: 0; display: grid; }
.folders { gap: 1.25rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr)); }
.folders a { text-decoration: none; display: block; }
.folders strong { display: block; margin-top: .4rem; font-weight: 600; overflow-wrap: anywhere; }
.cover { display: block; aspect-ratio: 3 / 2; background: var(--tile); border-radius: 6px; overflow: hidden; }
.photos { gap: 6px; grid-template-columns: repeat(auto-fill, minmax(min(46%, 190px), 1fr)); }
.photos a { display: block; aspect-ratio: 1; background: var(--tile); border-radius: 3px; overflow: hidden; }
img { width: 100%; height: 100%; object-fit: cover; display: block; }
.video { display: grid !important; place-content: center; text-align: center; text-decoration: none; padding: .5rem; }
.video span { font-size: 2rem; } .video small { color: var(--soft); overflow-wrap: anywhere; }
.box { max-width: 26rem; margin: 14vh auto; text-align: center; font-size: 1.1rem; }
.button { display: inline-block; margin-top: .5rem; padding: .7rem 1.4rem; border-radius: 6px; background: #2d6a4a; color: #fff; text-decoration: none; font-weight: 600; }
.contact { margin-top: 2rem; color: var(--soft); font-size: .9rem; }
.empty { color: var(--soft); }
dialog { border: 0; padding: 0; width: 100vw; height: 100dvh; max-width: none; max-height: none; background: #0c0d0c; color: #eee; }
dialog img, dialog video { position: absolute; inset: 3.5rem 0 1rem; width: 100%; height: calc(100% - 4.5rem); object-fit: contain; }
dialog button, dialog .save { position: absolute; z-index: 1; border: 0; background: #0009; color: #fff; border-radius: 6px; min-width: 44px; height: 44px; font: inherit; font-size: 1.3rem; cursor: pointer; }
dialog .save { right: 64px; top: 8px; font-size: .95rem; padding: 0 .9rem; line-height: 44px; text-decoration: none; }
.close { right: 10px; top: 8px; } .back { left: 10px; top: 50%; } .next { right: 10px; top: 50%; }
.name { position: absolute; left: 16px; top: 17px; right: 190px; font-size: .9rem; color: #bbb; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
[hidden] { display: none !important; }
</style>
</head>
<body>
<header><strong>$title</strong>$logout</header>
<main>$content</main>
<dialog aria-label="Foto">
  <span class="name"></span><a class="save" hidden>Original</a>
  <button class="close" aria-label="Schliessen">✕</button>
  <button class="back" aria-label="Zurück">‹</button><button class="next" aria-label="Weiter">›</button>
  <img alt="" hidden><video controls playsinline hidden></video>
</dialog>
<script nonce="$nonce">
(() => {
  const items = [...document.querySelectorAll('.photos a:not(.doc)')], box = document.querySelector('dialog');
  if (!items.length || !box.showModal) return;
  const q = s => box.querySelector(s), img = q('img'), video = q('video'), save = q('.save');
  let at = 0, x = null;
  const show = i => {
    at = (i + items.length) % items.length;
    const a = items[at], film = 'video' in a.dataset;
    video.pause(); video.removeAttribute('src'); img.removeAttribute('src');
    img.hidden = film; video.hidden = !film; (film ? video : img).src = a.href;
    img.alt = q('.name').textContent = a.dataset.name;
    save.hidden = !a.dataset.original; if (a.dataset.original) save.href = a.dataset.original;
    const after = items[(at + 1) % items.length];
    if (!('video' in after.dataset)) new Image().src = after.href;
  };
  items.forEach((a, i) => a.addEventListener('click', e => {
    if (e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault(); show(i); box.showModal();
  }));
  q('.close').onclick = () => box.close();
  q('.back').onclick = () => show(at - 1);
  q('.next').onclick = () => show(at + 1);
  q('.back').hidden = q('.next').hidden = items.length < 2;
  box.addEventListener('close', () => { video.pause(); items[at].focus(); });
  box.addEventListener('keydown', e => {
    if (e.target === video) return;
    if (e.key === 'ArrowLeft') show(at - 1);
    if (e.key === 'ArrowRight') show(at + 1);
  });
  img.addEventListener('touchstart', e => { x = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
  img.addEventListener('touchend', e => {
    if (x === null) return;
    const move = e.changedTouches[0].clientX - x; x = null;
    if (Math.abs(move) > 50) show(at + (move < 0 ? 1 : -1));
  });
})();
</script>
</body>
</html>
HTML;
    exit;
}
