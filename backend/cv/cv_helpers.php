<?php
/**
 * Shared helpers for CV Enhancer backend endpoints.
 */

function cv_enhancer_debug_log($location, $message, $data = [], $hypothesisId = 'general') {
    // #region agent log
    $log_path = __DIR__ . '/../../debug-2f46e0.log';
    $entry = json_encode([
        'sessionId' => '2f46e0',
        'runId' => 'pre-fix',
        'hypothesisId' => $hypothesisId,
        'location' => $location,
        'message' => $message,
        'data' => $data,
        'timestamp' => round(microtime(true) * 1000)
    ]);
    @file_put_contents($log_path, $entry . "\n", FILE_APPEND | LOCK_EX);
    // #endregion
}

function cv_enhancer_is_garbage_text($text) {
    $text = trim($text ?? '');
    if ($text === '' || strlen($text) < 40) {
        return true;
    }
    $sample = strtolower(substr($text, 0, 500));
    if (str_starts_with($sample, '%pdf') || str_starts_with($sample, 'pdf-')) {
        return true;
    }
    preg_match_all('/[a-zA-Z]{2,}/', $text, $matches);
    $readable = count($matches[0] ?? []);
    if ($readable < max(20, (int)(strlen($text) * 0.05))) {
        return true;
    }
    if (strlen($text) > 400) {
        $markers = ['experience', 'education', 'skills', 'project', 'summary', 'email', 'phone'];
        $found = false;
        $lower = strtolower($text);
        foreach ($markers as $m) {
            if (str_contains($lower, $m)) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            return true;
        }
    }
    return false;
}

function cv_enhancer_reextract_text($abs_path, $file_name) {
    if (!is_file($abs_path)) {
        return '';
    }

    $ch = curl_init('http://127.0.0.1:5000/extract');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'file_path' => str_replace('\\', '/', $abs_path)
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    cv_enhancer_debug_log('cv_helpers.php:reextract', 'Re-extract attempt', [
        'file_name' => $file_name,
        'http_code' => $http_code,
        'curl_error' => $curl_error ?: 'none',
        'response_len' => strlen($response ?: '')
    ], 'B');

    if ($http_code !== 200 || !$response) {
        return '';
    }

    $data = json_decode($response, true);
    return trim($data['extracted_text'] ?? '');
}

function cv_enhancer_ai_service_url($path) {
    $base = getenv('AI_SERVICE_URL') ?: 'http://127.0.0.1:5000';
    return rtrim($base, '/') . $path;
}
