<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

// ---------------- SETTINGS ----------------
$stream_url   = 'https://ais-sa2.cdnstream1.com/1977_128.aac'; // TRR stream backing ACC
$ignore_tags  = ['adwtag_'];
$cache_ttl    = 10;
$history_max  = 120; // raised from 4 so the 12-hour modal has real history

$history_file = __DIR__ . '/../data/song_history.json';
$cache_file   = __DIR__ . '/../data/nowplaying_cache.json';
$lock_file    = __DIR__ . '/../data/nowplaying.lock';
// ------------------------------------------

$lock = null;

function releaseLock() {
    global $lock;
    if (is_resource($lock)) {
        @flock($lock, LOCK_UN);
        @fclose($lock);
        $lock = null;
    }
}

function respond($payload) {
    releaseLock();
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readCache($cache_file, $ttl = null) {
    clearstatcache(true, $cache_file);
    if (!is_file($cache_file)) return null;
    if ($ttl !== null && (time() - filemtime($cache_file)) >= $ttl) return null;
    $data = json_decode(@file_get_contents($cache_file), true);
    return is_array($data) ? $data : null;
}

function readBytes($fp, $n) {
    $data = '';
    while (strlen($data) < $n && !feof($fp)) {
        $chunk = fread($fp, $n - strlen($data));
        if ($chunk === false || $chunk === '') break;
        $data .= $chunk;
    }
    return $data;
}

function fetchStreamTitle($url) {
    $context = stream_context_create(['http' => [
        'method'  => 'GET',
        'header'  => "Icy-MetaData: 1\r\nUser-Agent: Winamp/5.66\r\n",
        'timeout' => 4,
    ]]);
    $fp = @fopen($url, 'r', false, $context);
    if (!$fp) return null;
    stream_set_timeout($fp, 4);

    $metaInterval = 0;
    $info = stream_get_meta_data($fp);
    foreach (($info['wrapper_data'] ?? []) as $header) {
        if (stripos($header, 'icy-metaint:') === 0) {
            $metaInterval = (int)trim(substr($header, 12));
            break;
        }
    }

    $title = null;
    if ($metaInterval > 0) {
        for ($i = 0; $i < 3 && $title === null; $i++) {
            if (strlen(readBytes($fp, $metaInterval)) < $metaInterval) break;
            $lenByte = readBytes($fp, 1);
            if ($lenByte === '') break;
            $length = ord($lenByte) * 16;
            if ($length > 0) {
                $raw = readBytes($fp, $length);
                if (preg_match("/(?:^|;)StreamTitle='(.*?)';/s", $raw, $m)) {
                    $title = trim($m[1]);
                }
            }
        }
    }
    fclose($fp);
    return $title;
}

function toUtf8($s) {
    if (preg_match('//u', $s)) return $s;
    if (function_exists('mb_convert_encoding')) return mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
    return @iconv('ISO-8859-1', 'UTF-8//IGNORE', $s) ?: $s;
}

$cached = readCache($cache_file, $cache_ttl);
if ($cached) respond($cached);

$lock = @fopen($lock_file, 'c');
if ($lock) flock($lock, LOCK_EX);

$cached = readCache($cache_file, $cache_ttl);
if ($cached) respond($cached);

$raw = fetchStreamTitle($stream_url);

if ($raw === null) {
    $stale = readCache($cache_file);
    if ($stale) {
        @touch($cache_file);
        respond($stale);
    }
    $raw = '';
}

$raw = toUtf8($raw);

$is_default     = true;
$current_artist = "America's Country Classics";
$current_title  = "Live Broadcast";
$current_full   = $current_artist . ' - ' . $current_title;

if ($raw !== '') {
    $is_ad = false;
    foreach ($ignore_tags as $tag) {
        if (stripos($raw, $tag) !== false) { $is_ad = true; break; }
    }
    if (!$is_ad) {
        $is_default   = false;
        $current_full = $raw;
        if (strpos($raw, ' - ') !== false) {
            list($art, $tit) = explode(' - ', $raw, 2);
            $current_artist = trim($art);
            $current_title  = trim($tit);
        } else {
            $current_title  = $raw;
        }
    }
}

$history = [];
if (is_file($history_file)) {
    $saved = json_decode(@file_get_contents($history_file), true);
    if (is_array($saved)) $history = $saved;
}

$titles   = array_map(fn($item) => is_array($item) ? ($item['title'] ?? '') : $item, $history);
$top_song = $titles[0] ?? '';

if (!$is_default && $top_song !== $current_full) {
    $history = array_values(array_filter($history, function ($item) use ($current_full) {
        $t = is_array($item) ? ($item['title'] ?? '') : $item;
        return $t !== $current_full;
    }));
    array_unshift($history, ['title' => $current_full, 'time' => time()]);
    $history = array_slice($history, 0, $history_max);
    @file_put_contents($history_file, json_encode($history, JSON_UNESCAPED_UNICODE));
}

$display_history = array_values(array_filter(array_map(
    fn($item) => is_array($item) ? ($item['title'] ?? '') : $item,
    array_slice($history, 0, $history_max)
)));

if (empty($display_history)) {
    $display_history = [
        "Garth Brooks - Friends in Low Places",
        "Shania Twain - Any Man of Mine",
        "Alan Jackson - Chattahoochee"
    ];
}

$payload = [
    'current' => [
        'artist' => $current_artist,
        'title'  => $current_title,
        'full'   => $current_full
    ],
    'history' => $display_history
];

@file_put_contents($cache_file, json_encode($payload, JSON_UNESCAPED_UNICODE));
respond($payload);
