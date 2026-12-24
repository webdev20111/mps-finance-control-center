<?php
// AI assistant: the ONLY file that talks to the AI model.
// Supports Ollama (default), Google Gemini, and OpenAI-compatible endpoints via env vars.
//
// Settings (environment variables):
// The Ask FinCon settings screen (table app_settings) overrides AI_PROVIDER, OLLAMA_MODEL and GEMINI_MODEL.
// API keys are never stored in the database: use environment variables, or a file ai_keys.local.php that is
// NOT committed to git:  <?php return ['GEMINI_API_KEY' => '...'];
//
//   AI_PROVIDER     ollama (default) | gemini | openai
//   OLLAMA_URL      default http://localhost:11434
//   OLLAMA_MODEL    default llama3.2
//   GEMINI_API_KEY  required when AI_PROVIDER=gemini
//   GEMINI_MODEL    default gemini-2.5-flash
//   AI_BASE_URL     default https://api.openai.com/v1  (when AI_PROVIDER=openai)
//   AI_API_KEY      required when AI_PROVIDER=openai
//   AI_MODEL        default gpt-4o-mini                (when AI_PROVIDER=openai)

// Value from the optional local file ai_keys.local.php (for XAMPP, where setting environment variables is awkward).
function ai_local_value(string $name): string
{
    static $vals = null;
    if ($vals === null) {
        $vals = [];
        $f = __DIR__ . '/ai_keys.local.php';
        if (is_file($f)) {
            $x = include $f;
            if (is_array($x)) {
                $vals = $x;
            }
        }
    }
    return trim((string)($vals[$name] ?? ''));
}

function ai_env(string $name, string $default = ''): string
{
    $v = getenv($name);
    if ($v === false || $v === '') {
        $v = $_ENV[$name] ?? '';
    }
    $v = trim((string)$v);
    if ($v === '') {
        $v = ai_local_value($name);
    }
    return ($v !== '') ? $v : $default;
}

// Choices saved on the Ask FinCon settings screen. They beat environment variables. No table yet = no overrides.
function ai_setting(string $key, bool $reload = false): string
{
    static $cache = null;
    if ($reload) {
        $cache = null;
    }
    if ($cache === null) {
        $cache = [];
        $pdo = $GLOBALS['pdo'] ?? null;
        if ($pdo instanceof PDO) {
            try {
                foreach ($pdo->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('ai_provider','ollama_model','gemini_model')") as $r) {
                    $cache[$r['setting_key']] = trim((string)$r['setting_value']);
                }
            } catch (Throwable $e) {
                // the settings table has not been created yet
            }
        }
    }
    return $cache[$key] ?? '';
}

function ai_provider(): string
{
    $p = ai_setting('ai_provider');
    if (in_array($p, ['ollama', 'gemini'], true)) {
        return $p;
    }
    return strtolower(ai_env('AI_PROVIDER', 'ollama'));
}

function ai_model_ollama(): string
{
    $m = ai_setting('ollama_model');
    return ($m !== '') ? $m : ai_env('OLLAMA_MODEL', 'llama3.2');
}

function ai_model_gemini(): string
{
    $m = ai_setting('gemini_model');
    return ($m !== '') ? $m : ai_env('GEMINI_MODEL', 'gemini-2.5-flash');
}

// Tiny round trip used by the "Test" button on the settings screen.
function ai_test_connection(): array
{
    $provider = ai_provider();
    $model = ($provider === 'gemini') ? ai_model_gemini() : (($provider === 'ollama') ? ai_model_ollama() : ai_env('AI_MODEL', 'gpt-4o-mini'));
    $t = microtime(true);
    try {
        ai_json([
            ['role' => 'system', 'content' => 'Reply with JSON only.'],
            ['role' => 'user', 'content' => 'Return exactly {"ok":true}'],
        ]);
        return ['ok' => true, 'provider' => $provider, 'model' => $model, 'ms' => (int)round((microtime(true) - $t) * 1000)];
    } catch (Throwable $e) {
        return ['ok' => false, 'provider' => $provider, 'model' => $model, 'error' => $e->getMessage()];
    }
}

function ai_redact_secret(string $text, string $secret): string
{
    if ($secret === '') {
        return $text;
    }
    return str_replace($secret, '[REDACTED]', $text);
}

function ai_http_post(string $url, array $headers, array $payload, int $timeout, string $secret = ''): array
{
    $bodyJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($bodyJson === false) {
        throw new RuntimeException('AI request could not be encoded.');
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => $bodyJson,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => $timeout,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false || $code !== 200) {
        $safeErr = ai_redact_secret($err, $secret);
        throw new RuntimeException('AI service error (HTTP ' . $code . ')' . ($safeErr !== '' ? ' ' . $safeErr : ''));
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        throw new RuntimeException('AI service returned an unexpected response.');
    }
    return $data;
}

function ai_decode_json_text(string $raw): array
{
    $text = trim($raw);
    $data = json_decode($text, true);
    if (is_array($data)) {
        return $data;
    }
    if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $m)) {
        $data = json_decode($m[1], true);
        if (is_array($data)) {
            return $data;
        }
    }
    throw new RuntimeException('The AI did not return valid data.');
}

function ai_post(array $payload, int $timeout): array
{
    $base = rtrim(ai_env('OLLAMA_URL', 'http://localhost:11434'), '/');
    $data = ai_http_post(
        $base . '/api/chat',
        ['Content-Type: application/json'],
        $payload,
        $timeout
    );
    if (!isset($data['message']) || !is_array($data['message'])) {
        throw new RuntimeException('AI service returned an unexpected response.');
    }
    return $data['message'];
}

function ai_gemini_generate(array $messages, bool $expectJson, int $timeout): string
{
    $apiKey = ai_env('GEMINI_API_KEY');
    if ($apiKey === '') {
        throw new RuntimeException('AI service is not configured (missing GEMINI_API_KEY).');
    }
    $model = ai_model_gemini();
    $url = rtrim(ai_env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/') . '/models/' . rawurlencode($model) . ':generateContent';

    $sysParts = [];
    $contents = [];
    foreach ($messages as $m) {
        $role = (string)($m['role'] ?? 'user');
        $text = (string)($m['content'] ?? '');
        if ($role === 'system') {
            if ($text !== '') {
                $sysParts[] = $text;
            }
            continue;
        }
        $contents[] = [
            'role'  => ($role === 'assistant') ? 'model' : 'user',
            'parts' => [['text' => $text]],
        ];
    }

    $genConfig = ['temperature' => 0];
    if ($expectJson) {
        $genConfig['responseMimeType'] = 'application/json';
    }

    $payload = [
        'contents'         => $contents,
        'generationConfig' => $genConfig,
    ];
    if ($sysParts) {
        $payload['systemInstruction'] = ['parts' => [['text' => implode("\n\n", $sysParts)]]];
    }

    $data = ai_http_post(
        $url,
        ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
        $payload,
        $timeout,
        $apiKey
    );

    $parts = $data['candidates'][0]['content']['parts'] ?? null;
    if (!is_array($parts)) {
        throw new RuntimeException('AI service returned an unexpected response.');
    }
    $out = '';
    foreach ($parts as $part) {
        if (is_array($part) && empty($part['thought']) && isset($part['text'])) {
            $out .= (string)$part['text'];
        }
    }
    if (trim($out) === '') {
        throw new RuntimeException('The AI did not return valid data.');
    }
    return $out;
}

function ai_openai_endpoint(): string
{
    $base = rtrim(ai_env('AI_BASE_URL', 'https://api.openai.com/v1'), '/');
    if (substr($base, -17) === '/chat/completions') {
        return $base;
    }
    if (substr($base, -3) === '/v1') {
        return $base . '/chat/completions';
    }
    return $base . '/v1/chat/completions';
}

function ai_openai_chat(array $messages, bool $expectJson, int $timeout): string
{
    $apiKey = ai_env('AI_API_KEY');
    if ($apiKey === '') {
        throw new RuntimeException('AI service is not configured (missing AI_API_KEY).');
    }
    $model = ai_env('AI_MODEL', 'gpt-4o-mini');
    $payload = [
        'model'       => $model,
        'messages'    => $messages,
        'temperature' => 0,
    ];
    if ($expectJson) {
        $payload['response_format'] = ['type' => 'json_object'];
    }

    $data = ai_http_post(
        ai_openai_endpoint(),
        ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
        $payload,
        $timeout,
        $apiKey
    );

    $content = $data['choices'][0]['message']['content'] ?? null;
    if (!is_string($content) || trim($content) === '') {
        throw new RuntimeException('AI service returned an unexpected response.');
    }
    return $content;
}

// Chat with tools (used by the AI Assistant page).
function ai_chat(array $messages, array $tools): array
{
    $provider = ai_provider();

    if ($provider === 'ollama') {
        $model = ai_model_ollama();

        // Ollama needs tool-call arguments as a JSON object ({}), not an empty list ([]).
        for ($i = 0; $i < count($messages); $i++) {
            if (!empty($messages[$i]['tool_calls'])) {
                for ($j = 0; $j < count($messages[$i]['tool_calls']); $j++) {
                    $args = $messages[$i]['tool_calls'][$j]['function']['arguments'] ?? null;
                    if ($args === [] || $args === null) {
                        $messages[$i]['tool_calls'][$j]['function']['arguments'] = new stdClass();
                    }
                }
            }
        }

        $payload = [
            'model'    => $model,
            'messages' => $messages,
            'stream'   => false,
            'options'  => ['temperature' => 0],
        ];
        if ($tools) {
            $payload['tools'] = $tools;
        }
        return ai_post($payload, 120);
    }

    if ($tools) {
        throw new RuntimeException('AI tool calling is not implemented for provider ' . $provider . '.');
    }

    if ($provider === 'gemini') {
        return ['role' => 'assistant', 'content' => ai_gemini_generate($messages, false, 120)];
    }
    if ($provider === 'openai') {
        return ['role' => 'assistant', 'content' => ai_openai_chat($messages, false, 120)];
    }

    throw new RuntimeException('AI provider is not supported: ' . $provider);
}

// Ask the model for JSON only (used by Ask FinCon to read records out of text).
function ai_json(array $messages): array
{
    $provider = ai_provider();

    if ($provider === 'ollama') {
        $payload = [
            'model'    => ai_model_ollama(),
            'messages' => $messages,
            'stream'   => false,
            'format'   => 'json',
            'options'  => ['temperature' => 0, 'num_ctx' => 8192],
        ];
        $msg = ai_post($payload, 180);
        return ai_decode_json_text((string)($msg['content'] ?? ''));
    }

    if ($provider === 'gemini') {
        return ai_decode_json_text(ai_gemini_generate($messages, true, 180));
    }

    if ($provider === 'openai') {
        return ai_decode_json_text(ai_openai_chat($messages, true, 180));
    }

    throw new RuntimeException('AI provider is not supported: ' . $provider);
}
