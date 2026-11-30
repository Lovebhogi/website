<?php
declare(strict_types=1);

function liveStreamEmbedUrl(string $platform, string $streamUrl): ?string
{
    $streamUrl = trim($streamUrl);
    if ($streamUrl === '' || strlen($streamUrl) > 512) {
        return null;
    }

    $parts = parse_url($streamUrl);
    if ($parts === false
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || !isset($parts['host'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['port'])) {
        return null;
    }

    $host = strtolower($parts['host']);
    $path = (string) ($parts['path'] ?? '');

    if ($platform === 'youtube') {
        $videoId = '';
        if ($host === 'youtu.be') {
            $videoId = trim($path, '/');
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if ($path === '/watch') {
                parse_str((string) ($parts['query'] ?? ''), $query);
                $videoId = is_string($query['v'] ?? null) ? $query['v'] : '';
            } elseif (preg_match('~^/(?:live|embed)/([A-Za-z0-9_-]{11})/?$~D', $path, $matches) === 1) {
                $videoId = $matches[1];
            }
        }

        if (preg_match('/^[A-Za-z0-9_-]{11}$/D', $videoId) !== 1) {
            return null;
        }

        return 'https://www.youtube-nocookie.com/embed/' . $videoId;
    }

    if ($platform === 'facebook'
        && in_array($host, ['facebook.com', 'www.facebook.com', 'm.facebook.com'], true)
        && preg_match('~/(?:videos?|live_videos|watch|live|share/v)(?:/|$)~i', $path) === 1) {
        $publicVideoUrl = 'https://' . $host . $path;
        if (isset($parts['query']) && $parts['query'] !== '') {
            $publicVideoUrl .= '?' . $parts['query'];
        }

        return 'https://www.facebook.com/plugins/video.php?href='
            . rawurlencode($publicVideoUrl)
            . '&show_text=false&width=560';
    }

    return null;
}
