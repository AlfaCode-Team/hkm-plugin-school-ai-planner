<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Support;

/**
 * Pulls a JSON object out of a model reply.
 *
 * Legacy source: ai/_ai_config.php (elimu_ai_json). Models wrap JSON in
 * ```json fences often enough that every caller re-implemented the strip; the
 * substring fallback rescues a reply with a stray sentence before or after the
 * object. Returns null when no object can be recovered. A recovered value is
 * still UNTRUSTED: the domain shape check runs after this.
 */
final class ModelJson
{
    /** @return array<mixed>|null */
    public static function decode(string $content): ?array
    {
        $content = trim($content);
        $content = (string) preg_replace('/^```(?:json)?\s*/i', '', $content);
        $content = (string) preg_replace('/\s*```$/', '', $content);
        $content = trim($content);

        $decoded = json_decode($content, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $start = strpos($content, '{');
        $end   = strrpos($content, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($content, $start, $end - $start + 1), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }
}
