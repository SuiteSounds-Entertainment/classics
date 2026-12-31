<?php
// Pre-fetch stream data & iTunes artwork on server-load for instant rendering & caching
// Adjust $acc_history_file to the actual path of the ACC stream's song_history.json on the droplet.
$acc_history_file = __DIR__ . '/../data/song_history.json';
$cache_file       = __DIR__ . '/../data/artwork_cache.json';

$fallback_artwork        = 'images/acclogo-tr.png';
$initial_current_artist  = "America's Country Classics";
$initial_current_title   = "Live Broadcast";
$initial_artwork         = $fallback_artwork;
$initial_history         = [
    "Garth Brooks - Friends in Low Places",
    "Shania Twain - Any Man of Mine",
    "Alan Jackson - Chattahoochee"
];

function parseAccTrack($trackString, $fallbackArtist = "America's Country Classics") {
    $trackString = trim((string)$trackString);
    if ($trackString === '') {
        return [$fallbackArtist, 'Live Broadcast'];
    }
    $parts = preg_split('/\s[-—]\s/u', $trackString, 2);
    if (count($parts) === 2) {
        return [trim($parts[0]), trim($parts[1])];
    }
    return [$fallbackArtist, $trackString];
}

function getAccITunesArtwork($artist, $title, $fallbackArtwork) {
    if (empty($artist) || $artist === "America's Country Classics" || $artist === "Live Broadcast") {
        return $fallbackArtwork;
    }

    $cleanArtist = trim(preg_replace('/\s+(feat\.?|ft\.?|featuring)\s.*$/i', '', preg_replace('/\(.*?\)|\[.*?\]/', '', $artist)));
    $cleanTitle  = trim(preg_replace('/\s+(feat\.?|ft\.?|featuring)\s.*$/i', '', preg_replace('/\(.*?\)|\[.*?\]/', '', $title)));

    $query = urlencode($cleanArtist . ' ' . $cleanTitle);
    $url   = "https://itunes.apple.com/search?term={$query}&media=music&entity=song&limit=10";

    $opts = [
        'http' => [
            'method'  => 'GET',
            'header'  => "User-Agent: Mozilla/5.0\r\n",
            'timeout' => 1.5
        ]
    ];
    $context = stream_context_create($opts);
    $json    = @file_get_contents($url, false, $context);
    if (!$json) {
        return $fallbackArtwork;
    }

    $data = json_decode($json, true);
    if (empty($data['results']) || !is_array($data['results'])) {
        return $fallbackArtwork;
    }

    $norm = function ($str) {
        return preg_replace('/[^a-z0-9]/', '', str_replace('&', 'and', strtolower((string)$str)));
    };
    $a = $norm($cleanArtist);
    $t = $norm($cleanTitle);

    foreach ($data['results'] as $result) {
        $ra = $norm($result['artistName'] ?? '');
        $rt = $norm($result['trackName'] ?? '');
        $artistMatch = ($ra !== '' && $a !== '' && (strpos($ra, $a) !== false || strpos($a, $ra) !== false));
        $titleMatch  = ($rt !== '' && $t !== '' && (strpos($rt, $t) !== false || strpos($t, $rt) !== false));
        if ($artistMatch && $titleMatch && !empty($result['artworkUrl100'])) {
            return str_replace('100x100bb', '600x600bb', $result['artworkUrl100']);
        }
    }

    return $fallbackArtwork;
}

$initial_current_full = $initial_current_artist . ' - ' . $initial_current_title;

if (is_readable($acc_history_file)) {
    $raw_history = @file_get_contents($acc_history_file);
    $saved_data  = $raw_history ? json_decode($raw_history, true) : null;
    if (!empty($saved_data) && is_array($saved_data)) {
        $display_saved = array_values(array_filter(array_map(function ($item) {
            $line = is_array($item) ? ($item['title'] ?? '') : (string)$item;
            return trim($line);
        }, $saved_data)));

        if (!empty($display_saved)) {
            $top_full = array_shift($display_saved);
            $initial_current_full = $top_full;
            list($initial_current_artist, $initial_current_title) = parseAccTrack($top_full);

            if (!empty($display_saved)) {
                $initial_history = array_slice($display_saved, 0, 3);
            }
        }
    }
}

$cachedArt = [];
if (is_readable($cache_file)) {
    $raw_cache    = @file_get_contents($cache_file);
    $decodedCache = $raw_cache ? json_decode($raw_cache, true) : null;
    if (is_array($decodedCache)) {
        $cachedArt = $decodedCache;
    }
}

if (isset($cachedArt['track']) && $cachedArt['track'] === $initial_current_full && !empty($cachedArt['url'])) {
    $initial_artwork = $cachedArt['url'];
} else {
    $initial_artwork = getAccITunesArtwork($initial_current_artist, $initial_current_title, $fallback_artwork);
    @file_put_contents(
        $cache_file,
        json_encode(['track' => $initial_current_full, 'url' => $initial_artwork], JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>America's Country Classics | You grew up here...</title>
    <meta name="description" content="Listen to America's Country Classics. You grew up here... Remember classic country hits from the 90s and 2000s!">
    <link rel="canonical" href="https://americascountryclassics.com/">

    <link rel="icon" type="image/png" href="images/favicon-96x96.png" sizes="96x96">
    <link rel="icon" type="image/svg+xml" href="images/favicon.svg">
    <link rel="shortcut icon" href="images/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="images/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-title" content="ACClassics">
    <link rel="manifest" href="site.webmanifest">

    <!-- Open Graph / Social Media -->
    <meta property="og:type" content="music.radio_station">
    <meta property="og:title" content="America's Country Classics">
    <meta property="og:description" content="You grew up here... Remember classic country hits from the 90s and 2000s!">
    <meta property="og:url" content="https://americascountryclassics.com">
    <meta property="og:image" content="https://americascountryclassics.com/images/acc-profile-logo.png">

    <!-- Preconnect to external artwork CDNs -->
    <link rel="preconnect" href="https://itunes.apple.com">
    <link rel="preconnect" href="https://is1-ssl.mzstatic.com" crossorigin>

    <!-- Schema.org Radio Station Metadata -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "RadioStation",
      "name": "America's Country Classics",
      "slogan": "You grew up here... Remember classic country hits from the 90s and 2000s!",
      "url": "https://americascountryclassics.com",
      "logo": "https://americascountryclassics.com/images/acc-profile-logo.png",
      "sameAs": [
        "https://www.facebook.com/AmericasCountryClassics",
        "https://www.instagram.com/AmericasCountryClassics/"
      ]
    }
    </script>
    <link rel="stylesheet" href="css/main.css?v=4.0">
    <link rel="stylesheet" href="css/player.css?v=2.0">
</head>
<body>

    <header>
        <div class="header-container">
            <a href="https://americascountryclassics.com">
                <img src="images/ACC_Full_Header.webp" alt="America's Country Classics Logo" class="site-logo">
            </a>
        </div>
    </header>

    <main>
        <section class="player-card">
            <h1>America's Country Classics</h1>
            <h2>You grew up here... Remember classic country hits from the 90s and 2000s!</h2>

            <div id="now-playing-widget" class="radio-widget">
              <div class="current-track">
                <h3>Now Playing</h3>
                <div class="np-row">
                  <img
                    id="np-art"
                    class="np-art<?php echo $initial_artwork === $fallback_artwork ? ' is-placeholder' : ''; ?>"
                    src="<?php echo htmlspecialchars($initial_artwork); ?>"
                    alt="Album artwork"
                    width="96"
                    height="96"
                    crossorigin="anonymous">
                  <div class="np-text">
                    <p id="np-artist" class="artist"><?php echo htmlspecialchars($initial_current_artist); ?></p>
                    <p id="np-title" class="title"><?php echo htmlspecialchars($initial_current_title); ?></p>
                  </div>
                </div>
              </div>

              <!-- Custom HTML5 Audio Player -->
              <div class="acc-custom-player" data-state="paused">
                <audio id="acc-audio" class="acc-audio-player" preload="none">
                  <source src="https://ais-sa2.cdnstream1.com/1977_128.aac" type="audio/aac">
                  Your browser does not support the audio element.
                </audio>

                <button type="button" id="acc-play-btn" class="acc-play-btn" aria-pressed="false" aria-label="Play live stream">
                  <span id="acc-play-icon" aria-hidden="true">&#9654;</span>
                  <span class="acc-play-label">Listen</span>
                </button>

                <span id="acc-live-pill" class="acc-live-pill">Ready</span>

                <label class="acc-sleep-wrap">
                  <span class="sr-only">Sleep Timer</span>
                  <select id="acc-sleep-timer" class="acc-sleep-select" aria-label="Sleep timer">
                    <option value="0">Sleep</option>
                    <option value="10">10m</option>
                    <option value="15">15m</option>
                    <option value="20">20m</option>
                    <option value="30">30m</option>
                    <option value="60">60m</option>
                  </select>
                </label>

                <label class="acc-volume-wrap">
                  <span class="sr-only">Stream Volume</span>
                  <input id="acc-volume" type="range" min="0" max="1" step="0.05" value="1">
                </label>
              </div>

              <div class="recent-tracks">
                <h4>Recently played</h4>
                <ul id="np-history">
                  <?php foreach ($initial_history as $hist_item): ?>
                    <?php list($h_artist, $h_title) = parseAccTrack($hist_item); ?>
                    <li><strong><?php echo htmlspecialchars($h_artist); ?></strong> - <?php echo htmlspecialchars($h_title); ?></li>
                  <?php endforeach; ?>
                </ul>
              </div>

              <button type="button" onclick="openHistoryModal()" class="history-btn">
                View More Song History &rarr;
              </button>
            </div>

<!-- Streaming Directory / Listen Elsewhere Card -->
<section id="listen" class="listen-card" aria-labelledby="listen-elsewhere-heading">
    <h2 id="listen-elsewhere-heading">Listen Everywhere</h2>
    <p class="listen-subtitle">Find America&rsquo;s Country Classics on your favorite radio directory:</p>

    <div class="listen-grid">
        <a href="https://www.audacy.com/stations/americascountryclassics" target="_blank" rel="noopener noreferrer" class="listen-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>Audacy</span>
        </a>

        <a href="https://onlineradiobox.com/us/americascountryclassics" target="_blank" rel="noopener noreferrer" class="listen-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>Online Radio Box</span>
        </a>

        <a href="https://www.liveradio.ie/stations/americas-country-classics" target="_blank" rel="noopener noreferrer" class="listen-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>LiveRadio.ie</span>
        </a>

        <a href="https://mytuner-radio.com/radio/americas-country-classics-507343/" target="_blank" rel="noopener noreferrer" class="listen-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>MyTuner Radio</span>
        </a>

        <a href="https://www.radioguide.fm/internet-radio-usa-utah/americas-country-classics" target="_blank" rel="noopener noreferrer" class="listen-btn">
             <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>RadioGuide.fm</span>
        </a>

        <a href="https://www.liveradio.uk/stations/americas-country-classics" target="_blank" rel="noopener noreferrer" class="listen-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>LiveRadio.uk</span>
        </a>

        <a href="https://sautifm.co/stations/americas-country-classics-utah" target="_blank" rel="noopener noreferrer" class="listen-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>Sauti FM</span>
        </a>

        <a href="https://netchoiceradio.com/station/americas-country-classics" target="_blank" rel="noopener noreferrer" class="listen-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>NetChoice Radio</span>
        </a>

        <a href="https://forwardmystream.com/station/americascountryclassics" target="_blank" rel="noopener noreferrer" class="listen-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>Forward My Stream</span>
        </a>

        <a href="https://radoxo.com/usa/americas-country-classics" target="_blank" rel="noopener noreferrer" class="listen-btn">
             <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/>
            </svg>
            <span>Radoxo</span>
        </a>
    </div>
    <p class="listen-note">Note: some links will open a page that plays audio automatically.</p>
    <hr class="listen-divider">
    <p class="listen-section-label">Direct Audio Streams</p>

    <div class="direct-streams-grid">
        <a href="https://ais-sa2.cdnstream1.com/1977_128.aac" target="_blank" rel="noopener noreferrer" class="stream-btn stream-btn--primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <polygon points="6 4 20 12 6 20 6 4"/>
            </svg>
            <span>PLAY 128 kb/s AAC (desktop)</span>
        </a>

        <a href="https://ais-sa2.cdnstream1.com/1977_64.aac" target="_blank" rel="noopener noreferrer" class="stream-btn stream-btn--secondary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <polygon points="6 4 20 12 6 20 6 4"/>
            </svg>
            <span>PLAY 64 kb/s HE-AAC (mobile)</span>
        </a>
    </div>
    <p class="listen-note">Direct stream links for VLC, Winamp, iTunes, and mobile media players.</p>
</section>

            <section class="acc-story-card" aria-labelledby="acc-story-heading">
              <h2 id="acc-story-heading">About America&rsquo;s Country Classics</h2>

              <p>
                <strong>America&rsquo;s Country Classics</strong> was built out of a genuine love for the era when country music was full of unforgettable storytelling, big radio hooks, and songs you still know word-for-word decades later. Growing up on 1990s and 2000s country radio, those records weren&rsquo;t just background noise—they were the soundtrack to road trips, Friday nights, and everyday life.
              </p>

              <h3>How the Station Sounds</h3>
              <p>
                We focus on the big hits from the <strong>90s and 2000s</strong> era of country music. We will also sprinkle in a few <em>Unforgettable</em> songs from huge influential artists like <strong>Merle Haggard, Charley Pride, Hank Williams Jr., George Jones</strong>, and many, many more!
              </p>
              <p>
                Expect artists like Garth Brooks, George Strait, Shania Twain, Alan Jackson, Brooks &amp; Dunn, Reba McEntire, Tim McGraw, Faith Hill, Vince Gill, Jo Dee Messina, Toby Keith, and Travis Tritt—curated with a real radio programmer&rsquo;s ear for pacing, variety, and smooth transitions rather than a repetitive, burned-out 40-song loop.
              </p>

              <h3>Built for True Country Fans</h3>
              <p>
                Every track is carefully curated and mastered for clean, punchy broadcast sound so it feels great whether you&rsquo;re listening at work, in the garage, or on a long drive.
              </p>
              <p>Be sure to check out our sister station, <a href="https://americascountry.us">America&rsquo;s Country</a>, for Three Decades of Country!</p>
              <p>Welcome! We're so glad you're here!</p>
            </section>

            <!-- Social Media Links -->
            <div class="social-links">
                <a href="https://www.facebook.com/AmericasCountryClassics/" target="_blank" rel="noopener noreferrer" aria-label="Facebook">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                    </svg>
                    <span>AmericasCountryClassics</span>
                </a>
                <a href="https://www.instagram.com/AmericasCountryClassics/" target="_blank" rel="noopener noreferrer" aria-label="Instagram">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                    </svg>
                    <span>@AmericasCountryClassics</span>
                </a>
                <a href="mailto:help@americascountryclassics.com" aria-label="Email Us">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect width="20" height="16" x="2" y="4" rx="2"/>
                        <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>
                    </svg>
                    <span>help@americascountryclassics.com</span>
                </a>
            </div>
        </section>
    </main>

    <footer>
        <p>
            <a href="/">Home</a> &bull;
            <a href="/about.html#about">About</a> &bull;
            <a href="/about.html#contact">Contact</a> &bull;
            <a href="/about.html#privacy">Privacy Policy</a>
        </p>
        <p class="copyright">
            Copyright &copy; <span id="copyright-years">2026</span> SuiteSounds Entertainment, LLC. All Rights Reserved.
        </p>
        <form action="https://www.paypal.com/donate" method="post" target="_top">
        <input type="hidden" name="campaign_id" value="97J5C2DDTULW4" />
        <input type="image" src="https://www.paypalobjects.com/en_US/i/btn/btn_donateCC_LG.gif" border="0" name="submit" title="PayPal - The safer, easier way to pay online!" alt="Donate with PayPal button" />
        <img alt="" border="0" src="https://www.paypalobjects.com/en_US/i/scr/pixel.gif" width="1" height="1" />
        </form>
        <p>
            <a href="https://stationplaylist.com" target="_blank" rel="noopener noreferrer" aria-label="StationPlaylist Automation Software">
                <img src="images/splpowered.png" alt="America's Country Classics is powered by StationPlaylist" width="88" height="31" loading="lazy" style="margin-right: 20px;">
            </a>
            <a href="https://angryaudio.com/products/c6s/" target="_blank" rel="noopener noreferrer" aria-label="Angry Audio Chameleon Audio Processing">
                <img src="images/AAlogo88x31.jpg" alt="Angry Audio Chameleon Audio Processing" width="88" height="31" loading="lazy">
            </a>
        </p>
        <script>
          (function () {
            const startYear = 2026;
            const currentYear = new Date().getFullYear();
            const el = document.getElementById("copyright-years");
            if (!el) return;

            el.textContent = currentYear > startYear
              ? `${startYear} - ${currentYear}`
              : `${startYear}`;
          })();
        </script>
    </footer>

    <!-- Full History Modal Overlay -->
    <div id="history-modal" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="history-modal-title" hidden>
        <div class="modal-container">
            <div class="modal-header">
                <h3 id="history-modal-title">12 Hour Song History</h3>
                <button type="button" id="modal-close-btn" onclick="closeHistoryModal()" class="modal-close" aria-label="Close song history modal">&times;</button>
            </div>
            <div id="modal-history-list" class="modal-body">
                <p style="color: var(--text-muted); text-align: center;">Loading history...</p>
            </div>
        </div>
    </div>

<script>
    // --- ALBUM ARTWORK (iTunes Search API) & MEDIA SESSION ---
    const PLACEHOLDER_ART = 'images/acclogo-tr.png';
    const FALLBACK_ARTIST = "America's Country Classics";
    const STATION_NAME = "America's Country Classics";
    const artCache = new Map();

    let latestArtist = <?php echo json_encode($initial_current_artist); ?>;
    let latestTitle  = <?php echo json_encode($initial_current_title); ?>;
    let latestArtUrl = <?php echo json_encode($initial_artwork); ?>;
    let currentArtKey = latestArtist + '|' + latestTitle;
    let lastMediaKey = '';
    let lastModalTrigger = null;

    function syncMediaSession(artist, title, artworkUrl) {
        if (!('mediaSession' in navigator)) return;

        const key = `${artist}|${title}|${artworkUrl || ''}`;
        if (key === lastMediaKey) return;
        lastMediaKey = key;

        const hasRealArt = artworkUrl && artworkUrl !== PLACEHOLDER_ART;
        const artworkList = hasRealArt
            ? [{
                src: new URL(artworkUrl, window.location.href).href,
                sizes: '600x600',
                type: 'image/jpeg'
              }]
            : [{
                src: new URL(PLACEHOLDER_ART, window.location.href).href,
                sizes: '512x512',
                type: 'image/png'
              }];

        navigator.mediaSession.metadata = new MediaMetadata({
            title: title || 'Live Broadcast',
            artist: artist || FALLBACK_ARTIST,
            album: STATION_NAME,
            artwork: artworkList
        });
    }

    function cleanForSearch(str) {
        return str
            .replace(/\(.*?\)|\[.*?\]/g, '')
            .replace(/\s+(feat\.?|ft\.?|featuring)\s.*$/i, '')
            .trim();
    }

    function norm(str) {
        return str.toLowerCase().replace(/&/g, 'and').replace(/[^a-z0-9]/g, '');
    }

    async function fetchArtworkUrl(artist, title) {
        const key = (artist + '|' + title).toLowerCase();
        if (artCache.has(key)) return artCache.get(key);

        try {
            const cleanArtist = cleanForSearch(artist);
            const cleanTitle = cleanForSearch(title);
            const term = encodeURIComponent(cleanArtist + ' ' + cleanTitle);
            const res = await fetch(
                'https://itunes.apple.com/search?term=' + term + '&media=music&entity=song&limit=10'
            );
            if (!res.ok) return null;

            const data = await res.json();
            const a = norm(cleanArtist);
            const t = norm(cleanTitle);

            const match = (data.results || []).find(r => {
                const ra = norm(r.artistName || '');
                const rt = norm(r.trackName || '');
                return (ra.includes(a) || a.includes(ra)) && (rt.includes(t) || t.includes(rt));
            });

            const url = match && match.artworkUrl100
                ? match.artworkUrl100.replace('100x100bb', '600x600bb')
                : null;

            artCache.set(key, url);
            return url;
        } catch (err) {
            console.error('Artwork lookup failed:', err);
            return null;
        }
    }

    function setArtwork(url) {
        const img = document.getElementById('np-art');
        img.classList.remove('is-loading');
        if (url) {
            img.onerror = () => {
                img.onerror = null;
                img.src = PLACEHOLDER_ART;
                img.classList.add('is-placeholder');
                latestArtUrl = PLACEHOLDER_ART;
                syncMediaSession(latestArtist, latestTitle, PLACEHOLDER_ART);
            };
            img.src = url;
            img.classList.remove('is-placeholder');
            latestArtUrl = url;
        } else {
            img.onerror = null;
            img.src = PLACEHOLDER_ART;
            img.classList.add('is-placeholder');
            latestArtUrl = PLACEHOLDER_ART;
        }
        syncMediaSession(latestArtist, latestTitle, latestArtUrl);
    }

    async function updateNowPlayingArt(artist, title, force = false) {
        const key = artist + '|' + title;
        if (!force && key === currentArtKey) {
            syncMediaSession(artist, title, latestArtUrl);
            return;
        }
        currentArtKey = key;

        if (!artist || artist === FALLBACK_ARTIST || artist === 'Live Broadcast') {
            setArtwork(null);
            return;
        }

        document.getElementById('np-art').classList.add('is-loading');
        const url = await fetchArtworkUrl(artist, title);

        if (currentArtKey !== key) return;
        setArtwork(url);
    }

    // --- SLEEP TIMER ---
    const sleepSelect = document.getElementById('acc-sleep-timer');
    let sleepTimeout = null;
    let sleepInterval = null;
    let sleepEndTime = 0;

    function formatRemaining(ms) {
        const totalSec = Math.max(0, Math.ceil(ms / 1000));
        const mins = Math.floor(totalSec / 60);
        const secs = totalSec % 60;
        return mins > 0 ? `${mins}:${String(secs).padStart(2, '0')}` : `${secs}s`;
    }

    function clearSleepTimer(resetSelect = true) {
        if (sleepTimeout !== null) {
            clearTimeout(sleepTimeout);
            sleepTimeout = null;
        }
        if (sleepInterval !== null) {
            clearInterval(sleepInterval);
            sleepInterval = null;
        }
        sleepEndTime = 0;
        if (sleepSelect) {
            sleepSelect.classList.remove('is-active');
            sleepSelect.title = 'Sleep timer';
            if (resetSelect) sleepSelect.value = '0';
        }
    }

    function updateSleepTooltip() {
        if (!sleepSelect || !sleepEndTime) return;
        const remaining = sleepEndTime - Date.now();
        if (remaining <= 0) return;
        sleepSelect.title = `Sleep in ${formatRemaining(remaining)}`;
    }

    if (sleepSelect) {
        sleepSelect.addEventListener('change', () => {
            const minutes = Number(sleepSelect.value);
            clearSleepTimer(false);

            if (!minutes) {
                sleepSelect.value = '0';
                return;
            }

            sleepEndTime = Date.now() + minutes * 60 * 1000;
            sleepSelect.classList.add('is-active');
            updateSleepTooltip();

            sleepInterval = setInterval(updateSleepTooltip, 1000);
            sleepTimeout = setTimeout(() => {
                clearSleepTimer(true);
                stopStream(true);
            }, minutes * 60 * 1000);
        });
    }

    // --- CUSTOM AUDIO PLAYER, AUTO-RECONNECT & MEDIA SESSION ACTIONS ---
    const audio = document.getElementById('acc-audio');
    const playBtn = document.getElementById('acc-play-btn');
    const playIcon = document.getElementById('acc-play-icon');
    const playLabel = playBtn ? playBtn.querySelector('.acc-play-label') : null;
    const livePill = document.getElementById('acc-live-pill');
    const volumeInput = document.getElementById('acc-volume');
    const playerWrap = playBtn ? playBtn.closest('.acc-custom-player') : null;

    const RECONNECT_BASE_MS = 2000;
    const RECONNECT_MAX_MS = 30000;
    const STALL_TIMEOUT_MS = 12000;

    let userStopped = true;
    let reconnectTimer = null;
    let stallTimer = null;
    let reconnectAttempt = 0;
    let isReconnecting = false;

    function clearReconnectTimer() {
        if (reconnectTimer !== null) {
            clearTimeout(reconnectTimer);
            reconnectTimer = null;
        }
    }

    function clearStallTimer() {
        if (stallTimer !== null) {
            clearTimeout(stallTimer);
            stallTimer = null;
        }
    }

    function setPlayerUI(state, pillText, pressed) {
        if (playerWrap) playerWrap.dataset.state = state;
        if (livePill && pillText) livePill.textContent = pillText;
        if (playIcon) playIcon.innerHTML = pressed ? '&#10074;&#10074;' : '&#9654;';
        if (playLabel) playLabel.textContent = pressed ? 'Pause' : 'Listen';
        if (playBtn) playBtn.setAttribute('aria-pressed', pressed ? 'true' : 'false');
    }

    function scheduleReconnect(reason) {
        if (userStopped || !audio) return;
        clearReconnectTimer();
        clearStallTimer();

        isReconnecting = true;
        const backoff = Math.min(RECONNECT_MAX_MS, RECONNECT_BASE_MS * Math.pow(2, reconnectAttempt));
        const jitter = Math.floor(Math.random() * 500);
        const delay = backoff + jitter;
        reconnectAttempt += 1;

        setPlayerUI('loading', `Reconnecting (${reconnectAttempt})`, true);
        if ('mediaSession' in navigator) navigator.mediaSession.playbackState = 'playing';

        reconnectTimer = setTimeout(async () => {
            if (userStopped) return;
            try {
                audio.load();
                await audio.play();
                syncMediaSession(latestArtist, latestTitle, latestArtUrl);
            } catch (err) {
                console.warn(`Stream reconnect failed (${reason}):`, err);
                if (!userStopped) {
                    scheduleReconnect('retry-failed');
                }
            }
        }, delay);
    }

    function armStallWatchdog() {
        if (userStopped || stallTimer !== null) return;
        stallTimer = setTimeout(() => {
            stallTimer = null;
            if (!userStopped && audio && !audio.paused) {
                scheduleReconnect('stall-timeout');
            }
        }, STALL_TIMEOUT_MS);
    }

    async function startStream() {
        if (!audio) return;
        userStopped = false;
        isReconnecting = false;
        reconnectAttempt = 0;
        clearReconnectTimer();
        clearStallTimer();

        setPlayerUI('loading', 'Connecting', true);
        audio.load();
        try {
            await audio.play();
            syncMediaSession(latestArtist, latestTitle, latestArtUrl);
        } catch (err) {
            console.error('Stream playback failed:', err);
            if (!userStopped) {
                scheduleReconnect('initial-play');
            } else {
                setPlayerUI('error', 'Stream Error', false);
            }
        }
    }

    function stopStream(markStopped = true) {
        if (markStopped) {
            userStopped = true;
            clearSleepTimer(true);
        }
        isReconnecting = false;
        clearReconnectTimer();
        clearStallTimer();

        if (!audio) return;
        audio.pause();
        setPlayerUI('paused', markStopped ? 'Stopped' : 'Paused', false);
        if ('mediaSession' in navigator) {
            navigator.mediaSession.playbackState = markStopped ? 'none' : 'paused';
        }
    }

    if (playBtn && audio) {
        playBtn.addEventListener('click', () => {
            if (userStopped || audio.paused) {
                startStream();
            } else {
                stopStream(true);
            }
        });

        audio.addEventListener('waiting', () => {
            if (userStopped) return;
            setPlayerUI('loading', isReconnecting ? `Reconnecting (${reconnectAttempt})` : 'Buffering', true);
            armStallWatchdog();
        });

        audio.addEventListener('stalled', () => {
            if (userStopped) return;
            setPlayerUI('loading', 'Buffering', true);
            armStallWatchdog();
        });

        audio.addEventListener('playing', () => {
            reconnectAttempt = 0;
            isReconnecting = false;
            clearReconnectTimer();
            clearStallTimer();
            setPlayerUI('playing', 'Live', true);
            if ('mediaSession' in navigator) navigator.mediaSession.playbackState = 'playing';
            syncMediaSession(latestArtist, latestTitle, latestArtUrl);
        });

        audio.addEventListener('pause', () => {
            clearStallTimer();
            if (isReconnecting || reconnectTimer !== null) return;
            if (!userStopped) {
                scheduleReconnect('pause-interrupt');
                return;
            }
            setPlayerUI('paused', 'Paused', false);
            if ('mediaSession' in navigator) navigator.mediaSession.playbackState = 'paused';
        });

        audio.addEventListener('ended', () => {
            clearStallTimer();
            if (!userStopped) {
                scheduleReconnect('stream-ended');
            }
        });

        audio.addEventListener('error', () => {
            clearStallTimer();
            if (userStopped) {
                setPlayerUI('error', 'Stream Error', false);
                if ('mediaSession' in navigator) navigator.mediaSession.playbackState = 'none';
                return;
            }
            scheduleReconnect('media-error');
        });
    }

    window.addEventListener('online', () => {
        if (!userStopped) {
            reconnectAttempt = 0;
            scheduleReconnect('network-online');
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && !userStopped && audio && audio.paused && reconnectTimer === null) {
            scheduleReconnect('visibility-resume');
        }
    });

    if (volumeInput && audio) {
        volumeInput.addEventListener('input', () => {
            audio.volume = Number(volumeInput.value);
        });
    }

    if ('mediaSession' in navigator) {
        navigator.mediaSession.setActionHandler('play', startStream);
        navigator.mediaSession.setActionHandler('pause', () => stopStream(true));
        navigator.mediaSession.setActionHandler('stop', () => stopStream(true));
    }

    // --- AUTO-FIT SONG TITLE ON ONE LINE ---
    const TITLE_MIN_PX = 12;

    function fitTitle() {
        const el = document.getElementById('np-title');
        if (!el) return;

        el.style.fontSize = '';
        let size = parseFloat(getComputedStyle(el).fontSize);

        while (el.scrollWidth > el.clientWidth && size > TITLE_MIN_PX) {
            size -= 0.5;
            el.style.fontSize = size + 'px';
        }
    }

    window.addEventListener('resize', fitTitle);
    window.addEventListener('load', fitTitle);
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(fitTitle);
    }

    function parseTrack(full) {
        for (const sep of [' - ', ' — ']) {
            if (full.includes(sep)) {
                const parts = full.split(sep);
                return { artist: parts[0].trim(), title: parts.slice(1).join(sep).trim() };
            }
        }
        return { artist: null, title: full };
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    // --- SONG HISTORY & NOW PLAYING SCRIPT ---
    async function fetchNowPlaying() {
        try {
            const response = await fetch('nowplaying.php?t=' + Date.now());
            if (!response.ok) return;

            const data = await response.json();
            const fullHistory = Array.isArray(data.history) ? data.history : [];
            if (fullHistory.length === 0 && !data.current) return;

            let artist = FALLBACK_ARTIST;
            let title = 'Live Broadcast';

            if (data.current && (data.current.artist || data.current.title)) {
                artist = data.current.artist || FALLBACK_ARTIST;
                title = data.current.title || data.current.full || 'Live Broadcast';
            } else if (fullHistory.length > 0) {
                const parsed = parseTrack(String(fullHistory[0]));
                artist = parsed.artist || FALLBACK_ARTIST;
                title = parsed.title;
            }

            latestArtist = artist;
            latestTitle = title;

            document.getElementById('np-artist').textContent = artist;
            document.getElementById('np-title').textContent = title;
            fitTitle();
            updateNowPlayingArt(artist, title);

            const historyList = document.getElementById('np-history');
            historyList.innerHTML = '';

            let recent = [...fullHistory];
            const currentFull = data.current && data.current.full ? data.current.full : `${artist} - ${title}`;
            if (recent.length > 0 && recent[0] === currentFull) {
                recent.shift();
            }
            recent = recent.slice(0, 3);

            if (recent.length === 0) {
                const li = document.createElement('li');
                li.textContent = "Accumulating history...";
                historyList.appendChild(li);
                return;
            }

            recent.forEach(item => {
                const li = document.createElement('li');
                const parsed = parseTrack(String(item));
                if (parsed.artist) {
                    const strong = document.createElement('strong');
                    strong.textContent = parsed.artist;
                    li.appendChild(strong);
                    li.appendChild(document.createTextNode(' - ' + parsed.title));
                } else {
                    li.textContent = String(item);
                }
                historyList.appendChild(li);
            });
        } catch (error) {
            console.error('Error fetching nowplaying.php:', error);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        fitTitle();
        syncMediaSession(latestArtist, latestTitle, latestArtUrl);
        fetchNowPlaying();
        setInterval(fetchNowPlaying, 20000);
    });

    // --- MODAL POPUP FUNCTIONS ---
    async function openHistoryModal() {
        const modal = document.getElementById('history-modal');
        const container = document.getElementById('modal-history-list');
        const closeBtn = document.getElementById('modal-close-btn');

        lastModalTrigger = document.activeElement;
        modal.hidden = false;
        modal.style.display = 'flex';
        container.innerHTML = '<p style="color: var(--text-muted); text-align: center;">Loading history...</p>';
        if (closeBtn) closeBtn.focus();

        try {
            const response = await fetch('nowplaying.php?t=' + Date.now());
            if (!response.ok) {
                container.innerHTML = '<p style="color: var(--text-muted); text-align: center;">Unable to load history right now.</p>';
                return;
            }

            const data = await response.json();
            const history = Array.isArray(data.history) ? data.history : [];
            container.innerHTML = '';

            if (history.length === 0) {
                container.innerHTML = '<p style="color: var(--text-muted); text-align: center;">No history available yet.</p>';
                return;
            }

            const ul = document.createElement('ul');
            ul.style.cssText = 'list-style: none; padding: 0; margin: 0;';

            history.forEach((track, index) => {
                const parsed = parseTrack(String(track));
                const artist = parsed.artist || FALLBACK_ARTIST;
                const title = parsed.title;

                const li = document.createElement('li');
                li.style.cssText = 'padding: 10px 0; border-bottom: 1px solid var(--border-color); display: flex; flex-direction: column;';

                const badge = index === 0
                    ? '<span style="font-size: 0.7rem; background: var(--accent-amber); color: #fff; width: fit-content; padding: 1px 6px; border-radius: 4px; font-weight: bold; margin-bottom: 4px;">NOW PLAYING</span>'
                    : '';

                li.innerHTML = `${badge}<span style="font-weight: bold; color: var(--text-light);">${escapeHtml(artist)}</span><span style="color: var(--text-muted); font-size: 0.85rem;">${escapeHtml(title)}</span>`;
                ul.appendChild(li);
            });

            container.appendChild(ul);
        } catch (err) {
            console.error('Failed to load modal history:', err);
            container.innerHTML = '<p style="color: var(--text-muted); text-align: center;">Unable to load history right now.</p>';
        }
    }

    function closeHistoryModal() {
        const modal = document.getElementById('history-modal');
        modal.style.display = 'none';
        modal.hidden = true;
        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
            lastModalTrigger.focus();
            lastModalTrigger = null;
        }
    }

    window.addEventListener('click', function(event) {
        const modal = document.getElementById('history-modal');
        if (event.target === modal) {
            closeHistoryModal();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            const modal = document.getElementById('history-modal');
            if (modal && !modal.hidden) {
                closeHistoryModal();
            }
        }
    });
</script>
<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-W9CS9986"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
</script>
</body>
</html>
