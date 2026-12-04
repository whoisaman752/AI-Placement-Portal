<?php
/**
 * backend/assessment/log_proctoring_event.php
 * Phase 6 — Stage 6.2
 *
 * Secure API endpoint for recording proctoring events.
 *
 * Security guarantees:
 *   - user_id is taken exclusively from $_SESSION (never trusted from client)
 *   - session_id ownership is verified against logged-in user
 *   - session must be in_progress
 *   - event_type must be in the server-side safelist
 *   - event_detail is validated: JSON-only, size-limited, sanitised
 *   - occurred_at is set by DB CURRENT_TIMESTAMP — client timestamp is ignored
 *   - All queries use parameterised statements
 *   - No internal stack traces or config paths exposed in responses
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// ── 1. Authentication ─────────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// ── 2. Read raw body ──────────────────────────────────────────────────────
$raw = file_get_contents('php://input');

if (empty($raw)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Empty request body']);
    exit();
}

// ── 3. Enforce raw body size (hard limit: 8 KB) ───────────────────────────
if (strlen($raw) > 8192) {
    http_response_code(413);
    echo json_encode(['success' => false, 'message' => 'Request body too large']);
    exit();
}

// ── 4. Decode outer JSON ──────────────────────────────────────────────────
$data = json_decode($raw, true);

if ($data === null || !is_array($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
    exit();
}

// ── 5. Extract and validate required fields ───────────────────────────────
$session_id = isset($data['session_id']) ? (int)$data['session_id'] : 0;
$event_type = isset($data['event_type']) ? trim((string)$data['event_type']) : '';

if ($session_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid session_id']);
    exit();
}

if (empty($event_type)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing event_type']);
    exit();
}

// ── 6. Event type safelist ────────────────────────────────────────────────
// Stage 6.1 / 6.2 lifecycle + monitoring events
// Stage 6.3 readiness events added
// Stage 6.4 enforcement & recovery events added
// Stage 6.5 browser restriction events added
// Stage 6.6.3 media and device monitoring events added
$valid_events = [
    // Lifecycle / monitoring (Stage 6.1 / 6.2)
    'PROCTORING_STARTED',
    'TAB_SWITCH',
    'WINDOW_HIDDEN',
    'FULLSCREEN_ENTER',
    'FULLSCREEN_EXIT',
    'PROCTORING_STOPPED',
    'PROCTORING_ERROR',
    // Readiness (Stage 6.3)
    'PROCTORING_READY',
    'PROCTORING_NOT_READY',
    'FULLSCREEN_READY',
    'FULLSCREEN_FAILED',
    // Enforcement & Recovery (Stage 6.4)
    'FOCUS_LOST',
    'FOCUS_RESTORED',
    'FULLSCREEN_LOST',
    'FULLSCREEN_RESTORED',
    'FULLSCREEN_ENFORCEMENT',
    // Browser Restriction (Stage 6.5)
    'BROWSER_RESTRICTION',
    // Media & Device Monitoring (Stage 6.6.3)
    'WEBCAM_STARTED',
    'WEBCAM_STOPPED',
    'WEBCAM_DENIED',
    'WEBCAM_ERROR',
    'SCREEN_SHARE_STARTED',
    'SCREEN_SHARE_STOPPED',
    'SCREEN_SHARE_DENIED',
    'SCREEN_SHARE_ERROR'
];

if (!in_array($event_type, $valid_events, true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid event type']);
    exit();
}

// ── 7. Validate and normalise event_detail ────────────────────────────────
//
//   Stage 6.2 enforces that event_detail is either:
//     (a) a valid JSON-encoded object string sent by proctoring.js, or
//     (b) absent / null  → stored as NULL
//   Plain arbitrary strings are rejected in favour of structured data.
//
//   Stage 6.6.3 enforces strict privacy:
//     - Prohibits raw media blobs, base64 images/videos, audio streams, credentials
//
//   Max stored length: 2 000 characters (TEXT column, but we enforce a safe limit).
//
define('MAX_DETAIL_BYTES', 2000);

$event_detail = null;   // default: NULL stored in DB

if (isset($data['event_detail']) && $data['event_detail'] !== '' && $data['event_detail'] !== null) {

    $raw_detail = $data['event_detail'];

    // Must be a string
    if (!is_string($raw_detail)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'event_detail must be a JSON string']);
        exit();
    }

    // Size limit on the raw string
    if (strlen($raw_detail) > MAX_DETAIL_BYTES) {
        http_response_code(413);
        echo json_encode(['success' => false, 'message' => 'event_detail exceeds maximum length']);
        exit();
    }

    // Privacy & security check: reject raw media payloads or sensitive credentials
    $prohibited_patterns = [
        'data:image/',
        'data:video/',
        'data:audio/',
        'base64,',
        '"password"',
        '"token"',
        '"secret"',
        '"credential"'
    ];
    foreach ($prohibited_patterns as $pattern) {
        if (stripos($raw_detail, $pattern) !== false) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'event_detail contains prohibited sensitive or binary data']);
            exit();
        }
    }

    // Attempt to decode — we expect the client to send a JSON-encoded object string
    $decoded_detail = json_decode($raw_detail, true);

    if ($decoded_detail === null) {
        // Client sent something that is not valid JSON.
        // Normalise to a safe error marker rather than silently storing garbage.
        $event_detail = json_encode(['error' => 'detail_not_valid_json']);
    } elseif (!is_array($decoded_detail)) {
        // JSON was valid but not an object/array (e.g. plain string "foo" or number).
        // Wrap it safely.
        $event_detail = json_encode(['raw' => $decoded_detail]);
    } else {
        // Valid JSON object — store it as-is (already length-checked above)
        $event_detail = $raw_detail;
    }
}

// ── 8. Database: connect and verify session ownership ─────────────────────
require_once __DIR__ . '/../config.php';

$stmt = $conn->prepare(
    "SELECT id FROM test_sessions
     WHERE  id = ? AND user_id = ? AND status = 'in_progress'"
);
$stmt->bind_param('ii', $session_id, $user_id);
$stmt->execute();
$valid_session = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$valid_session) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid or expired session']);
    $conn->close();
    exit();
}

// ── 8b. Deduplication & throttling check (Stage 6.6.3) ───────────────────
// Prevent duplicate or excessively frequent consecutive events of the identical type
// within a 2-second cooldown window, while preserving legitimate state transitions.
$cooldown_seconds = 2;
$stmt_dup = $conn->prepare(
    "SELECT id, event_type, occurred_at FROM proctoring_events
     WHERE session_id = ?
     ORDER BY id DESC LIMIT 1"
);
$stmt_dup->bind_param('i', $session_id);
$stmt_dup->execute();
$recent = $stmt_dup->get_result()->fetch_assoc();
$stmt_dup->close();

if ($recent && $recent['event_type'] === $event_type && !empty($recent['occurred_at'])) {
    $recent_ts = strtotime($recent['occurred_at']);
    if ($recent_ts !== false && (time() - $recent_ts) < $cooldown_seconds) {
        $conn->close();
        echo json_encode([
            'success'      => true,
            'event_id'     => (int)$recent['id'],
            'deduplicated' => true
        ]);
        exit();
    }
}

// ── 9. Insert — occurred_at set by DB CURRENT_TIMESTAMP (authoritative) ──
$stmt = $conn->prepare(
    "INSERT INTO proctoring_events (session_id, user_id, event_type, event_detail)
     VALUES (?, ?, ?, ?)"
);
$stmt->bind_param('iiss', $session_id, $user_id, $event_type, $event_detail);
$success = $stmt->execute();
$insert_id = $success ? (int)$conn->insert_id : null;
$stmt->close();
$conn->close();

// ── 10. Response ──────────────────────────────────────────────────────────
if ($success) {
    echo json_encode(['success' => true, 'event_id' => $insert_id]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to record event']);
}
