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

function cv_enhancer_find_python() {
    if ($py = getenv('PYTHON_PATH')) {
        if (file_exists($py)) return $py;
    }

    if (strncasecmp(PHP_OS, 'WIN', 3) === 0) {
        $user_profile = getenv('USERPROFILE') ?: 'C:\Users\Hp';
        $candidates = [
            $user_profile . '\AppData\Local\Programs\Python\Python312\python.exe',
            $user_profile . '\AppData\Local\Programs\Python\Python311\python.exe',
            $user_profile . '\AppData\Local\Programs\Python\Python310\python.exe',
            'C:\Python312\python.exe',
            'C:\Python311\python.exe',
            'C:\Python310\python.exe',
        ];
        foreach ($candidates as $cand) {
            if (file_exists($cand)) return $cand;
        }

        $where = trim((string)@shell_exec('where python.exe 2>nul'));
        if ($where) {
            $lines = explode("\n", str_replace("\r", "", $where));
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line && file_exists($line) && !str_contains(strtolower($line), 'windowsapps')) {
                    return $line;
                }
            }
        }
        return 'python';
    }

    $candidates = ['/usr/bin/python3', '/usr/local/bin/python3', 'python3', 'python'];
    foreach ($candidates as $cand) {
        if (file_exists($cand)) return $cand;
    }
    return 'python3';
}

function cv_enhancer_is_service_alive($url = 'http://127.0.0.1:5000/health') {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 1,
        CURLOPT_CONNECTTIMEOUT => 1,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200);
}

function cv_enhancer_ensure_ai_service_running() {
    if (cv_enhancer_is_service_alive()) {
        return true;
    }

    $ai_script = realpath(__DIR__ . '/../../ai-service/app.py');
    if (!$ai_script || !file_exists($ai_script)) {
        return false;
    }

    $log_dir = dirname($ai_script) . '/../logs';
    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0755, true);
    }
    $log_path = $log_dir . '/ai_service.log';

    $python = cv_enhancer_find_python();

    if (strncasecmp(PHP_OS, 'WIN', 3) === 0) {
        $cmd = "start \"\" /B \"" . $python . "\" \"" . $ai_script . "\" > \"" . $log_path . "\" 2>&1";
        pclose(popen("cmd.exe /c " . $cmd, "r"));
    } else {
        $cmd = "nohup \"" . $python . "\" \"" . $ai_script . "\" > \"" . $log_path . "\" 2>&1 &";
        exec($cmd);
    }

    for ($i = 0; $i < 10; $i++) {
        usleep(500000);
        if (cv_enhancer_is_service_alive()) {
            return true;
        }
    }

    return cv_enhancer_is_service_alive();
}

function cv_enhancer_reextract_text($abs_path, $file_name) {
    if (!is_file($abs_path)) {
        return '';
    }

    cv_enhancer_ensure_ai_service_running();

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
    cv_enhancer_ensure_ai_service_running();
    $base = getenv('AI_SERVICE_URL') ?: 'http://127.0.0.1:5000';
    return rtrim($base, '/') . $path;
}
