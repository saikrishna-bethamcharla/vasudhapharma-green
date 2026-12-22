<?php
/**
 * Vasudha Pharma Chem Limited — Real-Time Application Tracking API
 * Securely looks up application reference ID and returns current hiring pipeline step.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

// 0. Atomic IP Rate Limiting: Max 25 lookups per minute
$rawIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$clientIp = filter_var($rawIp, FILTER_VALIDATE_IP) ? $rawIp : '0.0.0.0';
$rateDir = __DIR__ . '/staff/data';
if (!is_dir($rateDir)) {
    @mkdir($rateDir, 0755, true);
}
$rateFile = $rateDir . '/track_rate_limit.json';
$rateLimited = false;
$fpRate = @fopen($rateFile, 'c+');
if ($fpRate) {
    flock($fpRate, LOCK_EX);
    $rawRate = stream_get_contents($fpRate);
    $rateData = $rawRate ? json_decode($rawRate, true) : [];
    if (!is_array($rateData)) $rateData = [];
    $now = time();
    foreach ($rateData as $k => $v) {
        if (($now - ($v['start'] ?? 0)) > 120) unset($rateData[$k]);
    }
    if (!isset($rateData[$clientIp])) {
        $rateData[$clientIp] = ['count' => 1, 'start' => $now];
    } else {
        if (($now - $rateData[$clientIp]['start']) < 60) {
            $rateData[$clientIp]['count']++;
            if ($rateData[$clientIp]['count'] > 25) {
                $rateLimited = true;
            }
        } else {
            $rateData[$clientIp] = ['count' => 1, 'start' => $now];
        }
    }
    ftruncate($fpRate, 0);
    rewind($fpRate);
    fwrite($fpRate, json_encode($rateData, JSON_UNESCAPED_SLASHES));
    fflush($fpRate);
    flock($fpRate, LOCK_UN);
    fclose($fpRate);
}
if ($rateLimited) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many tracking lookups. Please wait a minute before trying again.']);
    exit;
}

function mask_candidate_name($fullName) {
    $parts = preg_split('/\s+/', trim($fullName));
    if (empty($parts[0])) return 'Candidate';
    if (count($parts) === 1) {
        return mb_substr($parts[0], 0, 1) . str_repeat('*', max(1, mb_strlen($parts[0]) - 1));
    }
    return $parts[0] . ' ' . mb_substr($parts[count($parts) - 1], 0, 1) . '.';
}

$queryId = strtoupper(trim($_GET['id'] ?? ''));
if (!$queryId || !preg_match('/^[A-Z0-9\-]{4,30}$/i', $queryId)) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'found' => false,
        'error' => 'Valid Application Reference ID is required.'
    ]);
    exit;
}

// 1. Check live server database first
$dataFile = __DIR__ . '/staff/data/applications.json';
if (file_exists($dataFile)) {
    $apps = json_decode(file_get_contents($dataFile), true);
    if (is_array($apps)) {
        foreach ($apps as $app) {
            if (isset($app['id']) && strtoupper($app['id']) === $queryId) {
                // Public-safe sanitized response
                $step = intval($app['currentStep'] ?? 1);
                $isArchived = !empty($app['archived']) || $step === -1;

                echo json_encode([
                    'ok'          => true,
                    'found'       => true,
                    'source'      => 'live',
                    'id'          => $app['id'],
                    'name'        => mask_candidate_name($app['name'] ?? 'Candidate'),
                    'role'        => $app['job_title'] ?? 'Pharmaceutical Candidate',
                    'location'    => !empty($app['preferred_plant']) ? ('Plant: ' . ucfirst($app['preferred_plant'])) : ($app['location'] ?? 'Vasudha Pharma Plant'),
                    'appliedDate' => $app['date'] ?? date('d M Y'),
                    'currentStep' => $isArchived ? 1 : $step,
                    'statusLabel' => $app['statusLabel'] ?? 'Profile Screening',
                    'statusClass' => $isArchived ? 'rejected' : ($app['statusClass'] ?? 'in-progress'),
                    'reviewerNote'=> $app['reviewerNote'] ?? 'Application received and registered with Vasudha Talent Acquisition.',
                    'archived'    => $isArchived,
                    'updatedAt'   => !empty($app['updated_at']) ? date('d M Y', strtotime($app['updated_at'])) : null
                ]);
                exit;
            }
        }
    }
}

// 1b. Check Talent Community Network database
$talentFile = __DIR__ . '/staff/data/talent_pool.json';
if (file_exists($talentFile)) {
    $members = json_decode(file_get_contents($talentFile), true);
    if (is_array($members)) {
        foreach ($members as $m) {
            if (isset($m['id']) && strtoupper($m['id']) === $queryId) {
                $status = $m['status'] ?? 'Active in Pool';
                echo json_encode([
                    'ok'          => true,
                    'found'       => true,
                    'source'      => 'talent_network',
                    'id'          => $m['id'],
                    'name'        => mask_candidate_name($m['name'] ?? 'Candidate'),
                    'role'        => 'Talent Network: ' . ($m['domain'] ?? 'Pharmaceutical Professional'),
                    'location'    => 'Preferred Location: ' . ($m['location'] ?? 'All Vasudha Units'),
                    'appliedDate' => $m['date'] ?? date('d M Y'),
                    'currentStep' => ($status === 'Contacted' || $status === 'Interviewing') ? 3 : 2,
                    'statusLabel' => 'Talent Network Member (' . $status . ')',
                    'statusClass' => 'in-progress',
                    'reviewerNote'=> 'Candidate is an active registered member of the Vasudha Talent Network. Matched for priority alerts in ' . ($m['domain'] ?? 'Technical Areas') . ' (' . ($m['exp'] ?? 'Experienced') . '). Current HR Pool Status: ' . $status . '.',
                    'archived'    => false,
                    'updatedAt'   => $m['date'] ?? null
                ]);
                exit;
            }
        }
    }
}

// 2. Demo fallback samples (for prospective visitors & UI preview chips)
$mockSamples = [
    'VP-2026-GET' => [
        'id'          => 'VP-2026-GET',
        'name'        => 'Aarav Sharma',
        'role'        => 'Graduate Executive Trainee (GET) — Synthesis & Scale-Up',
        'location'    => 'Unit-2, Visakhapatnam',
        'appliedDate' => '18 September, 2026',
        'currentStep' => 3,
        'statusLabel' => 'Panel Interview Scheduled',
        'statusClass' => 'in-progress',
        'reviewerNote'=> 'Technical assessment passed with commendation (Score: 92%). Panel interview scheduled with Senior Technical Committee & HR on October 14, 2026.'
    ],
    'VP-2026-QA' => [
        'id'          => 'VP-2026-QA',
        'name'        => 'Priyanka Rao',
        'role'        => 'Assistant Manager — Quality Assurance (Analytical Reviews)',
        'location'    => 'Unit-5, Atchutapuram, Vizag',
        'appliedDate' => '10 September, 2026',
        'currentStep' => 4,
        'statusLabel' => 'Formal Offer Issued',
        'statusClass' => 'passed',
        'reviewerNote'=> 'All technical and executive panel rounds cleared. Formal appointment letter dispatched to registered email. Induction scheduled at Unit-5.'
    ],
    'VP-2026-RND' => [
        'id'          => 'VP-2026-RND',
        'name'        => 'Dr. K. Srinivas',
        'role'        => 'Senior Research Scientist — Process Chemistry & Catalysis',
        'location'    => 'Vikasith R&D Center, Hyderabad',
        'appliedDate' => '21 September, 2026',
        'currentStep' => 2,
        'statusLabel' => 'Technical Evaluation In Progress',
        'statusClass' => 'in-progress',
        'reviewerNote'=> 'Application profile approved by Talent Acquisition. Non-infringing route scouting case study is currently under technical review by Principal Scientist.'
    ]
];

if (isset($mockSamples[$queryId])) {
    $sample = $mockSamples[$queryId];
    $sample['ok'] = true;
    $sample['found'] = true;
    $sample['source'] = 'demo';
    echo json_encode($sample);
    exit;
}

// 3. Not found
echo json_encode([
    'ok'    => false,
    'found' => false,
    'error' => "Application reference \"{$queryId}\" was not found in active records. Please check the reference code or reach out to our HR team via the Contact Us page."
]);
