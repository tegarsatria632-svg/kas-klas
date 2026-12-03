<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiFailoverPoolService
{
    private const COOLDOWN_429_SECONDS = 180;
    private const COOLDOWN_5XX_SECONDS = 60;
    private const COOLDOWN_404_SECONDS = 1800;
    private const COOLDOWN_AUTH_SECONDS = 300;

    /**
     * Resolve an API key safely across env(), getenv(), $_SERVER, and $_ENV.
     */
    public function resolveEnvKey(string $name): string
    {
        $candidates = [
            env($name),
            getenv($name),
            $_SERVER[$name] ?? null,
            $_ENV[$name] ?? null,
        ];

        foreach ($candidates as $val) {
            if (is_string($val)) {
                $clean = trim($val);
                if ($clean !== '') {
                    return $clean;
                }
            }
        }

        return '';
    }

    /**
     * Execute a text chat completion across Groq, Gemini Direct, and OpenRouter Free
     * with round-robin load spreading across fast primary models and automatic cooldown failover.
     */
    public function callChatWithFailover(array $messages, float $temperature = 0.4, int $maxTokens = 650): array
    {
        $groqKey = $this->resolveEnvKey('GROQ_API_KEY');
        $geminiKey = $this->resolveEnvKey('GEMINI_API_KEY');
        $openrouterKey = $this->resolveEnvKey('OPENROUTER_API_KEY');

        // Interleaved fast primary pool across all 3 providers so consecutive requests and
        // immediate failovers always spread RPM/RPD quota across independent providers.
        $primaryPool = [];
        if ($groqKey !== '') {
            $primaryPool[] = ['provider' => 'groq', 'model' => 'qwen/qwen3.8-27b'];
        }
        if ($geminiKey !== '') {
            $primaryPool[] = ['provider' => 'gemini', 'model' => 'gemini-3.5-flash-lite'];
        }
        if ($openrouterKey !== '') {
            $primaryPool[] = ['provider' => 'openrouter', 'model' => 'openrouter/free'];
        }
        if ($groqKey !== '') {
            $primaryPool[] = ['provider' => 'groq', 'model' => 'openai/gpt-oss-120b'];
        }
        if ($geminiKey !== '') {
            $primaryPool[] = ['provider' => 'gemini', 'model' => 'gemini-flash-lite-latest'];
        }
        if ($openrouterKey !== '') {
            $primaryPool[] = ['provider' => 'openrouter', 'model' => 'nvidia/nemotron-3.5-lightning:free'];
        }
        if ($groqKey !== '') {
            $primaryPool[] = ['provider' => 'groq', 'model' => 'openai/gpt-oss-20b'];
        }
        if ($geminiKey !== '') {
            $primaryPool[] = ['provider' => 'gemini', 'model' => 'gemini-3.1-flash-lite'];
        }

        $rotatedPrimary = $this->rotatePool('ai_chat_rr_counter', $primaryPool);

        // Interleaved secondary reserve pool across independent model families when primary models hit limits.
        $backupPool = [];
        if ($openrouterKey !== '') {
            $backupPool[] = ['provider' => 'openrouter', 'model' => 'baidu/ernie-5.5-flash-preview:free'];
        }
        if ($geminiKey !== '') {
            $backupPool[] = ['provider' => 'gemini', 'model' => 'gemini-flash-latest'];
        }
        if ($openrouterKey !== '') {
            $backupPool[] = ['provider' => 'openrouter', 'model' => 'google/gemma-4-31b-it:free'];
        }
        if ($geminiKey !== '') {
            $backupPool[] = ['provider' => 'gemini', 'model' => 'gemma-4-31b-it'];
        }
        if ($openrouterKey !== '') {
            $backupPool[] = ['provider' => 'openrouter', 'model' => 'google/gemma-4-26b-a4b-it:free'];
        }
        if ($geminiKey !== '') {
            $backupPool[] = ['provider' => 'gemini', 'model' => 'gemma-4-26b-a4b-it'];
        }
        if ($groqKey !== '') {
            $backupPool[] = ['provider' => 'groq', 'model' => 'allam-2-7b'];
        }
        if ($openrouterKey !== '') {
            $backupPool[] = ['provider' => 'openrouter', 'model' => 'nvidia/nemotron-3-ultra-550b-a55b:free'];
            $backupPool[] = ['provider' => 'openrouter', 'model' => 'particle-ai/particle-1:free'];
        }

        $candidates = array_merge($rotatedPrimary, $backupPool);
        if (empty($candidates)) {
            return [
                'success' => false,
                'error' => 'Tidak ada API key penyedia AI yang aktif pada server.',
                'is_token_exhausted' => false,
            ];
        }

        $keys = [
            'groq' => $groqKey,
            'gemini' => $geminiKey,
            'openrouter' => $openrouterKey,
        ];

        $attemptResult = $this->runChatCandidates($candidates, $keys, $messages, $temperature, $maxTokens, false);
        if ($attemptResult['success']) {
            return $attemptResult;
        }

        // Last-chance pass: if every model was skipped due to active cooldowns, retry top healthy-order entries once.
        if (!empty($attemptResult['skipped_all'])) {
            $retrySubset = array_slice($candidates, 0, 6);
            $attemptResult = $this->runChatCandidates($retrySubset, $keys, $messages, $temperature, $maxTokens, true);
            if ($attemptResult['success']) {
                return $attemptResult;
            }
        }

        $lastError = (string) ($attemptResult['error'] ?? 'Semua penyedia AI tidak merespons');
        Log::warning('All AI chat failover candidates failed', ['last_error' => $lastError]);

        $isTokenExhausted = (bool) preg_match(
            '/(?:rate.?limit|429|quota|token|credits?|tpm|rpd|too many requests|insufficient_quota|resource_exhausted|high demand|503)/i',
            $lastError
        );

        return [
            'success' => false,
            'error' => $lastError,
            'is_token_exhausted' => $isTokenExhausted,
        ];
    }

    /**
     * Check whether a specific (provider, model) or whole provider is temporarily cooled down.
     */
    public function isInCooldown(string $provider, string $model): bool
    {
        try {
            if (Cache::has($this->providerCooldownKey($provider))) {
                return true;
            }
            return Cache::has($this->modelCooldownKey($provider, $model));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Record a temporary cooldown after a 429, 503/5xx, 404, or auth error so subsequent calls skip dead models immediately.
     */
    public function markCooldown(string $provider, string $model, int $statusCode, ?int $retryAfter = null): void
    {
        try {
            if ($statusCode === 401 || $statusCode === 403) {
                Cache::put($this->providerCooldownKey($provider), time() + self::COOLDOWN_AUTH_SECONDS, self::COOLDOWN_AUTH_SECONDS);
                return;
            }

            if ($statusCode === 404) {
                Cache::put($this->modelCooldownKey($provider, $model), time() + self::COOLDOWN_404_SECONDS, self::COOLDOWN_404_SECONDS);
                return;
            }

            if ($statusCode === 429) {
                $ttl = $retryAfter !== null && $retryAfter > 0
                    ? min(600, max(30, $retryAfter))
                    : self::COOLDOWN_429_SECONDS;
                Cache::put($this->modelCooldownKey($provider, $model), time() + $ttl, $ttl);
                return;
            }

            if ($statusCode >= 500 || $statusCode === 0) {
                Cache::put($this->modelCooldownKey($provider, $model), time() + self::COOLDOWN_5XX_SECONDS, self::COOLDOWN_5XX_SECONDS);
            }
        } catch (\Throwable $e) {
            // Never fail a request if cache storage is unavailable.
        }
    }

    /**
     * Call OpenRouter multimodal vision models as backup for image OCR/validation when Gemini Vision is unavailable.
     */
    public function callOpenRouterVisionBackup(
        string $systemPrompt,
        string $userPrompt,
        string $binaryContent,
        string $mimeType,
        int $maxTokens = 4096,
        int $timeoutSeconds = 22
    ): array {
        $apiKey = $this->resolveEnvKey('OPENROUTER_API_KEY');
        if ($apiKey === '') {
            return ['success' => false, 'error' => 'Backup vision key unavailable.'];
        }

        // OpenRouter free vision endpoints accept standard image data URIs (not PDFs).
        if (!in_array($mimeType, ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'], true)) {
            return ['success' => false, 'error' => 'Backup vision only supports image files.'];
        }

        $visionModels = $this->rotatePool('ai_or_vision_rr_counter', [
            'nvidia/nemotron-3.5-super-vl:free',
            'google/gemma-4-31b-it:free',
            'google/gemma-4-26b-a4b-it:free',
            'particle-ai/particle-1:free',
            'openrouter/free',
        ]);

        $dataUri = 'data:' . $mimeType . ';base64,' . base64_encode($binaryContent);
        $attempt = $this->runOpenRouterVisionCandidates(
            $visionModels,
            $apiKey,
            $systemPrompt,
            $userPrompt,
            $dataUri,
            $maxTokens,
            $timeoutSeconds,
            false
        );

        if (!empty($attempt['success'])) {
            return $attempt;
        }

        if (!empty($attempt['skipped_all'])) {
            $retryAttempt = $this->runOpenRouterVisionCandidates(
                array_slice($visionModels, 0, 2),
                $apiKey,
                $systemPrompt,
                $userPrompt,
                $dataUri,
                $maxTokens,
                $timeoutSeconds,
                true
            );
            if (!empty($retryAttempt['success'])) {
                return $retryAttempt;
            }
            $attempt = $retryAttempt;
        }

        return [
            'success' => false,
            'error' => (string) ($attempt['error'] ?: 'Backup vision unavailable.'),
        ];
    }

    private function runOpenRouterVisionCandidates(
        array $visionModels,
        string $apiKey,
        string $systemPrompt,
        string $userPrompt,
        string $dataUri,
        int $maxTokens,
        int $timeoutSeconds,
        bool $ignoreCooldown
    ): array {
        $lastError = '';
        $attempted = 0;

        foreach ($visionModels as $model) {
            if (!$ignoreCooldown && $this->isInCooldown('openrouter_vision', $model)) {
                continue;
            }

            $attempted++;
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'HTTP-Referer' => (string) config('app.url', 'https://kas-klas.vercel.app'),
                    'X-Title' => 'Sistem Kas Informatika UPS',
                    'Content-Type' => 'application/json',
                ])->timeout($timeoutSeconds)->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => $model,
                    'temperature' => 0.0,
                    'max_tokens' => $maxTokens,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $userPrompt],
                                ['type' => 'image_url', 'image_url' => ['url' => $dataUri]],
                            ],
                        ],
                    ],
                ]);

                if ($response->successful()) {
                    $json = $response->json();
                    $text = $this->extractOpenAiContent($json);
                    if ($text !== '') {
                        return [
                            'success' => true,
                            'model' => 'or:' . $model,
                            'text' => $this->stripThinkingTags($text),
                        ];
                    }
                    $lastError = 'OpenRouter Vision ' . $model . ' returned empty content.';
                    $this->markCooldown('openrouter_vision', $model, 502);
                } else {
                    $status = $response->status();
                    $err = $response->json();
                    $retryAfter = is_numeric($response->header('Retry-After')) ? (int) $response->header('Retry-After') : null;
                    $lastError = 'OpenRouter Vision ' . $model . ': ' . ($err['error']['message'] ?? ('HTTP ' . $status));
                    $this->markCooldown('openrouter_vision', $model, $status, $retryAfter);
                }
            } catch (\Throwable $e) {
                $lastError = 'OpenRouter Vision ' . $model . ' error: ' . $e->getMessage();
                $this->markCooldown('openrouter_vision', $model, 0);
            }
        }

        return [
            'success' => false,
            'error' => $lastError,
            'skipped_all' => $attempted === 0,
        ];
    }

    private function runChatCandidates(
        array $candidates,
        array $keys,
        array $messages,
        float $temperature,
        int $maxTokens,
        bool $ignoreCooldown
    ): array {
        $lastError = '';
        $attempted = 0;

        foreach ($candidates as $cand) {
            $provider = $cand['provider'];
            $model = $cand['model'];
            $apiKey = $keys[$provider] ?? '';
            if ($apiKey === '') {
                continue;
            }
            if (!$ignoreCooldown && $this->isInCooldown($provider, $model)) {
                continue;
            }

            $attempted++;
            $res = $this->dispatchSingleChatCall($provider, $model, $apiKey, $messages, $temperature, $maxTokens);
            if (!empty($res['success'])) {
                return [
                    'success' => true,
                    'reply' => $res['reply'],
                    'provider' => $provider . ':' . $model,
                ];
            }

            $lastError = (string) ($res['error'] ?? ($provider . ' ' . $model . ' failed'));
            $status = (int) ($res['status'] ?? 0);
            $retryAfter = isset($res['retry_after']) ? (int) $res['retry_after'] : null;
            $this->markCooldown($provider, $model, $status, $retryAfter);
        }

        return [
            'success' => false,
            'error' => $lastError,
            'skipped_all' => $attempted === 0,
        ];
    }

    private function dispatchSingleChatCall(
        string $provider,
        string $model,
        string $apiKey,
        array $messages,
        float $temperature,
        int $maxTokens
    ): array {
        try {
            if ($provider === 'groq') {
                // Reasoning models consume part of max_tokens before emitting final content.
                $effectiveMaxTokens = strpos($model, 'gpt-oss-') !== false ? max($maxTokens, 768) : $maxTokens;
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ])->timeout(14)->post('https://api.groq.com/openai/v1/chat/completions', [
                    'model' => $model,
                    'messages' => $messages,
                    'temperature' => $temperature,
                    'max_tokens' => $effectiveMaxTokens,
                    'top_p' => 1,
                    'stream' => false,
                ]);

                if ($response->successful()) {
                    $text = $this->extractOpenAiContent($response->json());
                    if ($text !== '') {
                        return ['success' => true, 'reply' => $this->stripThinkingTags($text)];
                    }
                    return ['success' => false, 'status' => 502, 'error' => 'Groq ' . $model . ' returned empty content'];
                }

                $err = $response->json();
                return [
                    'success' => false,
                    'status' => $response->status(),
                    'retry_after' => is_numeric($response->header('Retry-After')) ? (int) $response->header('Retry-After') : null,
                    'error' => 'Groq ' . $model . ': ' . ($err['error']['message'] ?? ('HTTP ' . $response->status())),
                ];
            }

            if ($provider === 'gemini') {
                $isGemma = stripos($model, 'gemma-') === 0;
                $payload = $this->buildGeminiChatPayload($messages, $temperature, $maxTokens, $isGemma);
                $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/'
                    . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);

                $response = Http::withHeaders([
                    'Content-Type' => 'application/json',
                ])->timeout(15)->post($endpoint, $payload);

                if ($response->successful()) {
                    $text = $this->extractGeminiContent($response->json());
                    if ($text !== '') {
                        return ['success' => true, 'reply' => $this->stripThinkingTags($text)];
                    }
                    return ['success' => false, 'status' => 502, 'error' => 'Gemini ' . $model . ' returned empty content'];
                }

                $err = $response->json();
                return [
                    'success' => false,
                    'status' => $response->status(),
                    'retry_after' => is_numeric($response->header('Retry-After')) ? (int) $response->header('Retry-After') : null,
                    'error' => 'Gemini ' . $model . ': ' . ($err['error']['message'] ?? ('HTTP ' . $response->status())),
                ];
            }

            if ($provider === 'openrouter') {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'HTTP-Referer' => (string) config('app.url', 'https://kas-klas.vercel.app'),
                    'X-Title' => 'Sistem Kas Informatika UPS',
                    'Content-Type' => 'application/json',
                ])->timeout(16)->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => $model,
                    'messages' => $messages,
                    'temperature' => $temperature,
                    'max_tokens' => $maxTokens,
                ]);

                if ($response->successful()) {
                    $text = $this->extractOpenAiContent($response->json());
                    if ($text !== '') {
                        return ['success' => true, 'reply' => $this->stripThinkingTags($text)];
                    }
                    return ['success' => false, 'status' => 502, 'error' => 'OpenRouter ' . $model . ' returned empty content'];
                }

                $err = $response->json();
                return [
                    'success' => false,
                    'status' => $response->status(),
                    'retry_after' => is_numeric($response->header('Retry-After')) ? (int) $response->header('Retry-After') : null,
                    'error' => 'OpenRouter ' . $model . ': ' . ($err['error']['message'] ?? ('HTTP ' . $response->status())),
                ];
            }
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => 0,
                'error' => $provider . ' ' . $model . ' error: ' . $e->getMessage(),
            ];
        }

        return ['success' => false, 'status' => 0, 'error' => 'Unsupported provider: ' . $provider];
    }

    private function buildGeminiChatPayload(array $messages, float $temperature, int $maxTokens, bool $isGemma): array
    {
        $systemTexts = [];
        $contents = [];

        foreach ($messages as $msg) {
            $role = (string) ($msg['role'] ?? 'user');
            $content = trim((string) ($msg['content'] ?? ''));
            if ($content === '') {
                continue;
            }

            if ($role === 'system') {
                $systemTexts[] = $content;
                continue;
            }

            $geminiRole = $role === 'assistant' ? 'model' : 'user';
            $lastIndex = count($contents) - 1;
            if ($lastIndex >= 0 && $contents[$lastIndex]['role'] === $geminiRole) {
                $contents[$lastIndex]['parts'][0]['text'] .= "\n\n" . $content;
            } else {
                $contents[] = [
                    'role' => $geminiRole,
                    'parts' => [['text' => $content]],
                ];
            }
        }

        // Gemini generateContent requires conversation turns to start with a user turn.
        while (!empty($contents) && $contents[0]['role'] !== 'user') {
            array_shift($contents);
        }

        $systemCombined = implode("\n\n", $systemTexts);

        if (empty($contents)) {
            $contents[] = [
                'role' => 'user',
                'parts' => [['text' => $systemCombined !== '' ? $systemCombined : 'Halo']],
            ];
            $systemCombined = '';
        } elseif ($isGemma && $systemCombined !== '') {
            // Gemma models on Google AI Studio do not accept systemInstruction; prepend to first user turn.
            $firstText = (string) ($contents[0]['parts'][0]['text'] ?? '');
            $contents[0]['parts'][0]['text'] = $systemCombined . "\n\nPertanyaan pengguna:\n" . $firstText;
            $systemCombined = '';
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
            ],
        ];

        if ($systemCombined !== '' && !$isGemma) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemCombined]],
            ];
        }

        return $payload;
    }

    private function extractOpenAiContent($json): string
    {
        if (!is_array($json)) {
            return '';
        }
        $content = $json['choices'][0]['message']['content'] ?? '';
        if (is_array($content)) {
            $parts = [];
            foreach ($content as $chunk) {
                if (is_array($chunk) && isset($chunk['text']) && is_string($chunk['text'])) {
                    $parts[] = $chunk['text'];
                }
            }
            return trim(implode("\n", $parts));
        }
        return trim((string) $content);
    }

    private function extractGeminiContent($json): string
    {
        if (!is_array($json) || empty($json['candidates'][0]['content']['parts'])) {
            return '';
        }
        $chunks = [];
        foreach ($json['candidates'][0]['content']['parts'] as $part) {
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                $chunks[] = $part['text'];
            }
        }
        return trim(implode("\n", $chunks));
    }

    private function stripThinkingTags(string $text): string
    {
        $clean = preg_replace('/<think>.*?<\/think>/s', '', $text);
        return trim((string) $clean);
    }

    public function rotatePool(string $counterKey, array $pool): array
    {
        $count = count($pool);
        if ($count <= 1) {
            return $pool;
        }

        $offset = 0;
        try {
            $next = (int) Cache::get($counterKey, 0);
            $offset = $next % $count;
            Cache::put($counterKey, $next + 1, 86400);
        } catch (\Throwable $e) {
            $offset = 0;
        }

        if ($offset === 0) {
            return $pool;
        }

        return array_merge(array_slice($pool, $offset), array_slice($pool, 0, $offset));
    }

    private function modelCooldownKey(string $provider, string $model): string
    {
        return 'ai_cd_m:' . sha1($provider . '|' . $model);
    }

    private function providerCooldownKey(string $provider): string
    {
        return 'ai_cd_p:' . sha1($provider);
    }
}
