<?php
/**
 * Migration 003 — Phase 5 Stage 5.3
 * Seeds demo tests and questions using prepared statements.
 * Safe to re-run: uses INSERT IGNORE for tests, NOT EXISTS for questions.
 */

require __DIR__ . '/../backend/config.php';

$errors  = [];
$inserts = 0;

// ── Helper ──────────────────────────────────────────────────────────────
function run(mysqli $db, string $sql, string $types = '', array $params = []): bool {
    if ($types === '') {
        $ok = $db->query($sql);
        if ($ok === false) { throw new RuntimeException($db->error . " | SQL: " . substr($sql, 0, 120)); }
        return true;
    }
    $stmt = $db->prepare($sql);
    if (!$stmt) { throw new RuntimeException($db->error . " | SQL: " . substr($sql, 0, 120)); }
    $stmt->bind_param($types, ...$params);
    $ok = $stmt->execute();
    if (!$ok) { $err = $stmt->error; $stmt->close(); throw new RuntimeException($err); }
    $stmt->close();
    return true;
}

function get_category_id(mysqli $db, string $name): int {
    $stmt = $db->prepare("SELECT id FROM test_categories WHERE name = ?");
    $stmt->bind_param('s', $name);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$r) { throw new RuntimeException("Category '$name' not found."); }
    return (int)$r['id'];
}

function get_test_id(mysqli $db, string $title): int {
    $stmt = $db->prepare("SELECT id FROM tests WHERE title = ?");
    $stmt->bind_param('s', $title);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$r) { throw new RuntimeException("Test '$title' not found."); }
    return (int)$r['id'];
}

function test_has_questions(mysqli $db, int $test_id): bool {
    $stmt = $db->prepare("SELECT COUNT(*) AS c FROM questions WHERE test_id = ?");
    $stmt->bind_param('i', $test_id);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)$r['c'] > 0;
}

function insert_question(mysqli $db, int $test_id, string $q, string $a, string $b, string $c, string $d,
                          string $correct, string $expl, string $diff): void {
    global $inserts;
    $sql = "INSERT INTO questions (test_id, question_text, option_a, option_b, option_c, option_d,
                                   correct_option, explanation, difficulty)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
    run($db, $sql, 'issssssss', [$test_id, $q, $a, $b, $c, $d, $correct, $expl, $diff]);
    $inserts++;
}

try {
    // ── 0. Ensure categories exist ─────────────────────────────────────
    echo "Ensuring categories exist...\n";
    run($conn, "INSERT IGNORE INTO test_categories (name, description) VALUES
        ('Aptitude',  'Quantitative aptitude, logical reasoning, and verbal ability tests for placement preparation.'),
        ('Technical', 'Domain-specific technical assessments covering programming, data structures, algorithms, and CS fundamentals.'),
        ('Mixed',     'Combined aptitude and technical tests simulating real campus placement assessment rounds.')");

    $cat_apt  = get_category_id($conn, 'Aptitude');
    $cat_tech = get_category_id($conn, 'Technical');
    $cat_mix  = get_category_id($conn, 'Mixed');
    echo "Category IDs: Aptitude=$cat_apt, Technical=$cat_tech, Mixed=$cat_mix\n";

    // ── 1. Insert demo tests (INSERT IGNORE prevents duplicates) ────────
    echo "\nInserting demo tests...\n";
    $sql_test = "INSERT IGNORE INTO tests
                    (category_id, title, description, duration_minutes, total_questions, pass_mark, is_active, created_by_admin_id)
                 VALUES (?, ?, ?, ?, ?, ?, 1, NULL)";

    run($conn, $sql_test, 'issidi', [
        $cat_apt,
        'Quantitative Aptitude Basics',
        'Short placement-oriented quantitative aptitude assessment covering percentages, ratios, averages, and basic arithmetic.',
        5, 5, 60.00
    ]);

    run($conn, $sql_test, 'issidi', [
        $cat_tech,
        'Core Technical Fundamentals',
        'Short technical assessment covering programming, data structures, databases, operating systems, and basic computer science concepts.',
        5, 5, 60.00
    ]);

    run($conn, $sql_test, 'issidi', [
        $cat_mix,
        'Mixed Placement Mini Assessment',
        'A short mixed placement assessment combining quantitative aptitude and core technical fundamentals.',
        10, 10, 60.00
    ]);

    // ── 2. Aptitude Questions ────────────────────────────────────────────
    $tid_apt = get_test_id($conn, 'Quantitative Aptitude Basics');
    if (!test_has_questions($conn, $tid_apt)) {
        echo "\nInserting Aptitude questions for test_id=$tid_apt...\n";

        insert_question($conn, $tid_apt,
            'What is 15% of 240?',
            '30', '36', '24', '48', 'b',
            '15% of 240 = (15/100) x 240 = 0.15 x 240 = 36.',
            'easy'
        );
        insert_question($conn, $tid_apt,
            'The ratio of boys to girls in a class is 3:2. If there are 30 boys, how many girls are there?',
            '12', '18', '20', '25', 'c',
            'If 3 parts = 30 boys, then 1 part = 10. Girls = 2 parts = 2 x 10 = 20.',
            'easy'
        );
        insert_question($conn, $tid_apt,
            'The average of five numbers is 28. If one number is excluded, the average drops to 25. What is the excluded number?',
            '35', '38', '40', '43', 'c',
            'Total of 5 numbers = 5 x 28 = 140. Total of remaining 4 = 4 x 25 = 100. Excluded = 140 - 100 = 40.',
            'medium'
        );
        insert_question($conn, $tid_apt,
            'A shopkeeper buys an article for Rs.500 and sells it for Rs.625. What is the profit percentage?',
            '20%', '25%', '15%', '30%', 'b',
            'Profit = 625 - 500 = 125. Profit% = (125/500) x 100 = 25%.',
            'medium'
        );
        insert_question($conn, $tid_apt,
            'A can complete a piece of work in 10 days and B can complete it in 15 days. How many days will they take working together?',
            '5 days', '6 days', '8 days', '12 days', 'b',
            'A rate = 1/10, B rate = 1/15. Combined = 1/10 + 1/15 = 3/30 + 2/30 = 5/30 = 1/6. Time = 6 days.',
            'medium'
        );
        echo "  Aptitude questions inserted: 5\n";
    } else {
        echo "  Aptitude questions already exist — skipping.\n";
    }

    // ── 3. Technical Questions ───────────────────────────────────────────
    $tid_tech = get_test_id($conn, 'Core Technical Fundamentals');
    if (!test_has_questions($conn, $tid_tech)) {
        echo "\nInserting Technical questions for test_id=$tid_tech...\n";

        insert_question($conn, $tid_tech,
            'What is the time complexity of binary search on a sorted array of n elements?',
            'O(n)', 'O(log n)', 'O(n log n)', 'O(1)', 'b',
            'Binary search halves the search space at each step, giving a time complexity of O(log n).',
            'easy'
        );
        insert_question($conn, $tid_tech,
            'Which of the following is NOT a principle of Object-Oriented Programming (OOP)?',
            'Encapsulation', 'Polymorphism', 'Compilation', 'Inheritance', 'c',
            'The four core OOP principles are Encapsulation, Abstraction, Inheritance, and Polymorphism. Compilation is a build process, not an OOP principle.',
            'easy'
        );
        insert_question($conn, $tid_tech,
            'Which SQL clause is used to filter groups after aggregation?',
            'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'c',
            'WHERE filters individual rows before grouping. HAVING filters groups after the GROUP BY clause has been applied.',
            'medium'
        );
        insert_question($conn, $tid_tech,
            'In an operating system, what is a deadlock?',
            'A process consuming 100% CPU',
            'A situation where two or more processes wait indefinitely for resources held by each other',
            'A process being terminated by the OS',
            'A memory leak in a running process',
            'b',
            'Deadlock occurs when a set of processes each wait for a resource held by another, causing all to block indefinitely.',
            'medium'
        );
        insert_question($conn, $tid_tech,
            'What does DNS stand for and what is its primary function?',
            'Data Network Service — routes network packets',
            'Dynamic Node Switching — balances server load',
            'Domain Name System — translates domain names to IP addresses',
            'Distributed Node Security — encrypts web traffic',
            'c',
            'DNS (Domain Name System) translates human-readable domain names (e.g. google.com) into IP addresses that computers use to locate servers.',
            'easy'
        );
        echo "  Technical questions inserted: 5\n";
    } else {
        echo "  Technical questions already exist — skipping.\n";
    }

    // ── 4. Mixed Questions ───────────────────────────────────────────────
    $tid_mix = get_test_id($conn, 'Mixed Placement Mini Assessment');
    if (!test_has_questions($conn, $tid_mix)) {
        echo "\nInserting Mixed questions for test_id=$tid_mix...\n";

        // 5 Aptitude
        insert_question($conn, $tid_mix,
            'If the price of a commodity rises by 25%, by what percentage must a consumer reduce consumption to keep expenditure unchanged?',
            '15%', '20%', '25%', '30%', 'b',
            'Let original price = P, consumption = C. New price = 1.25P. Same expenditure: new consumption = C/1.25 = 0.8C. Reduction = 20%.',
            'medium'
        );
        insert_question($conn, $tid_mix,
            'Two numbers are in the ratio 4:7. If their sum is 132, what is the larger number?',
            '48', '77', '84', '88', 'c',
            '4 + 7 = 11 parts = 132. 1 part = 12. Larger number = 7 x 12 = 84.',
            'easy'
        );
        insert_question($conn, $tid_mix,
            'The average marks of 20 students is 72. Three more students with marks 68, 74, and 82 join. What is the new average?',
            '71.5', '72.0', '72.35', '73.0', 'c',
            'Total of 20 = 1440. New total = 1440 + 68 + 74 + 82 = 1664. New average = 1664 / 23 = 72.35.',
            'medium'
        );
        insert_question($conn, $tid_mix,
            'A train travels 360 km in 4 hours. What is its speed in metres per second?',
            '20 m/s', '25 m/s', '30 m/s', '36 m/s', 'b',
            'Speed = 360/4 = 90 km/h. Convert: 90 x (1000/3600) = 90 x 5/18 = 25 m/s.',
            'medium'
        );
        insert_question($conn, $tid_mix,
            'If 8 men complete a task in 12 days working 6 hours/day, how many days will 6 men take working 8 hours/day?',
            '10 days', '12 days', '14 days', '16 days', 'b',
            'Total man-hours = 8 x 12 x 6 = 576. Days for 6 men at 8 h/day = 576 / (6 x 8) = 12 days.',
            'medium'
        );

        // 5 Technical
        insert_question($conn, $tid_mix,
            'What is the worst-case time complexity of inserting an element into a hash table?',
            'O(1)', 'O(log n)', 'O(n)', 'O(n squared)', 'c',
            'In the worst case (all keys hash to the same bucket), lookup becomes a linear chain scan — O(n). Average case is O(1).',
            'medium'
        );
        insert_question($conn, $tid_mix,
            'Which keyword in Java prevents a method from being overridden in a subclass?',
            'static', 'private', 'final', 'abstract', 'c',
            'The final keyword in Java prevents a method from being overridden by subclasses. A final class cannot be extended at all.',
            'easy'
        );
        insert_question($conn, $tid_mix,
            'In SQL, what does COUNT(*) return when used with a WHERE clause?',
            'The total rows in the table',
            'The number of rows matching the WHERE condition',
            'The number of non-NULL values in the first column',
            'A syntax error',
            'b',
            'COUNT(*) counts ALL rows matching the WHERE condition, including rows with NULL values in any column.',
            'easy'
        );
        insert_question($conn, $tid_mix,
            'What is virtual memory in an operating system?',
            'Extra physical RAM installed on the motherboard',
            'A technique that uses disk space to extend apparent available RAM',
            'Memory reserved for the OS kernel only',
            'A CPU cache layer between registers and RAM',
            'b',
            'Virtual memory uses disk space (page/swap file) to simulate additional RAM, letting processes use more memory than physically available.',
            'medium'
        );
        insert_question($conn, $tid_mix,
            'Which HTTP method is typically used to UPDATE an existing resource in a RESTful API?',
            'GET', 'POST', 'PUT', 'DELETE', 'c',
            'REST conventions: GET retrieves, POST creates, PUT updates/replaces an entire resource, DELETE removes. PATCH is used for partial updates.',
            'easy'
        );
        echo "  Mixed questions inserted: 10\n";
    } else {
        echo "  Mixed questions already exist — skipping.\n";
    }

    echo "\n=== Migration 003 complete. Total inserts: $inserts ===\n";

} catch (RuntimeException $e) {
    echo "\n[ERROR] " . $e->getMessage() . "\n";
    exit(1);
}

$conn->close();
