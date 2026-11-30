<?php
/**
 * Small shared view/query helpers used across admin and customer pages.
 */

/**
 * Build a safe <img src> from a stored image path.
 * Handles remote URLs, uploaded files and bundled assets (paths may contain spaces).
 * Pages live one folder below the project root, hence the "../" prefix.
 */
function imageSrc(?string $path, string $prefix = '../'): string
{
    $path = trim((string)$path);

    if ($path === '') {
        return 'data:image/svg+xml;utf8,' . rawurlencode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120">'
            . '<rect width="120" height="120" fill="#fff4dc"/>'
            . '<text x="60" y="72" font-size="48" text-anchor="middle">🎁</text></svg>'
        );
    }

    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    // Encode each path segment (spaces etc.) but keep the slashes.
    $segments = array_map('rawurlencode', explode('/', ltrim($path, '/')));
    return $prefix . implode('/', $segments);
}

/** Format a database timestamp for display. */
function formatDateTime(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $time = strtotime($value);
    return $time ? date('d M Y, h:i A', $time) : '—';
}

/** Render a coloured status badge (Pending / Fulfilled / Cancelled / ...). */
function statusBadge(string $status): string
{
    $key = preg_replace('/[^a-z_]/', '', strtolower($status));
    return '<span class="status-badge status-' . escape($key) . '">'
        . escape(ucfirst($status)) . '</span>';
}

/** Read a trimmed string from $_GET with a max length. */
function getString(string $key, int $maxLength = 100): string
{
    $value = $_GET[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return mb_substr(trim($value), 0, $maxLength);
}

/** Current page number from ?page=, minimum 1. */
function currentPage(): int
{
    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
    return ($page && $page > 0) ? $page : 1;
}

/** Render pagination links, preserving the other query-string filters. */
function renderPager(int $page, int $totalPages): string
{
    if ($totalPages <= 1) {
        return '';
    }

    $params = $_GET;
    $html = '<nav class="pager" aria-label="Pagination">';

    $link = function (int $p, string $label, bool $current = false) use ($params): string {
        if ($current) {
            return '<span class="current">' . escape($label) . '</span>';
        }
        $params['page'] = $p;
        return '<a href="?' . escape(http_build_query($params)) . '">'
            . escape($label) . '</a>';
    };

    if ($page > 1) {
        $html .= $link($page - 1, '‹ Prev');
    }

    $start = max(1, $page - 2);
    $end = min($totalPages, $page + 2);
    for ($p = $start; $p <= $end; $p++) {
        $html .= $link($p, (string)$p, $p === $page);
    }

    if ($page < $totalPages) {
        $html .= $link($page + 1, 'Next ›');
    }

    return $html . '</nav>';
}

/** Flash message helpers (stored in the session, shown once). */
function setFlash(string $type, string $text): void
{
    $_SESSION['flash'] = ['type' => $type, 'text' => $text];
}

function renderFlash(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    $type = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true)
        ? $flash['type'] : 'info';

    return '<div class="alert alert-' . $type . ' alert-dismissible fade show" role="alert">'
        . escape($flash['text'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
        . '</div>';
}

/** Age groups used for products and child profiles. */
function ageGroupOptions(): array
{
    return ['0-2 years', '2-5 years', '3-8 years', '5-10 years', '6-12 years', '12+ years'];
}

/** Read a trimmed string from $_POST (arrays and missing keys become ''). */
function postString(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}


/**
 * Public base URL of the application, used inside generated QR codes.
 *
 * Uses APP_URL from .env when set (recommended: your LAN IP or domain, so
 * phones can open the link). Otherwise it is derived from the current request.
 */
function appBaseUrl(): string
{
    $configured = env('APP_URL');
    if ($configured) {
        return rtrim($configured, '/');
    }

    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)) {
        $host = 'localhost';
    }

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/x/y.php'))), '/');

    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}
