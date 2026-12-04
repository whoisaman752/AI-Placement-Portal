<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';
require_once __DIR__ . '/../cv/cv_helpers.php';

// 1. Enforce Authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please login to perform ATS analysis.']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// Parse Input Data (POST or JSON body)
$raw_input = file_get_contents('php://input');
$json_input = json_decode($raw_input, true) ?? [];

$resume_id = (int)($_POST['resume_id'] ?? $json_input['resume_id'] ?? 0);
$jd_title  = trim($_POST['jd_title']  ?? $json_input['jd_title']  ?? 'Target Role');
$jd_text   = trim($_POST['jd_text']   ?? $json_input['jd_text']   ?? '');

if (empty($jd_text)) {
    echo json_encode(['success' => false, 'message' => 'Please provide a Target Job Description.']);
    exit();
}

if ($resume_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid or missing Resume ID. Please upload a resume first.']);
    exit();
}

// 2. Security Check: Verify user ownership of the resume
$stmt = $conn->prepare("SELECT id, file_name, file_path, extracted_text FROM resumes WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $resume_id, $user_id);
$stmt->execute();
$res_result = $stmt->get_result();

if ($res_result->num_rows === 0) {
    $stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Security Error: Selected resume not found or access denied.']);
    exit();
}

$resume = $res_result->fetch_assoc();
$stmt->close();

$extracted_text = trim($resume['extracted_text'] ?? '');

// Re-extract if text is low-quality or raw PDF syntax
if (cv_enhancer_is_garbage_text($extracted_text) && !empty($resume['file_path'])) {
    $abs_path = __DIR__ . '/../../' . ltrim($resume['file_path'], '/\\');
    $reextracted = cv_enhancer_reextract_text($abs_path, $resume['file_name']);
    if (!empty($reextracted)) {
        $extracted_text = $reextracted;
        $upd = $conn->prepare("UPDATE resumes SET extracted_text = ? WHERE id = ? AND user_id = ?");
        $upd->bind_param("sii", $extracted_text, $resume_id, $user_id);
        $upd->execute();
        $upd->close();
    }
}

if (empty($extracted_text)) {
    echo json_encode(['success' => false, 'message' => 'The uploaded resume contains no extractable text. Please upload a clear PDF or DOCX file.']);
    $conn->close();
    exit();
}

// 3. Save Job Description using Prepared Statement
$stmt = $conn->prepare("INSERT INTO job_descriptions (user_id, title, description) VALUES (?, ?, ?)");
$stmt->bind_param("iss", $user_id, $jd_title, $jd_text);
$stmt->execute();
$jd_id = $stmt->insert_id;
$stmt->close();

// 4. Call Python AI Service for Analysis
$analysis    = null;
$engine_used = 'Python Flask AI Service';
$curl_error  = '';

cv_enhancer_ensure_ai_service_running();
$ch      = curl_init('http://127.0.0.1:5000/analyze');
$payload = json_encode([
    'resume_text' => $extracted_text,
    'jd_text'     => $jd_text,
    'title'       => $jd_title,
]);

curl_setopt($ch, CURLOPT_POST,          true);
curl_setopt($ch, CURLOPT_POSTFIELDS,    $payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER,    ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT,       20);

$response  = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
if (curl_errno($ch)) {
    $curl_error = curl_error($ch);
}
curl_close($ch);

if ($http_code === 200 && $response) {
    $analysis = json_decode($response, true);
}

// 5. Native PHP Fallback Scoring Engine if Python Service is unreachable
if (!$analysis || !isset($analysis['ats_score'])) {
    $engine_used = 'PHP Fallback Engine';
    $analysis    = perform_php_fallback_scoring($extracted_text, $jd_text);
    if (!empty($curl_error)) {
        $analysis['curl_error'] = $curl_error;
    }
}

// 6. Map result fields (supports both new 5-category and legacy flat lists)
$ats_score            = (float)($analysis['ats_score']            ?? 0.0);
$skill_match_score    = (float)($analysis['skill_match_score']    ?? 0.0);
$keyword_match_score  = (float)($analysis['keyword_match_score']  ?? 0.0);
$jd_similarity_score  = (float)($analysis['jd_similarity_score']  ?? 0.0);
$structure_score      = (float)($analysis['structure_score']      ?? 0.0);

// Five-category arrays (new Python engine)
$matched_technical_skills   = array_values($analysis['matched_technical_skills']   ?? []);
$missing_technical_skills   = array_values($analysis['missing_technical_skills']   ?? []);
$matched_important_phrases  = array_values($analysis['matched_important_phrases']  ?? []);
$missing_important_phrases  = array_values($analysis['missing_important_phrases']  ?? []);
$matched_soft_skills        = array_values($analysis['matched_soft_skills']        ?? []);
$missing_soft_skills        = array_values($analysis['missing_soft_skills']        ?? []);

// Legacy flat lists (also stored for DB compatibility)
$matched_skills_json   = json_encode(array_values($analysis['matched_skills']   ?? $matched_technical_skills));
$missing_skills_json   = json_encode(array_values($analysis['missing_skills']   ?? $missing_technical_skills));
$matched_keywords_json = json_encode(array_values($analysis['matched_keywords'] ?? []));
$missing_keywords_json = json_encode(array_values($analysis['missing_keywords'] ?? []));
$suggestions_json      = json_encode(array_values($analysis['suggestions']      ?? []));

// 7. Persist ATS Analysis into Database
$stmt = $conn->prepare("INSERT INTO ats_analysis
    (user_id, resume_id, jd_id, ats_score, skill_match_score, keyword_match_score, jd_similarity_score, structure_score, matched_skills, missing_skills, matched_keywords, missing_keywords, suggestions)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

$stmt->bind_param(
    "iiidddddsssss",
    $user_id,
    $resume_id,
    $jd_id,
    $ats_score,
    $skill_match_score,
    $keyword_match_score,
    $jd_similarity_score,
    $structure_score,
    $matched_skills_json,
    $missing_skills_json,
    $matched_keywords_json,
    $missing_keywords_json,
    $suggestions_json
);

if ($stmt->execute()) {
    $analysis_id = $stmt->insert_id;
    $stmt->close();
    $conn->close();

    echo json_encode([
        'success'              => true,
        'engine_used'          => $engine_used,
        'curl_error'           => $curl_error,
        'analysis_id'          => $analysis_id,
        'resume_id'            => $resume_id,
        'jd_id'                => $jd_id,
        // Scores
        'ats_score'            => $ats_score,
        'skill_match_score'    => $skill_match_score,
        'keyword_match_score'  => $keyword_match_score,
        'jd_similarity_score'  => $jd_similarity_score,
        'structure_score'      => $structure_score,
        // Five categories (for new frontend rendering)
        'matched_technical_skills'  => $matched_technical_skills,
        'missing_technical_skills'  => $missing_technical_skills,
        'matched_important_phrases' => $matched_important_phrases,
        'missing_important_phrases' => $missing_important_phrases,
        'matched_soft_skills'       => $matched_soft_skills,
        'missing_soft_skills'       => $missing_soft_skills,
        // Legacy (kept for backward compat)
        'matched_skills'       => json_decode($matched_skills_json,   true),
        'missing_skills'       => json_decode($missing_skills_json,   true),
        'matched_keywords'     => json_decode($matched_keywords_json, true),
        'missing_keywords'     => json_decode($missing_keywords_json, true),
        'suggestions'          => json_decode($suggestions_json,      true),
    ]);
} else {
    $error = $stmt->error;
    $stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Failed to save analysis: ' . $error]);
}


/**
 * Native PHP Fallback Scoring Engine
 *
 * Updated to match the Python engine:
 * - Uses the same skill database (subset)
 * - Uses prose stopwords to filter out generic JD language
 * - Weights: 50% skill, 15% keyword/phrase, 20% similarity, 10% structure, 5% experience
 */
function perform_php_fallback_scoring(string $resume_text, string $jd_text): array {

    // Canonical technical skills (lowercase keys → display name)
    $skills_db = [
        'python'             => 'Python',
        'javascript'         => 'JavaScript',
        'typescript'         => 'TypeScript',
        'java'               => 'Java',
        'c++'                => 'C++',
        'php'                => 'PHP',
        'html'               => 'HTML',
        'css'                => 'CSS',
        'sql'                => 'SQL',
        'react'              => 'React',
        'react.js'           => 'React',
        'angular'            => 'Angular',
        'vue.js'             => 'Vue.js',
        'next.js'            => 'Next.js',
        'node.js'            => 'Node.js',
        'express.js'         => 'Express.js',
        'express'            => 'Express.js',
        'django'             => 'Django',
        'flask'              => 'Flask',
        'fastapi'            => 'FastAPI',
        'spring boot'        => 'Spring Boot',
        'laravel'            => 'Laravel',
        'rest api'           => 'REST API',
        'restful api'        => 'REST API',
        'restful apis'       => 'REST API',
        'graphql'            => 'GraphQL',
        'mysql'              => 'MySQL',
        'postgresql'         => 'PostgreSQL',
        'postgres'           => 'PostgreSQL',
        'mongodb'            => 'MongoDB',
        'sqlite'             => 'SQLite',
        'redis'              => 'Redis',
        'aws'                => 'AWS',
        'azure'              => 'Azure',
        'gcp'                => 'GCP',
        'docker'             => 'Docker',
        'kubernetes'         => 'Kubernetes',
        'git'                => 'Git',
        'github'             => 'GitHub',
        'ci/cd'              => 'CI/CD',
        'machine learning'   => 'Machine Learning',
        'deep learning'      => 'Deep Learning',
        'tensorflow'         => 'TensorFlow',
        'pytorch'            => 'PyTorch',
        'scikit-learn'       => 'Scikit-learn',
        'opencv'             => 'OpenCV',
        'langchain'          => 'LangChain',
        'llama'              => 'LLaMA',
        'rag'                => 'RAG',
        'retrieval-augmented generation' => 'Retrieval-Augmented Generation',
        'tailwind css'       => 'Tailwind CSS',
        'tailwindcss'        => 'Tailwind CSS',
        'vercel'             => 'Vercel',
        'agile'              => 'Agile/Scrum',
        'scrum'              => 'Agile/Scrum',
        'linux'              => 'Linux',
        'data structures'    => 'Data Structures',
        'algorithms'         => 'Algorithms',
        'system design'      => 'System Design',
        'unit testing'       => 'Unit Testing',
        'jest'               => 'Jest',
        'pytest'             => 'Pytest',
    ];

    // Soft skills
    $soft_db = [
        'problem solving'    => 'Problem-Solving',
        'problem-solving'    => 'Problem-Solving',
        'communication'      => 'Communication',
        'leadership'         => 'Leadership',
        'teamwork'           => 'Teamwork',
        'collaboration'      => 'Collaboration',
        'critical thinking'  => 'Critical Thinking',
        'time management'    => 'Time Management',
        'adaptability'       => 'Adaptability',
        'project management' => 'Project Management',
    ];

    // Important phrases
    $phrase_db = [
        'full stack software engineer'    => 'Full Stack Software Engineer',
        'full stack developer'            => 'Full Stack Developer',
        'software engineer'               => 'Software Engineer',
        'restful apis'                    => 'RESTful APIs',
        'retrieval-augmented generation'  => 'Retrieval-Augmented Generation',
        'rag pipelines'                   => 'RAG Pipelines',
        'machine learning'                => 'Machine Learning',
        'ci/cd pipeline'                  => 'CI/CD Pipeline',
        'agile/scrum'                     => 'Agile/Scrum',
        'microservices architecture'      => 'Microservices Architecture',
        'server-side rendering'           => 'Server-Side Rendering',
        'natural language processing'     => 'Natural Language Processing',
        'computer vision'                 => 'Computer Vision',
        'object-oriented programming'     => 'Object-Oriented Programming',
        'api integration'                 => 'API Integration',
        'scalable web applications'       => 'Scalable Web Applications',
    ];

    // Generic prose stopwords – these must never appear as missing keywords
    $prose_stopwords = [
        'overview', 'responsibilities', 'qualifications', 'requirements',
        'description', 'summary', 'seeking', 'looking', 'hiring',
        'build', 'building', 'built', 'develop', 'developing', 'maintain',
        'maintaining', 'design', 'implement', 'manage', 'handle', 'work',
        'collaborate', 'ensure', 'provide', 'support', 'modern', 'latest',
        'good', 'great', 'strong', 'excellent', 'proficient', 'familiar',
        'knowledge', 'understanding', 'ability', 'server', 'client',
        'side', 'application', 'applications', 'service', 'services',
        'system', 'platform', 'product', 'feature', 'solution', 'tool',
        'environment', 'performance', 'quality', 'team', 'member', 'role',
        'position', 'opportunity', 'candidate', 'company', 'project',
        'task', 'join', 'ideal', 'required', 'preferred', 'years', 'level',
    ];

    $resume_lower = strtolower($resume_text);
    $jd_lower     = strtolower($jd_text);

    // Helper: match skill/phrase anywhere in text (word boundary aware)
    $match_in = function(string $needle, string $haystack): bool {
        $pattern = '/(?<![a-zA-Z0-9_#+])' . preg_quote($needle, '/') . '(?![a-zA-Z0-9_#+])/i';
        return (bool) preg_match($pattern, $haystack);
    };

    // Sort skills by length descending (longest-match-first)
    uksort($skills_db, fn($a, $b) => strlen($b) - strlen($a));
    uksort($phrase_db, fn($a, $b) => strlen($b) - strlen($a));

    // Extract technical skills
    $resume_tech = [];
    $jd_tech     = [];
    $seen_resume = [];
    $seen_jd     = [];

    foreach ($skills_db as $key => $display) {
        if (!in_array($display, $seen_resume) && $match_in($key, $resume_lower)) {
            $resume_tech[] = $display;
            $seen_resume[] = $display;
        }
        if (!in_array($display, $seen_jd) && $match_in($key, $jd_lower)) {
            $jd_tech[] = $display;
            $seen_jd[] = $display;
        }
    }

    $matched_tech = array_values(array_intersect($resume_tech, $jd_tech));
    $missing_tech = array_values(array_diff($jd_tech, $resume_tech));

    $jd_skill_count   = count($jd_tech);
    $skill_match_score = $jd_skill_count > 0
        ? round((count($matched_tech) / $jd_skill_count) * 100, 2)
        : 50.0;

    // Extract important phrases
    $resume_phrases = [];
    $jd_phrases     = [];

    foreach ($phrase_db as $key => $display) {
        if (!in_array($display, $resume_phrases) && $match_in($key, $resume_lower)) {
            $resume_phrases[] = $display;
        }
        if (!in_array($display, $jd_phrases) && $match_in($key, $jd_lower)) {
            $jd_phrases[] = $display;
        }
    }

    $matched_phrases = array_values(array_intersect($resume_phrases, $jd_phrases));
    $missing_phrases = array_values(array_diff($jd_phrases, $resume_phrases));

    // Extract soft skills
    $resume_soft = [];
    $jd_soft     = [];

    foreach ($soft_db as $key => $display) {
        if (!in_array($display, $resume_soft) && $match_in($key, $resume_lower)) {
            $resume_soft[] = $display;
        }
        if (!in_array($display, $jd_soft) && $match_in($key, $jd_lower)) {
            $jd_soft[] = $display;
        }
    }

    $matched_soft = array_values(array_intersect($resume_soft, $jd_soft));
    $missing_soft = array_values(array_diff($jd_soft, $resume_soft));

    // Keyword/Phrase match score (15% weight) — only technical + phrase keywords
    $jd_kw_all      = array_unique(array_merge($jd_tech, $jd_phrases));
    $resume_kw_all  = array_unique(array_merge($resume_tech, $resume_phrases));
    $matched_kw     = array_values(array_intersect($jd_kw_all, $resume_kw_all));
    $missing_kw     = array_values(array_diff($jd_kw_all, $resume_kw_all));
    $kw_total       = count($jd_kw_all);
    $keyword_match_score = $kw_total > 0
        ? round((count($matched_kw) / $kw_total) * 100, 2)
        : 50.0;

    // Semantic / Word Overlap Similarity (Jaccard – prose stopwords excluded)
    $extract_content_words = function(string $text) use ($prose_stopwords): array {
        preg_match_all('/\b[a-z]{3,}\b/i', strtolower($text), $m);
        return array_unique(array_diff($m[0] ?? [], $prose_stopwords));
    };

    $res_unique  = $extract_content_words($resume_text);
    $jd_unique   = $extract_content_words($jd_text);
    $intersect   = count(array_intersect($res_unique, $jd_unique));
    $union       = count(array_unique(array_merge($res_unique, $jd_unique)));
    $jd_similarity_score = $union > 0 ? min(round(($intersect / $union) * 200, 2), 100.0) : 50.0;

    // Structure Score (10%)
    $structure_score = 60.0;
    if (preg_match('/\b(education|academic|degree)\b/i', $resume_lower)) $structure_score += 10.0;
    if (preg_match('/\b(experience|projects|work)\b/i',  $resume_lower)) $structure_score += 15.0;
    if (preg_match('/\b(skills|technical|technologies)\b/i', $resume_lower)) $structure_score += 15.0;
    $structure_score = min($structure_score, 100.0);

    // Experience Score (5%)
    $experience_score = 50.0;
    if (preg_match_all('/\b(\d+%\b|\$\d+|\d+\s*years?)\b/i', $resume_lower, $m)) {
        $experience_score += min(count($m[0]) * 10, 40);
    }

    // Weighted Score: 50% skill + 15% keyword + 20% similarity + 10% structure + 5% experience
    $ats_score = (
        ($skill_match_score   * 0.50) +
        ($keyword_match_score * 0.15) +
        ($jd_similarity_score * 0.20) +
        ($structure_score     * 0.10) +
        ($experience_score    * 0.05)
    );
    $ats_score = round(min(max($ats_score, 0.0), 100.0), 2);

    $suggestions = [];
    if (!empty($missing_tech)) {
        $suggestions[] = "Add missing technical skills required by the JD: " . implode(', ', array_slice($missing_tech, 0, 4)) . ".";
    }
    if (!empty($missing_phrases)) {
        $suggestions[] = "Incorporate domain phrases: " . implode(', ', array_slice($missing_phrases, 0, 3)) . ".";
    }
    if (!empty($missing_soft)) {
        $suggestions[] = "Highlight soft skills: " . implode(', ', array_slice($missing_soft, 0, 3)) . ".";
    }
    if ($structure_score < 80) {
        $suggestions[] = "Ensure your resume clearly highlights Education, Technical Skills, and Projects sections.";
    }
    $suggestions[] = "Quantify your project outcomes with measurable metrics (e.g., 'Improved load speed by 25%').";

    return [
        'ats_score'                  => $ats_score,
        'skill_match_score'          => $skill_match_score,
        'keyword_match_score'        => $keyword_match_score,
        'jd_similarity_score'        => $jd_similarity_score,
        'structure_score'            => $structure_score,
        'experience_score'           => $experience_score,
        // Five categories
        'matched_technical_skills'   => $matched_tech,
        'missing_technical_skills'   => $missing_tech,
        'matched_important_phrases'  => $matched_phrases,
        'missing_important_phrases'  => $missing_phrases,
        'matched_soft_skills'        => $matched_soft,
        'missing_soft_skills'        => $missing_soft,
        // Legacy
        'matched_skills'             => array_values(array_unique(array_merge($matched_tech, $matched_phrases))),
        'missing_skills'             => $missing_tech,
        'matched_keywords'           => $matched_kw,
        'missing_keywords'           => $missing_kw,
        'suggestions'                => $suggestions,
    ];
}
?>
