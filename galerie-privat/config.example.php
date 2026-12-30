<?php
// Settings of the gallery. Keep this folder NEXT TO the web folder, never inside it.
return [
    'title' => 'Pfadi Galerie',

    // E-mail address shown on the login and error pages for people who can't get in (empty: none)
    'contact' => 'webmaster@example.ch',

    // Address of the gallery, without a slash at the end
    'base_url' => 'https://galerie.example.ch',

    // Must exactly match the redirect URI registered in MiData. Omit to use base_url + /index.php.
    'redirect_uri' => 'https://galerie.example.ch',

    // Folder that Nextcloud writes to (outside every web folder)
    'photos' => '/home/httpd/vhosts/example.ch/galerie-fotos',

    // Test instance: https://pbs.puzzle.ch    Live: https://db.scout.ch
    'midata_url' => 'https://pbs.puzzle.ch',

    // From your MiData OAuth application (scope: with_roles)
    'client_id' => '',
    'client_secret' => '',

    // MiData group IDs that may view. The ID is the number in db.scout.ch/de/groups/1234
    // Subgroups are not included automatically: list each one.
    'allowed_groups' => [],

    // Hours until people log in again. Membership is checked at each login.
    'login_hours' => 12,

    // true: a download button gives the original file, including its GPS position
    'allow_originals' => false,

    // nightly.php: 'test' only lists what it would do, 'on' really changes the photos.
    // WARNING: 'on' replaces the originals. Large photos become smaller, HEIC becomes JPEG.
    'nightly' => 'test',

    // Longest side in pixels after compressing (2560 fills a large screen, 3840 is better for printing)
    'max_side' => 2560,
];
