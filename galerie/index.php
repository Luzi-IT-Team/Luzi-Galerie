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
// MiData logo (PBS) for the login button, the same as on cloud.stluzi.ch
const MIDATA_ICON = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" aria-hidden="true" focusable="false" viewBox="0 0 69 69" fill-rule="nonzero" stroke-linejoin="round" stroke-miterlimit="2" fill="#fff"><path d="M23.167 34.561c0-5.115-1.948-9.597-4.87-12.099-2.921 2.503-4.87 6.984-4.87 12.099s1.948 9.596 4.87 12.098c2.921-2.503 4.87-6.984 4.87-12.098zm-12.385 9.643a10.43 10.43 0 0 0-2.467-1.396 7.46 7.46 0 0 0-2.693-.434 8.3 8.3 0 0 0-.971.084l-.253 3.693a9.8 9.8 0 0 1 2.791-.203c1.296.113 2.566.431 3.764.941 1.238.527 2.427 1.165 3.553 1.904-.936-1.754-2.199-3.312-3.723-4.589zm-.257 12.956c2.047-.042 3.719-1.713 3.76-3.76-2.047.041-3.719 1.712-3.76 3.76zm7.701 4.32a5.14 5.14 0 0 0 0-7.089 5.14 5.14 0 0 0 0 7.089zm37.486-34.352l.033-.178c.015-.098.022-.212.03-.324l.021-.242.001-.075c0-1.377-1.133-2.51-2.51-2.51h-.046c-1.094-.005-2.503.809-4.415 2.405l-4.2 3.402 4.2 3.401c1.912 1.596 3.321 2.41 4.415 2.405l.045.001c1.378 0 2.511-1.134 2.511-2.511l-.001-.075c0-.082-.016-.161-.021-.241l-.03-.325-.033-.178-.219-.974a10.17 10.17 0 0 1 0-3.007c.06-.356.152-.645.219-.975zM25.925 57.16c-.041-2.047-1.712-3.719-3.759-3.76.041 2.047 1.713 3.718 3.759 3.76zm14.624-41.7l-.2-.037c-.11-.017-.238-.025-.365-.033l-.271-.025-.083-.001a2.83 2.83 0 0 0-2.817 2.817v.051c-.005 1.227.909 2.808 2.698 4.953l3.817 4.711 3.817-4.711c1.633-1.956 2.528-3.44 2.669-4.617l-3.766-3.093-1.033.231a11.44 11.44 0 0 1-3.373 0c-.4-.066-.723-.17-1.094-.245zm-7.133 8.339c-.015 0-.03-.001-.046-.001-1.377 0-2.511 1.134-2.511 2.511l.002.075c0 .082.016.161.021.241l.03.325.033.178.219.974a10.17 10.17 0 0 1 0 3.007c-.06.356-.152.645-.219.975l-.033.178c-.015.098-.022.212-.03.324l-.021.242-.002.075c0 1.377 1.134 2.51 2.511 2.51h.046c1.094.005 2.503-.809 4.415-2.405l4.2-3.401-4.2-3.402c-1.912-1.596-3.321-2.41-4.415-2.405zm-4.01 22.149c1.281-.097 2.569.066 3.785.48.906.271 1.767.673 2.558 1.193a3.92 3.92 0 0 0-.59-3.332c-.976-1.31-2.557-2.033-4.186-1.915a7.46 7.46 0 0 0-2.693.434 10.43 10.43 0 0 0-2.467 1.396 15.53 15.53 0 0 0-3.723 4.589 22.67 22.67 0 0 1 3.554-1.904c1.197-.51 2.467-.827 3.763-.941z"/><path d="M58.264 26.582l-.259 1.159c-.107.616-.154 1.24-.138 1.865v.001c-.016.625.03 1.249.138 1.865.073.439.186.793.268 1.2l.041.22c.019.121.027.26.037.399l.027.297c.101 2.076-1.517 3.87-3.593 3.983-.71 0-1.697.059-4.101-1.833-.633-.499-6.054-6.128-6.057-6.131h0v-.001h0l6.057-6.13c.82-.708 1.758-1.266 2.771-1.651l-2.285-2.074-.963 1.35c-.558.71-6.874 6.792-6.878 6.795v.001h0v-.001c-.004-.003-6.32-6.085-6.878-6.795-2.122-2.695-2.057-3.802-2.057-4.599V16.5a4.29 4.29 0 0 1 4.467-4.03c.114 0 .222.022.334.03l.449.041.245.046 1.346.301a10.92 10.92 0 0 0 1.596.154C35.362 7.475 27.089 3.078 18.297 0 13.225 8.202 9.116 18.782 6.518 30.412c-.734 3.308-1.286 6.654-1.654 10.023.352-.034.706-.044 1.06-.032 2.252.148 4.344 1.224 5.773 2.971 1.347 1.562 2.309 3.418 2.807 5.419a19.99 19.99 0 0 0-3.654-1.04 16.05 16.05 0 0 0-3.665-.142 8.55 8.55 0 0 0-2.857.744c-.097 3.937.06 7.875.474 11.791a106.27 106.27 0 0 0 12.21 4.521 7.09 7.09 0 0 1-1.633-4.582 6.89 6.89 0 0 1 2.847-5.693c1.821 1.318 2.885 3.447 2.846 5.693a7 7 0 0 1-2.163 5.139c3.232.897 6.507 1.628 9.813 2.189a106.37 106.37 0 0 0 25.536 1.342 109.07 109.07 0 0 0 9.08-25.64c.661-2.954 1.198-5.882 1.618-8.763-2.033-2.616-4.269-5.216-6.692-7.769zm-47.083 5.844a17.22 17.22 0 0 1 7.116-14.234 17.22 17.22 0 0 1 7.117 14.234 17.22 17.22 0 0 1-7.117 14.233 17.22 17.22 0 0 1-7.116-14.233h0zm1.594 25.504c-1.171 1.212-2.865 1.776-4.529 1.509a5.42 5.42 0 0 1-.053-.754c0-2.928 2.409-5.339 5.338-5.339.252 0 .505.018.755.054a5.17 5.17 0 0 1-1.51 4.529zm5.518-5.671c-1.55.069-3.071-.438-4.269-1.424a6.28 6.28 0 0 1 4.269-1.423 6.28 6.28 0 0 1 4.27 1.423 6.28 6.28 0 0 1-4.27 1.424zm9.912 7.18a5.27 5.27 0 0 1-.754.053c-2.928 0-5.339-2.409-5.339-5.338a5.27 5.27 0 0 1 .054-.754c.25-.036.502-.054.755-.054 2.927 0 5.337 2.41 5.337 5.338 0 .253-.017.505-.053.755zm9.398-10.161a12.1 12.1 0 0 1-.832 1.747l-1.211-.895a15.67 15.67 0 0 0-2.858-1.587c-1.028-.518-2.146-.835-3.293-.933a16.05 16.05 0 0 0-3.665.142c-1.248.23-2.471.578-3.654 1.04.499-2 1.46-3.857 2.807-5.419 1.429-1.746 3.522-2.823 5.774-2.971 1.155-.047 2.308.147 3.385.568a6.73 6.73 0 0 1 2.831 2.2c1.25 1.783 1.52 4.081.716 6.106h0zm4.428-19.671h0l-6.057 6.13c-2.402 1.892-3.389 1.834-4.1 1.834h-.001a3.82 3.82 0 0 1-3.592-3.982c0-.102.02-.198.026-.298.009-.139.018-.278.037-.4.011-.073.026-.146.041-.219.082-.407.195-.761.268-1.199a9.45 9.45 0 0 0 .138-1.866v-.001c.016-.625-.03-1.249-.138-1.865-.073-.439-.186-.793-.268-1.2-.015-.073-.03-.146-.041-.22-.019-.121-.027-.26-.036-.399-.007-.1-.027-.196-.027-.297a3.82 3.82 0 0 1 3.592-3.983c.71 0 1.697-.059 4.101 1.833.633.499 6.054 6.128 6.057 6.131h0v.001zm1.377 13.586a14.21 14.21 0 0 1-1.319-6.595c-.094-2.273.358-4.534 1.319-6.596.961 2.062 1.413 4.323 1.319 6.596a14.21 14.21 0 0 1-1.319 6.595z"/></svg>';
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
    maintenance('Die Einstellungen fehlen (galerie-privat/config.php).');
}
foreach (['base_url', 'photos', 'midata_url', 'client_id', 'client_secret', 'allowed_groups'] as $key) {
    if (empty($config[$key])) {
        maintenance("In config.php fehlt der Wert «{$key}».");
    }
}
if (array_key_exists('redirect_uri', $config)
    && (!is_string($config['redirect_uri']) || trim($config['redirect_uri']) === '')) {
    maintenance('Die Einstellung «redirect_uri» in config.php ist ungültig.');
}
$root = realpath($config['photos']);
if ($root === false || !is_dir($root)) {
    maintenance('Der Fotoordner wurde nicht gefunden. Stimmen der Pfad und open_basedir?');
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
        'redirect_uri' => oauth_redirect_uri(),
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
        'redirect_uri' => oauth_redirect_uri(),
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

function oauth_redirect_uri(): string
{
    global $config;
    return $config['redirect_uri'] ?? $config['base_url'] . '/index.php';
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
        if (in_array(extension($name), IMAGES, true) || isset(DOCS[extension($name)])) {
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
    if ((!in_array(extension($file), IMAGES, true) && !isset(DOCS[extension($file)])) || !isset(SIZES[$size])) {
        fail(404, 'Nicht gefunden.');
    }
    if (isset(DOCS[extension($file)]) && extension($file) !== 'pdf') {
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
                error_log("Galerie: cannot create preview for $file");
                fail(415, isset(DOCS[extension($file)])
                    ? 'Dieses PDF kann nicht angezeigt werden.'
                    : 'Dieses Bild kann nicht angezeigt werden.');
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
    if (extension($file) === 'pdf') {
        return shrink_pdf($file, $target, $max);
    }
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

/** Renders the first page of a PDF into a JPEG preview. */
function shrink_pdf(string $file, string $target, int $max): bool
{
    if (substr((string)file_get_contents($file, false, null, 0, 1024), 0, 5) !== '%PDF-'
        || !extension_loaded('imagick')
        || !in_array('PDF', Imagick::queryFormats(), true)) {
        return false;
    }
    try {
        $image = new Imagick();
        $image->setResolution(72, 72);
        $image->readImage($file . '[0]');
        $image->setIteratorIndex(0);
        $image = $image->getImage();
        $image->setBackgroundColor('white');
        $image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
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
                    . '<img loading="lazy" alt="" src="' . link_to('t', $prefix . $name) . '">'
                    . '<span class="pdf-fallback">📄</span><small>' . h($name) . '</small></a></li>';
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
        . ($folder !== '' ? h('&d=' . rawurlencode($folder)) : '') . '">' . MIDATA_ICON . 'Mit MiData anmelden</a>'
        . ($contact !== '' ? '<p class="contact">Kein MiData-Konto oder Probleme beim Anmelden? Schreib den Webmastern: <a href="mailto:'
            . h($contact) . '">' . h($contact) . '</a></p>' : '')
        . '</section>';
}

function fail(int $status, string $text, bool $retry = false): never
{
    http_response_code($status);
    page('Hinweis', $retry ? login_box($text) : '<section class="box"><p>' . h($text) . '</p></section>');
}

// Setup not finished: tell visitors, and admins what is missing
function maintenance(string $status): never
{
    global $config;
    $contact = is_array($config) ? (string)($config['contact'] ?? '') : '';
    http_response_code(503);
    page('Wartung', '<section class="box"><p>Die Galerie befindet sich im Wartungsmodus.'
        . ($contact !== '' ? ' Fragen oder dringende Anmerkungen bitte an <a href="mailto:' . h($contact) . '">' . h($contact) . '</a>.' : '')
        . '</p><p class="contact">Momentaner Status für Admins: ' . h($status) . '</p></section>');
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
.doc { position: relative; display: block !important; padding: 0; text-align: left; }
.doc img { position: absolute; inset: 0; }
.doc .pdf-fallback { display: none; position: absolute; inset: 0; place-content: center; text-align: center; }
.doc.preview-failed img { display: none; }
.doc.preview-failed .pdf-fallback { display: grid; }
.doc small { position: absolute; left: 0; right: 0; bottom: 0; padding: .35rem .5rem; background: #0009; color: #fff; overflow-wrap: anywhere; }
.box { max-width: 26rem; margin: 14vh auto; text-align: center; font-size: 1.1rem; }
.button { display: inline-flex; align-items: center; gap: 4px; min-height: 34px; margin-top: .5rem; padding: 8px 12px; border-radius: 8px; background: #521d3a; color: #fff; text-decoration: none; font-weight: 600; font-size: 15px; }
.button:hover { filter: brightness(.9); }
.button svg { flex: 0 0 auto; }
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
  document.querySelectorAll('.doc img').forEach(img =>
    img.addEventListener('error', () => img.closest('.doc').classList.add('preview-failed')));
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
