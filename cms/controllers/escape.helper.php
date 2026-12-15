<?php

/**
 * Escape a value for safe output inside HTML (also used for HTML rendered by
 * Dompdf with isRemoteEnabled, where unescaped client data could inject
 * <img src="http://internal/..."> and trigger server-side requests).
 */
function pos_html($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Escape a stored URL for an href/src/action attribute. Only http(s) and
 * scheme-less (relative) values survive; javascript:, data:, vbscript: and
 * obfuscated variants (entities, embedded whitespace/control chars, mixed
 * case) are replaced by "#". The result is already attribute-escaped.
 */
function pos_url($value): string
{
    $url = trim((string)($value ?? ''));

    // What the browser would see: decode entities, then drop whitespace/control chars.
    $normalized = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $normalized = preg_replace('/[\x00-\x20\x7f]+/u', '', $normalized) ?? '';

    if ($normalized === '') {
        return '';
    }

    if (preg_match('/^([^\/?#:]*):/', $normalized, $match) && !in_array(strtolower($match[1]), ['http', 'https'], true)) {
        return '#';
    }

    // A raw "&#106;avascript:" survives as text (no entity decoding happens in
    // the URL itself) but is still refused above: the normalized form is used.
    return htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Same rules as pos_url(), for url('...') inside a style attribute. The browser
 * decodes entities before parsing CSS, so delimiters are percent-encoded instead.
 */
function pos_css_url($value): string
{
    $url = htmlspecialchars_decode(pos_url($value), ENT_QUOTES);
    $url = preg_replace_callback('/[\'"();\\\\\x00-\x20\x7f]/', static fn ($m) => rawurlencode($m[0]), $url);

    return pos_html($url);
}

/** JSON for an HTML attribute of any quote style; the browser decodes it back. */
function pos_json_attr($value): string
{
    return htmlspecialchars((string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** JSON literal for an inline <script>: no <, >, &, ' or " can break out of it. */
function pos_json_script($value): string
{
    return (string)json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/** A CSS color/length value for a style attribute; anything else becomes "". */
function pos_css_value($value): string
{
    $value = trim((string)($value ?? ''));

    return preg_match('/^[#A-Za-z0-9(),.%\s-]{1,64}$/', $value) ? $value : '';
}
