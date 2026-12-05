<?php
declare(strict_types=1);

/**
 * Vasudha Pharma Chem Limited - Careers CV Application Handler
 * Securely receives and logs job applicant submissions with resume attachments,
 * stores them in staff/data/applications.json, and alerts HR Talent Acquisition.
 */

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/antispam.php';
// A real candidate sends one application, not a burst: 3 per 15 minutes.
$guard = vp_antispam_guard($_POST, 'apply', ['limit' => 3, 'window' => 900, 'daily' => 10]);
if (!$guard['ok']) {
    http_response_code($guard['status']);
    echo json_encode(['ok' => false, 'error' => $guard['error']]);
    exit;
}

$name       = str_replace(["\r", "\n"], '', trim($_POST['name'] ?? ($_POST['appFullName'] ?? '')));
$email      = filter_var(trim($_POST['email'] ?? ($_POST['appEmail'] ?? '')), FILTER_VALIDATE_EMAIL);
$phone      = str_replace(["\r", "\n"], '', trim($_POST['phone'] ?? ($_POST['appMobile'] ?? '')));
$job        = str_replace(["\r", "\n"], '', trim($_POST['job'] ?? ($_POST['appRole'] ?? 'Pharmaceutical Candidate')));
$jobId      = str_replace(["\r", "\n"], '', trim($_POST['jobid'] ?? ''));
if (!$jobId && preg_match('/\((VP-[A-Z0-9\-]+)\)/i', $job, $jm)) {
    $jobId = strtoupper($jm[1]);
} elseif (!$jobId && preg_match('/^(VP-[A-Z0-9\-]+)$/i', $job, $jm)) {
    $jobId = strtoupper($jm[1]);
}

$degree     = trim($_POST['degree'] ?? ($_POST['appHighestDegree'] ?? ''));
$experience = trim($_POST['experience'] ?? ($_POST['appExpTotal'] ?? ''));
$notice     = trim($_POST['notice'] ?? ($_POST['appNotice'] ?? ''));
$loc        = trim($_POST['loc'] ?? ($_POST['appCurLoc'] ?? ''));
$prefPlant  = trim($_POST['preferred_plant'] ?? ($_POST['appPreferredPlant'] ?? ''));
$note       = trim($_POST['note'] ?? ($_POST['appCoverSummary'] ?? ''));

$candSkills = [];
if (!empty($_POST['skills'])) {
    $candSkills = array_values(array_filter(array_map('trim', explode(',', $_POST['skills']))));
} elseif ($note && preg_match('/(?:Key Competencies Aligned|Technical Competencies|Skills)[^:]*:\s*[•\-\s]*([^\r\n]+)/i', $note, $sm)) {
    $candSkills = array_values(array_filter(array_map('trim', explode(',', $sm[1]))));
}

if (!$name || !$email) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Candidate name and valid email are required.']);
    exit;
}

$dataDir = __DIR__ . '/staff/data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0755, true);
}
$dataFile = $dataDir . '/applications.json';
$apps = [];
if (file_exists($dataFile)) {
    $existing = json_decode(file_get_contents($dataFile), true);
    if (is_array($existing)) $apps = $existing;
}

// Generate high-entropy reference ID (VP-2026-XXXXXX)
$existingIds = array_column($apps, 'id');
$genId = '';
for ($i = 0; $i < 50; $i++) {
    $cand = 'VP-2026-' . strtoupper(bin2hex(random_bytes(3)));
    if (!in_array($cand, $existingIds, true)) {
        $genId = $cand;
        break;
    }
}
if (!$genId) {
    $genId = 'VP-2026-' . strtoupper(bin2hex(random_bytes(4)));
}

// Handle CV / Resume file upload
$uploadedCvPath = null;
$uploadDir = __DIR__ . '/uploads/resumes';

if (!empty($_FILES['cv']) && $_FILES['cv']['error'] === UPLOAD_ERR_OK) {
    $fileTmp  = $_FILES['cv']['tmp_name'];
    $fileName = $_FILES['cv']['name'];
    $fileSize = $_FILES['cv']['size'];

    // 1. Size check: 8 MB max
    if ($fileSize > 8 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'File size exceeds 8MB limit. Please upload a smaller CV file.']);
        exit;
    }

    // 2. Extension check
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $allowedExts = ['pdf', 'doc', 'docx'];
    if (!in_array($ext, $allowedExts, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid file format. Only PDF, DOC, and DOCX are accepted.']);
        exit;
    }

    // 2b. Strict Binary Magic-Byte Verification
    $fh = @fopen($fileTmp, 'rb');
    $headerBytes = $fh ? (string)fread($fh, 8) : '';
    if ($fh) fclose($fh);

    $magicValid = false;
    if ($ext === 'pdf' && str_starts_with($headerBytes, "%PDF-")) {
        $magicValid = true;
    } elseif ($ext === 'doc' && str_starts_with($headerBytes, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
        $magicValid = true;
    } elseif ($ext === 'docx' && str_starts_with($headerBytes, "PK\x03\x04")) {
        $magicValid = true;
    }

    if (!$magicValid) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'File contents do not match its declared format. Uploaded file is corrupted or not a valid document.']);
        exit;
    }

    // MIME type check via fileinfo
    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)@finfo_file($finfo, $fileTmp) : '';
    if ($finfo) @finfo_close($finfo);

    $allowedMimes = [
        'application/pdf',
        'application/x-pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/zip'
    ];
    if ($mime && !in_array($mime, $allowedMimes, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid file contents. Uploaded file is not a valid PDF or Word document.']);
        exit;
    }

    // 3. Ensure target directory with execution protection
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }
    $htaccessPath = $uploadDir . '/.htaccess';
    if (!file_exists($htaccessPath)) {
        @file_put_contents($htaccessPath, "# Prevent script execution\n<FilesMatch \"\\.(php|phtml|phar|sh|pl|cgi)$\">\n  Require all denied\n  Deny from all\n</FilesMatch>\nOptions -Indexes\n");
    }

    $safeName = 'cv_' . $genId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(16)) . '.' . $ext;
    $targetFile = $uploadDir . '/' . $safeName;

    if (move_uploaded_file($fileTmp, $targetFile)) {
        $uploadedCvPath = 'uploads/resumes/' . $safeName;
    }
}

$isGeneralApp = (
    $jobId === '' ||
    strtoupper($jobId) === 'GENERAL' ||
    strtoupper($jobId) === 'TALENT' ||
    stripos($job, 'general') !== false ||
    strcasecmp($job, 'Pharmaceutical Candidate') === 0
);

// 4. Construct complete candidate record
$appRecord = [
    'id'               => $genId,
    'application_type' => $isGeneralApp ? 'general' : 'job',
    'date'             => date('d M Y, H:i'),
    'name'             => $name,
    'email'            => $email,
    'phone'            => $phone,
    'job_title'        => $job,
    'job_id'           => $jobId,
    'degree'          => $degree,
    'experience'      => $experience,
    'notice'          => $notice,
    'location'        => $loc,
    'preferred_plant' => $prefPlant,
    'note'            => $note,
    'skills'          => $candSkills,
    'internal_notes'  => '',
    'rating'          => 0,
    'cv_path'         => $uploadedCvPath,
    'currentStep'     => 1, // 1: Profile Screening, 2: Technical Assessment, 3: Panel Interview, 4: Offer & Onboarding
    'statusLabel'     => 'Profile Screening',
    'statusClass'     => 'in-progress',
    'reviewerNote'    => "Application {$genId} successfully registered with Vasudha Talent Acquisition. Initial qualification screening in progress.",
    'archived'        => false,
    'created_at'      => date('Y-m-d H:i:s'),
    'updated_at'      => date('Y-m-d H:i:s'),
    'updated_by'      => 'Candidate Online Submission'
];

// Prepend to top so newest applicant appears first
array_unshift($apps, $appRecord);
@file_put_contents($dataFile, json_encode($apps, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);

// 5. Send Notification Email to HR
$recipients = [
    'wisdom@vasudhapharma.com'
];
$subject = "[VPCL Career Application] {$genId}: {$name} — {$job}";
$mailDomain = 'vasudhapharma.com';
$resumeUrl = !empty($uploadedCvPath) ? 'https://www.vasudhapharma.com/' . $uploadedCvPath : null;
$staffPortalUrl = 'https://www.vasudhapharma.com/staff/candidates.php';

$htmlBody = '<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: #f8fafc; margin: 0; padding: 24px; color: #0f172a; }
    .card { max-width: 580px; margin: 0 auto; background: #ffffff; border-radius: 14px; border: 1px solid #e2e8f0; padding: 28px 24px; box-shadow: 0 4px 18px rgba(0,0,0,0.06); }
    .header { border-bottom: 2px solid #0E8F6C; padding-bottom: 16px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
    .title { font-size: 18px; font-weight: 800; color: #096B51; }
    .badge { background: #ECFDF5; color: #0E8F6C; padding: 4px 10px; border-radius: 6px; font-weight: 700; font-size: 13px; font-family: monospace; }
    .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
    .meta-table td { padding: 8px 10px; font-size: 13px; border-bottom: 1px solid #f1f5f9; }
    .meta-table td.label { font-weight: 600; color: #64748b; width: 35%; }
    .meta-table td.val { color: #0f172a; }
    .msg-box { background: #f8fafc; border-left: 4px solid #0E8F6C; border-radius: 6px; padding: 14px; font-size: 13.5px; line-height: 1.6; color: #1e293b; white-space: pre-wrap; margin: 16px 0; }
    .footer { font-size: 12px; color: #94a3b8; text-align: center; margin-top: 24px; padding-top: 16px; border-top: 1px solid #e2e8f0; }
  </style>
</head>
<body>
  <div class="card">
    <div class="header">
      <div class="title">New Job Application Received</div>
      <div class="badge">' . htmlspecialchars($genId) . '</div>
    </div>
    <table class="meta-table">
      <tr><td class="label">Candidate Name:</td><td class="val"><strong>' . htmlspecialchars($name) . '</strong></td></tr>
      <tr><td class="label">Email:</td><td class="val"><a href="mailto:' . htmlspecialchars($email) . '" style="color:#0E8F6C; font-weight:600;">' . htmlspecialchars($email) . '</a></td></tr>
      <tr><td class="label">Mobile:</td><td class="val">' . htmlspecialchars($phone ?: 'Not provided') . '</td></tr>
      <tr><td class="label">Position:</td><td class="val"><strong style="color:#096B51;">' . htmlspecialchars($job) . '</strong></td></tr>
      <tr><td class="label">Qualification:</td><td class="val">' . htmlspecialchars($degree ?: 'Not specified') . '</td></tr>
      <tr><td class="label">Experience:</td><td class="val">' . htmlspecialchars($experience ? ($experience . ' Years') : 'Not specified') . '</td></tr>
      <tr><td class="label">Current Location:</td><td class="val">' . htmlspecialchars($loc ?: 'India') . '</td></tr>
      <tr><td class="label">Preferred Plant:</td><td class="val">' . htmlspecialchars(ucfirst($prefPlant ?: 'Open')) . '</td></tr>';

if ($resumeUrl) {
    $htmlBody .= '<tr><td class="label">Attached CV:</td><td class="val"><a href="' . htmlspecialchars($resumeUrl) . '" target="_blank" style="color:#2563EB; font-weight:700; text-decoration:underline;">Download Resume (CV) &rarr;</a></td></tr>';
}

$htmlBody .= '<tr><td class="label">Applied Date:</td><td class="val">' . htmlspecialchars($appRecord['date']) . '</td></tr>
    </table>';

if ($note) {
    $htmlBody .= '<div style="font-size: 13px; font-weight: 700; color: #334155; margin-bottom: 6px;">Candidate Profile Highlights:</div>
    <div class="msg-box">' . htmlspecialchars($note) . '</div>';
}

$htmlBody .= '<div style="text-align: center; margin: 24px 0;">
      <a href="' . htmlspecialchars($staffPortalUrl) . '" style="background: #0E8F6C; color: #ffffff; padding: 10px 20px; text-decoration: none; border-radius: 8px; font-weight: 700; font-size: 13px; display: inline-block;">
        Open Candidate Desk in Staff Portal &rarr;
      </a>
    </div>
    <div class="footer">Vasudha Pharma Chem Limited &bull; Human Resources &amp; Talent Acquisition Desk</div>
  </div>
</body>
</html>';

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/html; charset=UTF-8',
    'From: Vasudha Careers Desk <noreply@' . $mailDomain . '>',
    'Reply-To: ' . $email,
    'Auto-Submitted: auto-generated',
    'X-Auto-Response-Suppress: All',
    'X-Mailer: VasudhaDesk/1.0'
];
$headersStr = implode("\r\n", $headers);

foreach ($recipients as $toAddr) {
    $sent = @mail($toAddr, $subject, $htmlBody, $headersStr, "-f noreply@" . $mailDomain);
    if (!$sent) {
        @mail($toAddr, $subject, $htmlBody, $headersStr);
    }
}

// 6. Send Automated Confirmation Email to Candidate with their Reference ID
if ($email) {
    $candSubject = "[Vasudha Pharma] Application Received — Reference ID: {$genId}";
    $candTrackUrl = 'https://' . $serverHost . '/apply.html';

    $candBody = '<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: #f4fbf7; margin: 0; padding: 24px; color: #0f172a; }
    .card { max-width: 580px; margin: 0 auto; background: #ffffff; border-radius: 14px; border: 1px solid #e2e8f0; padding: 32px 28px; box-shadow: 0 4px 18px rgba(0,0,0,0.06); }
    .header { border-bottom: 2px solid #0E8F6C; padding-bottom: 16px; margin-bottom: 22px; text-align: center; }
    .company { font-size: 20px; font-weight: 800; color: #096B51; letter-spacing: 0.5px; }
    .subhead { font-size: 12px; color: #0E8F6C; margin-top: 2px; text-transform: uppercase; letter-spacing: 0.08em; font-weight: 600; }
    .id-box { background: #ECFDF5; border: 2px dashed #059669; border-radius: 10px; padding: 18px 20px; text-align: center; margin: 24px 0; }
    .id-label { font-size: 11px; font-weight: 700; color: #065F46; text-transform: uppercase; letter-spacing: 0.1em; margin-bottom: 4px; }
    .id-value { font-size: 26px; font-weight: 800; color: #096B51; font-family: monospace; letter-spacing: 2px; }
    .btn { display: inline-block; background: #0E8F6C; color: #ffffff !important; text-decoration: none; font-weight: 700; font-size: 14px; padding: 12px 28px; border-radius: 8px; box-shadow: 0 4px 12px rgba(14,143,108,0.2); }
    .steps-box { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 14px 18px; margin: 20px 0; font-size: 13px; line-height: 1.6; color: #334155; }
    .footer { font-size: 12px; color: #94a3b8; text-align: center; margin-top: 28px; padding-top: 18px; border-top: 1px solid #e2e8f0; }
  </style>
</head>
<body>
  <div class="card">
    <div class="header">
      <div class="company">Vasudha Pharma Chem Limited</div>
      <div class="subhead">Talent Acquisition &amp; Careers Desk</div>
    </div>

    <p style="font-size: 15px;">Dear <strong>' . htmlspecialchars($name) . '</strong>,</p>
    <p style="font-size: 14px; line-height: 1.6; color: #334155;">
      Thank you for your interest in building your career with Vasudha Pharma Chem Limited. We have successfully received your application for the position of <strong style="color:#096B51;">' . htmlspecialchars($job) . '</strong>.
    </p>

    <div class="id-box">
      <div class="id-label">Your Application Reference ID</div>
      <div class="id-value">' . htmlspecialchars($genId) . '</div>
      <div style="font-size: 12px; color: #047857; margin-top: 6px;">Please save this Reference ID for all future recruitment correspondence.</div>
    </div>

    <div style="text-align: center; margin: 24px 0;">
      <a href="' . htmlspecialchars($candTrackUrl) . '" class="btn">Track Application Status Online &rarr;</a>
    </div>

    <div class="steps-box">
      <strong style="color: #0F172A; display: block; margin-bottom: 6px;">What Happens Next:</strong>
      1. <strong>Stage 1 (Profile Screening):</strong> Talent Acquisition evaluates your credentials against our plant requisitions (typically 3–5 business days).<br>
      2. <strong>Stage 2 (Technical Evaluation):</strong> Shortlisted candidates undergo technical assessment.<br>
      3. <strong>Stage 3 (Panel Interview):</strong> Consultation with Technical Committee and Department Leadership.<br>
      4. <strong>Stage 4 (Offer &amp; Onboarding):</strong> Formal appointment letter and Day-1 induction.
    </div>

    <p style="font-size: 13px; color: #64748B; line-height: 1.5;">
      If you have questions or need to submit updated certifications, you may reply directly to our HR team at <a href="mailto:wisdom@vasudhapharma.com" style="color:#0E8F6C; font-weight:600;">wisdom@vasudhapharma.com</a> citing your Reference ID.
    </p>

    <div class="footer">
      Vasudha Pharma Chem Limited &bull; Hyderabad &amp; Visakhapatnam, India<br>
      This is an automated recruitment confirmation.
    </div>
  </div>
</body>
</html>';

    $candHeaders = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: Vasudha Talent Acquisition <noreply@' . $mailDomain . '>',
        'Reply-To: wisdom@vasudhapharma.com',
        'Auto-Submitted: auto-generated',
        'X-Mailer: VasudhaDesk/1.0'
    ];
    $candHeadersStr = implode("\r\n", $candHeaders);

    $candSent = @mail($email, $candSubject, $candBody, $candHeadersStr, "-f noreply@" . $mailDomain);
    if (!$candSent) {
        @mail($email, $candSubject, $candBody, $candHeadersStr);
    }
}

echo json_encode([
    'ok'           => true,
    'id'           => $genId,
    'name'         => $name,
    'role'         => $job,
    'location'     => $loc ?: 'Vasudha Pharma Plant',
    'appliedDate'  => $appRecord['date'],
    'currentStep'  => 1,
    'statusLabel'  => 'Profile Screening',
    'statusClass'  => 'in-progress',
    'reviewerNote' => $appRecord['reviewerNote'],
    'has_cv'       => !empty($uploadedCvPath),
    'message'      => "Application successfully submitted under Reference ID {$genId}."
]);
