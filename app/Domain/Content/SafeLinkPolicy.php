<?php

namespace App\Domain\Content;

final class SafeLinkPolicy
{
    /**
     * Accept host-first website input as an absolute HTTP URL, allowing
     * HTTP-only destinations without guessing that they support HTTPS.
     * Explicit HTTP and HTTPS schemes remain authoritative, including when
     * an HTTP website redirects to HTTPS. isAllowed() stays strict for rendered
     * links, rich text and persisted content.
     *
     * Explicit other schemes, protocol-relative URLs, credentials and malformed
     * values are rejected, never silently rewritten.
     */
    public function normalizeHttpUrl(string $input): ?string
    {
        $input = trim($input);
        if ($input === '' || str_starts_with($input, '/') || str_contains($input, '\\')) {
            return null;
        }

        // Do not turn javascript:, ftp:, mailto: or an incomplete http:
        // scheme into a guessed hostname.
        $scheme = parse_url($input, PHP_URL_SCHEME);
        if ($scheme === false) {
            return null;
        }

        if (is_string($scheme)) {
            if (! in_array(strtolower($scheme), ['http', 'https'], true)) {
                return null;
            }

            $url = $input;
        } else {
            $url = 'http://'.$input;
        }

        if (mb_strlen($url) > 2048) {
            return null;
        }

        return $this->isAllowed($url) ? $url : null;
    }

    public function isAllowedExternalImageUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true)
            && $this->isAllowed($url);
    }

    public function isAllowed(string $url): bool
    {
        if ($url === '' || trim($url) !== $url) {
            return false;
        }

        if (preg_match('/[\x00-\x20\x7F]/', $url) === 1 || str_contains($url, '\\')) {
            return false;
        }

        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https', 'mailto'], true)) {
            return false;
        }

        if ($scheme === 'mailto') {
            return isset($parts['path'])
                && $parts['path'] !== ''
                && ! array_key_exists('host', $parts)
                && ! array_key_exists('user', $parts)
                && ! array_key_exists('pass', $parts)
                && ! array_key_exists('query', $parts)
                && ! array_key_exists('fragment', $parts)
                && filter_var($parts['path'], FILTER_VALIDATE_EMAIL) !== false;
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && ! empty($parts['host'])
            && ! array_key_exists('user', $parts)
            && ! array_key_exists('pass', $parts);
    }
}
