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
