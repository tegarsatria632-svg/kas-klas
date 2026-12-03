<?php

namespace App\Services;

class InputSecurityService
{
    /**
     * Detect common XSS, HTML/JS script injection, PHP tag, and SQL injection payloads.
     * Returns a short reason code if suspicious, or null when clean.
     */
    public static function detectMaliciousInput(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (strpos($value, "\0") !== false) {
            return 'null_byte';
        }

        // Decode URL/HTML entities (up to two passes) so encoded payloads like %3Cscript%3E or %253Cscript%253E are caught.
        $decodedOnce = html_entity_decode(rawurldecode($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decodedTwice = html_entity_decode(rawurldecode($decodedOnce), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $candidates = array_values(array_unique([$value, $decodedOnce, $decodedTwice]));

        $xssPatterns = [
            '/<\s*\/?\s*(?:script|iframe|object|embed|svg|math|style|link|meta|base|form|applet|body|img|video|audio|details|marquee|input|button|textarea|select|template|noscript|title|a|div)\b/i',
            '/<\?(?:php|=)?/i',
            '/\bon(?:abort|blur|change|click|dblclick|drag|drop|error|focus|input|keydown|keypress|keyup|load|mousedown|mouseenter|mouseleave|mousemove|mouseout|mouseover|mouseup|pointerover|reset|resize|scroll|select|submit|toggle|unload)\s*=/i',
            '/\b(?:javascript|vbscript|livescript)\s*:/i',
            '/\bdata\s*:\s*text\/html/i',
            '/\b(?:document\s*\.\s*(?:cookie|write|domain|location)|window\s*\.\s*location|eval\s*\(|Function\s*\(|setTimeout\s*\(|setInterval\s*\(|alert\s*\(|confirm\s*\(|prompt\s*\()/i',
            '/`[^`]*\$\{/',
        ];

        $sqliPatterns = [
            '/\bunion\s+(?:all\s+)?select\b/i',
            '/;\s*(?:select|drop|delete|truncate|alter|create|insert|update|exec|execute|grant|revoke)\b/i',
            '/(?:\'|")\s*(?:or|and)\s*(?:\'[^\']*\'|"[^"]*"|\d+)\s*=\s*(?:\'[^\']*\'?|"[^"]*"?|\d+)/i',
            '/(?:\'|")\s*(?:or|and)\s+(?:true|false|1\s*=\s*1)\b/i',
            '/\b(?:sleep|benchmark|pg_sleep|waitfor\s+delay)\s*\(/i',
            '/\b(?:information_schema|pg_catalog|sqlite_master|xp_cmdshell|load_file|into\s+outfile)\b/i',
            '/\/\*.*?\*\//s',
            '/(?:\'|")\s*(?:--|#)/',
            '/(?:\'|"|\b(?:or|and)\b).*--\s*$/i',
        ];

        foreach ($candidates as $text) {
            foreach ($xssPatterns as $pat) {
                if (preg_match($pat, $text)) {
                    return 'xss_script';
                }
            }
            foreach ($sqliPatterns as $pat) {
                if (preg_match($pat, $text)) {
                    return 'sql_injection';
                }
            }
        }

        return null;
    }

    /**
     * Reject angle brackets or script patterns on identity/text fields (name, NPM, login).
     */
    public static function hasUnsafeMarkup(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (self::detectMaliciousInput($value) !== null) {
            return true;
        }

        return (bool) preg_match('/[<>`\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value);
    }

    /**
     * Validate and sanitize a search query before passing it to parameterized LIKE queries.
     */
    public static function sanitizeSearchQuery(?string $raw, int $maxLength = 60): array
    {
        if ($raw === null) {
            return ['blocked' => false, 'reason' => null, 'query' => '', 'escaped_like' => ''];
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return ['blocked' => false, 'reason' => null, 'query' => '', 'escaped_like' => ''];
        }

        $threat = self::detectMaliciousInput($trimmed);
        if ($threat !== null || preg_match('/[<>`\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $trimmed)) {
            return [
                'blocked' => true,
                'reason' => $threat ?: 'unsafe_characters',
                'query' => '',
                'escaped_like' => '',
            ];
        }

        // Collapse whitespace and cap length to prevent LIKE wildcard / memory abuse.
        $clean = preg_replace('/\s+/', ' ', $trimmed);
        $clean = mb_substr((string) $clean, 0, $maxLength);

        return [
            'blocked' => false,
            'reason' => null,
            'query' => $clean,
            'escaped_like' => self::escapeLike(mb_strtolower($clean, 'UTF-8')),
        ];
    }

    /**
     * Escape SQL LIKE wildcards using '!' so ESCAPE '!' behaves identically on MySQL, PostgreSQL, and SQLite.
     */
    public static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * Produce a short, inert audit preview of a blocked payload without control chars.
     */
    public static function safeAuditSnippet(string $value, int $maxLen = 120): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
        return mb_substr(trim((string) $clean), 0, $maxLen);
    }

    /**
     * Strip accidental AI model or vendor brand mentions from user-facing replies.
     */
    public static function scrubAiVendorIdentity(string $text, string $replacement = 'Sistem Verifikasi'): string
    {
        if ($text === '') {
            return '';
        }

        $patterns = [
            '/\b(?:Google\s+)?Gemini(?:\s+Vision)?(?:\s+Lens)?(?:\s+[\d\.]+(?:[\s\-]+(?:Flash|Lite|Pro|Preview|Latest|[a-z0-9\-]+))*)?\b/i',
            '/\bGoogle\s+Lens\b/i',
            '/\b(?:Groq|OpenRouter)(?:\s+(?:AI|API|Backup|Free))?\b/i',
            '/\b(?:openai\/)?gpt-[a-z0-9\.\-]+\b/i',
            '/\b(?:meta-llama\/)?llama(?:[\-\s]?[\d\.]+(?:[a-z0-9\.\-]*)?)?\b/i',
            '/\b(?:qwen\/)?qwen(?:[\-\s]?[\d\.]+(?:[a-z0-9\.\-]*)?)?\b/i',
            '/\b(?:google\/)?gemma(?:[\-\s]?[\d\.]+(?:[a-z0-9\.\-]*)?)?\b/i',
            '/\b(?:nvidia\/)?nemotron(?:[\-\s]?[\d\.]+(?:[a-z0-9\.\-]*)?)?\b/i',
            '/\b(?:baidu\/)?ernie(?:[\-\s]?[\d\.]+(?:[a-z0-9\.\-]*)?)?\b/i',
            '/\b(?:particle-ai\/)?particle[\-\s]?[\d\.]+(?:[a-z0-9\.\-]*)?\b/i',
            '/\ballam[\-\s]?[\d\.]+(?:[a-z0-9\.\-]*)?\b/i',
            '/\b(?:OpenAI|ChatGPT|Anthropic|DeepSeek|NVIDIA|Baidu)\b/i',
            '/\bClaude(?:\s+[\d\.]+(?:\s+(?:Sonnet|Opus|Haiku))?)?\b/i',
        ];

        $cleaned = preg_replace($patterns, $replacement, $text);
        return trim((string) preg_replace('/\s{2,}/', ' ', (string) $cleaned));
    }
}
