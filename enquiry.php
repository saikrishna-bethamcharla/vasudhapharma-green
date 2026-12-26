<?php
declare(strict_types=1);

/**
 * Vasudha Pharma Chem Limited — Product Enquiry & Survey Submission Endpoint
 * Receives product inquiries, RFQ cart requests, and website surveys.
 * Automatically sends email notifications to both admins, forwards leads to Zoho CRM,
 * and saves records for operations desk review.
 */

header('Content-Type: application/json; charset=utf-8');

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid request method or payload.']);
    exit;
}

require_once __DIR__ . '/antispam.php';
$guard = vp_antispam_guard($data, 'enquiry', ['limit' => 6, 'window' => 600]);
if (!$guard['ok']) {
    http_response_code($guard['status']);
    echo json_encode(['ok' => false, 'error' => $guard['error']]);
    exit;
}

$type = trim($data['type'] ?? ($data['enquiryType'] ?? 'Product Enquiry'));
$dateStr = date('M j, Y h:i A');

// Ensure staff data directory exists
$dataDir = __DIR__ . '/staff/data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0755, true);
}

$recipients = [
    'ai.vasudhapharma@gmail.com'
];

$mailDomain = 'vasudhapharma.com';

// =========================================================================
// CASE 0: SUSTAINABILITY REPORT DOWNLOAD REQUEST -> cro@vasudhapharma.com
// =========================================================================
if ($type === 'Sustainability Report') {
    $name    = str_replace(["\r", "\n"], '', trim((string)($data['name'] ?? '')));
    $email   = filter_var(trim((string)($data['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $phone   = str_replace(["\r", "\n"], '', trim((string)($data['phone'] ?? '')));
    $product = str_replace(["\r", "\n"], '', trim((string)($data['product'] ?? '')));

    if (!$name || !$email || !$phone || !$product) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Name, valid Email ID, Contact Number, and Product Details are required.']);
        exit;
    }

    $reqId = 'VP-SR-' . date('Ymd') . '-' . random_int(1000, 9999);
    $record = [
        'id'        => $reqId,
        'type'      => 'Sustainability Report Request',
        'date'      => $dateStr,
        'timestamp' => time(),
        'name'      => $name,
        'email'     => $email,
        'phone'     => $phone,
        'product'   => $product
    ];

    $enqFile = $dataDir . '/enquiries.json';
    $existing = [];
    if (file_exists($enqFile)) {
        $c = json_decode((string)file_get_contents($enqFile), true);
        if (is_array($c)) $existing = $c;
    }
    array_unshift($existing, $record);
    @file_put_contents($enqFile, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);

    $subject = "[VPCL Sustainability Report Request] {$reqId}: {$name} — {$product}";
    $htmlBody = '<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;background:#f8fafc;padding:24px;color:#0f172a;">'
        . '<div style="max-width:580px;margin:0 auto;background:#ffffff;border-radius:12px;border:1px solid #e2e8f0;padding:24px;">'
        . '<h2 style="margin:0 0 12px;color:#006039;">Sustainability Report 2025-26 Request</h2>'
        . '<p style="margin:0 0 16px;font-size:13px;color:#475569;">Reference ID: <strong>' . htmlspecialchars($reqId) . '</strong> &bull; ' . htmlspecialchars($dateStr) . '</p>'
        . '<table style="width:100%;border-collapse:collapse;font-size:14px;">'
        . '<tr><td style="padding:8px 0;color:#64748b;width:36%;">Name:</td><td style="padding:8px 0;font-weight:600;">' . htmlspecialchars($name) . '</td></tr>'
        . '<tr><td style="padding:8px 0;color:#64748b;">Email ID:</td><td style="padding:8px 0;"><a href="mailto:' . htmlspecialchars($email) . '">' . htmlspecialchars($email) . '</a></td></tr>'
        . '<tr><td style="padding:8px 0;color:#64748b;">Contact Number:</td><td style="padding:8px 0;">' . htmlspecialchars($phone) . '</td></tr>'
        . '<tr><td style="padding:8px 0;color:#64748b;">Product Details:</td><td style="padding:8px 0;font-weight:600;">' . htmlspecialchars($product) . '</td></tr>'
        . '</table></div></body></html>';

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: Vasudha Website Portal <noreply@' . $mailDomain . '>',
        'Reply-To: ' . $email,
        'X-Mailer: PHP/' . phpversion(),
    ];
    @mail('cro@vasudhapharma.com', $subject, $htmlBody, implode("\r\n", $headers));

    echo json_encode([
        'ok' => true,
        'id' => $reqId,
        'message' => 'Your Sustainability Report request has been submitted. Our team will review and share it shortly.'
    ]);
    exit;
}

// =========================================================================
// CASE A: WEBSITE SURVEY SUBMISSION
// =========================================================================
if ($type === 'survey' || $type === 'Website Survey') {
    $surveyId = 'VP-SRV-' . date('Ymd') . '-' . rand(1000, 9999);
    $q1 = trim($data['q1'] ?? '—');
    $q2 = trim($data['q2'] ?? '—');
    $q3 = trim($data['q3'] ?? '—');
    $q4 = trim($data['q4'] ?? '—');
    $q5 = trim($data['q5'] ?? '—');
    $sourcePage = trim($data['page'] ?? ($data['sourcePage'] ?? 'General Website'));

    $record = [
        'id'        => $surveyId,
        'type'      => 'Website Survey',
        'date'      => $dateStr,
        'timestamp' => time(),
        'sourcePage'=> $sourcePage,
        'q1'        => $q1,
        'q2'        => $q2,
        'q3'        => $q3,
        'q4'        => $q4,
        'q5'        => $q5
    ];

    $surveyFile = $dataDir . '/surveys.json';
    $existing = [];
    if (file_exists($surveyFile)) {
        $c = json_decode(file_get_contents($surveyFile), true);
        if (is_array($c)) $existing = $c;
    }
    array_unshift($existing, $record);
    @file_put_contents($surveyFile, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);

    // Survey Email
    $subject = "[VPCL Website Survey] Feedback on {$sourcePage} ({$surveyId})";
    $htmlBody = '<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: #f8fafc; margin: 0; padding: 24px; color: #0f172a; }
    .card { max-width: 580px; margin: 0 auto; background: #ffffff; border-radius: 14px; border: 1px solid #e2e8f0; padding: 28px 24px; box-shadow: 0 4px 18px rgba(0,0,0,0.06); }
    .header { border-bottom: 2px solid #006039; padding-bottom: 16px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
    .title { font-size: 18px; font-weight: 800; color: #00482B; }
    .badge { background: #ECFDF5; color: #006039; padding: 4px 10px; border-radius: 6px; font-weight: 700; font-size: 12px; }
    .q-item { margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid #f1f5f9; }
    .q-label { font-size: 12.5px; font-weight: 700; color: #64748b; margin-bottom: 4px; }
    .q-val { font-size: 14px; color: #0f172a; font-weight: 500; }
    .footer { font-size: 12px; color: #94a3b8; text-align: center; margin-top: 24px; padding-top: 16px; border-top: 1px solid #e2e8f0; }
  </style>
</head>
<body>
  <div class="card">
    <div class="header">
      <div class="title">Website User Experience Survey</div>
      <div class="badge">' . htmlspecialchars($surveyId) . '</div>
    </div>
    <div class="q-item"><div class="q-label">Originating Page:</div><div class="q-val">' . htmlspecialchars($sourcePage) . '</div></div>
    <div class="q-item"><div class="q-label">Q1. How did you find us today?:</div><div class="q-val">' . htmlspecialchars($q1) . '</div></div>
    <div class="q-item"><div class="q-label">Q2. What brought you to our website today?:</div><div class="q-val">' . htmlspecialchars($q2) . '</div></div>
    <div class="q-item"><div class="q-label">Q3. How did you find the information?:</div><div class="q-val">' . htmlspecialchars($q3) . '</div></div>
    <div class="q-item"><div class="q-label">Q4. Were you able to find what you were looking for?:</div><div class="q-val">' . htmlspecialchars($q4) . '</div></div>
    <div class="q-item"><div class="q-label">Q5. How could we improve the site experience?:</div><div class="q-val">' . htmlspecialchars($q5) . '</div></div>
    <div class="footer">Vasudha Pharma Chem Limited &bull; User Experience Desk</div>
  </div>
</body>
</html>';

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: Vasudha Survey Desk <noreply@' . $mailDomain . '>',
        'Reply-To: ai.vasudhapharma@gmail.com',
        'Auto-Submitted: auto-generated',
        'X-Auto-Response-Suppress: All',
        'X-Mailer: VasudhaDesk/1.0'
    ];
    $headersStr = implode("\r\n", $headers);

    $mailSentCount = 0;
    foreach ($recipients as $toAddr) {
        $sent = @mail($toAddr, $subject, $htmlBody, $headersStr, "-f noreply@" . $mailDomain);
        if (!$sent) {
            $sent = @mail($toAddr, $subject, $htmlBody, $headersStr);
        }
        if ($sent) $mailSentCount++;
    }

    // Server-side forward to Zoho CRM
    if (function_exists('curl_init')) {
        try {
            $surveyDesc = "=== WEBSITE SURVEY ===\nOrigin Page: {$sourcePage}\nQ1: {$q1}\nQ2: {$q2}\nQ3: {$q3}\nQ4: {$q4}\nQ5: {$q5}";
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
            $host = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'vasudhapharma.com';
            $dynamicReturnURL = $proto . '://' . $host . '/home.html';
            $zFields = [
                'xnQsjsdp'    => 'bcdbbad23f717a338ffecde3052712150c8b89224012fc461dc236aced6ed706',
                'zc_gad'      => '',
                'xmIwtLD'     => '1464d9ca58f6ead42ceaa1d1a09c444b13e250a2d67a7a4eaae01ec8d62ee97a0daf74352511f89aacebc91e864f8465',
                'actionType'  => 'TGVhZHM=',
                'returnURL'   => $dynamicReturnURL,
                'Last Name'   => 'Website Survey Response',
                'Company'     => 'Website Visitor Feedback',
                'Description' => $surveyDesc,
                'Lead Source' => 'Website Survey',
                'Lead Status' => 'Not Contacted',
                'LEADCF9'     => $q1,
                'LEADCF11'    => $q2,
                'LEADCF10'    => $q3,
                'LEADCF12'    => $q4,
                'LEADCF4'     => $q5
            ];
            $zch = curl_init('https://crm.zoho.in/crm/WebToLeadForm');
            curl_setopt($zch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($zch, CURLOPT_POST, true);
            curl_setopt($zch, CURLOPT_POSTFIELDS, http_build_query($zFields));
            curl_setopt($zch, CURLOPT_TIMEOUT, 6);
            curl_setopt($zch, CURLOPT_SSL_VERIFYPEER, true);
            curl_exec($zch);
            curl_close($zch);
        } catch (\Exception $e) {}
    }

    echo json_encode(['ok' => true, 'id' => $surveyId, 'type' => 'survey', 'message' => 'Survey recorded successfully.']);
    exit;
}

// =========================================================================
// CASE B: PRODUCT ENQUIRY / RFQ CART SUBMISSION
// =========================================================================
$enquiryId  = 'VP-ENQ-' . date('Ymd') . '-' . rand(1000, 9999);
$name       = trim($data['lastName'] ?? ($data['name'] ?? ''));
$email      = filter_var(trim($data['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$phone      = trim($data['phone'] ?? '');
$company    = trim($data['company'] ?? '');
$product    = trim($data['productName'] ?? ($data['product'] ?? ''));
$category   = trim($data['productCategory'] ?? ($data['category'] ?? ''));
$cas        = trim($data['casNumber'] ?? ($data['cas'] ?? ''));
$spec       = trim($data['specifications'] ?? ($data['spec'] ?? ''));
$reg        = trim($data['regulatoryStatus'] ?? ($data['reg'] ?? ''));
$ther       = trim($data['therapeuticUse'] ?? ($data['ther'] ?? ''));
$qty        = trim($data['quantityRequired'] ?? ($data['qty'] ?? ''));
$desc       = trim($data['description'] ?? ($data['message'] ?? ''));
$items      = !empty($data['items']) && is_array($data['items']) ? $data['items'] : [];

if (!$name || !$email) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Name and a valid email address are required.']);
    exit;
}

// 1. Save local record for staff portal
$leadType   = !empty($items) ? 'Multi-Product RFQ' : (!empty($data['enquiryType']) ? trim($data['enquiryType']) : 'Product Enquiry');

$record = [
    'id'          => $enquiryId,
    'date'        => $dateStr,
    'timestamp'   => time(),
    'type'        => $leadType,
    'name'        => $name,
    'email'       => $email,
    'phone'       => $phone,
    'company'     => $company,
    'product'     => $product,
    'category'    => $category,
    'cas'         => $cas,
    'spec'        => $spec,
    'reg'         => $reg,
    'ther'        => $ther,
    'qty'         => $qty,
    'description' => $desc,
    'items'       => $items,
    'status'      => 'New'
];

$enquiriesFile = $dataDir . '/enquiries.json';
$existing = [];
if (file_exists($enquiriesFile)) {
    $c = json_decode(file_get_contents($enquiriesFile), true);
    if (is_array($c)) $existing = $c;
}
array_unshift($existing, $record);
@file_put_contents($enquiriesFile, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);

// 2. Format and Send Notification Email to BOTH administrators
$subject = "[VPCL " . $leadType . "] {$enquiryId}: {$name} — " . ($product ?: (!empty($items) ? count($items) . ' Products in RFQ' : $company));

$htmlBody = '<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: #f8fafc; margin: 0; padding: 24px; color: #0f172a; }
    .card { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 14px; border: 1px solid #e2e8f0; padding: 28px 24px; box-shadow: 0 4px 18px rgba(0,0,0,0.06); }
    .header { border-bottom: 2px solid #006039; padding-bottom: 16px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
    .title { font-size: 18px; font-weight: 800; color: #00482B; }
    .badge { background: #ECFDF5; color: #006039; padding: 4px 10px; border-radius: 6px; font-weight: 700; font-size: 12px; }
    .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
    .meta-table td { padding: 8px 10px; font-size: 13px; border-bottom: 1px solid #f1f5f9; }
    .meta-table td.label { font-weight: 600; color: #64748b; width: 35%; }
    .meta-table td.val { color: #0f172a; }
    .msg-box { background: #f8fafc; border-left: 4px solid #006039; border-radius: 6px; padding: 16px; font-size: 14px; line-height: 1.6; color: #1e293b; white-space: pre-wrap; margin: 16px 0; }
    .items-table { width: 100%; border-collapse: collapse; margin: 14px 0; font-size: 12.5px; }
    .items-table th { background: #F1F5F9; padding: 8px 10px; text-align: left; color: #475569; font-weight: 700; border-bottom: 2px solid #CBD5E1; }
    .items-table td { padding: 8px 10px; border-bottom: 1px solid #E2E8F0; }
    .footer { font-size: 12px; color: #94a3b8; text-align: center; margin-top: 24px; padding-top: 16px; border-top: 1px solid #e2e8f0; }
  </style>
</head>
<body>
  <div class="card">
    <div class="header">
      <div class="title">' . htmlspecialchars($leadType) . '</div>
      <div class="badge">' . htmlspecialchars($enquiryId) . '</div>
    </div>

    <table class="meta-table">
      <tr><td class="label">Buyer Name:</td><td class="val"><strong>' . htmlspecialchars($name) . '</strong></td></tr>
      <tr><td class="label">Email Address:</td><td class="val"><a href="mailto:' . htmlspecialchars($email) . '" style="color:#006039; font-weight:600;">' . htmlspecialchars($email) . '</a></td></tr>
      <tr><td class="label">Phone:</td><td class="val">' . htmlspecialchars($phone ?: 'Not provided') . '</td></tr>
      <tr><td class="label">Company / Org:</td><td class="val"><strong>' . htmlspecialchars($company ?: 'Not provided') . '</strong></td></tr>';

if ($product) {
    $htmlBody .= '<tr><td class="label">Product Name:</td><td class="val"><strong style="color:#00482B; font-size:14px;">' . htmlspecialchars($product) . '</strong></td></tr>';
}
if ($category) {
    $htmlBody .= '<tr><td class="label">Category:</td><td class="val">' . htmlspecialchars($category) . '</td></tr>';
}
if ($cas) {
    $htmlBody .= '<tr><td class="label">CAS Number:</td><td class="val"><code>' . htmlspecialchars($cas) . '</code></td></tr>';
}
if ($spec) {
    $htmlBody .= '<tr><td class="label">Pharmacopoeia:</td><td class="val">' . htmlspecialchars($spec) . '</td></tr>';
}
if ($reg) {
    $htmlBody .= '<tr><td class="label">Regulatory Filing:</td><td class="val">' . htmlspecialchars($reg) . '</td></tr>';
}
if ($ther) {
    $htmlBody .= '<tr><td class="label">Therapeutic Class:</td><td class="val">' . htmlspecialchars($ther) . '</td></tr>';
}
if ($qty) {
    $htmlBody .= '<tr><td class="label">Quantity Needed:</td><td class="val"><strong style="color:#B91C1C;">' . htmlspecialchars($qty) . '</strong></td></tr>';
}

$htmlBody .= '<tr><td class="label">Submitted At:</td><td class="val">' . htmlspecialchars($dateStr) . '</td></tr>
    </table>';

if (!empty($items)) {
    $htmlBody .= '<div style="font-size:13px; font-weight:700; color:#334155; margin:16px 0 6px;">Multi-Product RFQ Basket:</div>';
    $htmlBody .= '<table class="items-table"><thead><tr><th>Product</th><th>Category</th><th>CAS</th><th>Target Qty</th></tr></thead><tbody>';
    foreach ($items as $it) {
        $htmlBody .= '<tr>';
        $htmlBody .= '<td><strong>' . htmlspecialchars($it['productName'] ?? ($it['name'] ?? '—')) . '</strong></td>';
        $htmlBody .= '<td>' . htmlspecialchars($it['category'] ?? '—') . '</td>';
        $htmlBody .= '<td>' . htmlspecialchars($it['cas'] ?? '—') . '</td>';
        $htmlBody .= '<td>' . htmlspecialchars($it['qty'] ?? '—') . '</td>';
        $htmlBody .= '</tr>';
    }
    $htmlBody .= '</tbody></table>';
}

$htmlBody .= '<div style="font-size: 13px; font-weight: 700; color: #334155; margin-bottom: 6px;">Notes / Custom Specs:</div>
    <div class="msg-box">' . htmlspecialchars($desc ?: 'No additional notes provided.') . '</div>

    <div class="footer">
      Vasudha Pharma Chem Limited &bull; Commercial Sales &amp; Marketing Operations
    </div>
  </div>
</body>
</html>';

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/html; charset=UTF-8',
    'From: Vasudha RFQ Desk <noreply@' . $mailDomain . '>',
    'Reply-To: ' . $email,
    'Auto-Submitted: auto-generated',
    'X-Auto-Response-Suppress: All',
    'X-Mailer: VasudhaDesk/1.0'
];
$headersStr = implode("\r\n", $headers);

// 2a. Direct PHP mail() dispatch
$mailSentCount = 0;
foreach ($recipients as $toAddr) {
    $sent = @mail($toAddr, $subject, $htmlBody, $headersStr, "-f noreply@" . $mailDomain);
    if (!$sent) {
        $sent = @mail($toAddr, $subject, $htmlBody, $headersStr);
    }
    if ($sent) $mailSentCount++;
}

// 3. Server-side Dispatch to Zoho CRM WebToLead
$zohoSent = false;
if (function_exists('curl_init')) {
    try {
        $fullDescLines = [
            '=== PRODUCT ENQUIRY ===',
            'Category: ' . ($category ?: '—'),
            'Product: ' . ($product ?: '—'),
            'CAS: ' . ($cas ?: '—'),
            'Spec: ' . ($spec ?: '—'),
            'Regulatory: ' . ($reg ?: '—'),
            'Therapeutic: ' . ($ther ?: '—'),
            'Qty: ' . ($qty ?: '—'),
            '',
            'Buyer Notes:',
            $desc ?: '—'
        ];
        if (!empty($items)) {
            $fullDescLines[] = '';
            $fullDescLines[] = '--- MULTI-PRODUCT CART ---';
            foreach ($items as $it) {
                $fullDescLines[] = ($it['productName'] ?? ($it['name'] ?? 'Product')) . ' | Qty: ' . ($it['qty'] ?? '—') . ' | CAS: ' . ($it['cas'] ?? '—');
            }
        }
        $zohoDescription = implode("\n", $fullDescLines);

        $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
        $host = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'vasudhapharma.com';
        $dynamicReturnURL = $proto . '://' . $host . '/home.html';

        $zohoFields = [
            'xnQsjsdp'    => 'bcdbbad23f717a338ffecde3052712150c8b89224012fc461dc236aced6ed706',
            'zc_gad'      => '',
            'xmIwtLD'     => '1464d9ca58f6ead42ceaa1d1a09c444b13e250a2d67a7a4eaae01ec8d62ee97a0daf74352511f89aacebc91e864f8465',
            'actionType'  => 'TGVhZHM=',
            'returnURL'   => $dynamicReturnURL,
            'Last Name'   => $name,
            'Email'       => $email,
            'Phone'       => $phone,
            'Company'     => $company ?: 'Website enquiry',
            'Description' => $zohoDescription,
            'Lead Source' => 'Website Product Enquiry',
            'Lead Status' => 'Not Contacted',
            'LEADCF5'     => $category,
            'LEADCF6'     => $product,
            'LEADCF8'     => $spec,
            'LEADCF3'     => $cas,
            'LEADCF7'     => $reg,
            'LEADCF1'     => $ther,
            'LEADCF2'     => $qty,
            'CAS_Number'            => $cas,
            'CAS Number'            => $cas,
            'Target Market'         => $dest,
            'Target_Market'         => $dest,
            'Required Pharmacopeia' => $spec,
            'Required_Pharmacopeia' => $spec,
            'Sample Qty Requested'  => $qty,
            'Sample_Qty_Requested'  => $qty
        ];

        $zch = curl_init('https://crm.zoho.in/crm/WebToLeadForm');
        curl_setopt($zch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($zch, CURLOPT_POST, true);
        curl_setopt($zch, CURLOPT_POSTFIELDS, http_build_query($zohoFields));
        curl_setopt($zch, CURLOPT_TIMEOUT, 6);
        curl_setopt($zch, CURLOPT_SSL_VERIFYPEER, true);
        $zRes = curl_exec($zch);
        if ($zRes !== false) $zohoSent = true;
        curl_close($zch);
    } catch (\Exception $e) {}
}

echo json_encode([
    'ok'         => true,
    'id'         => $enquiryId,
    'mailSent'   => ($mailSentCount > 0 || !empty($relaySent)),
    'zohoSent'   => $zohoSent,
    'recipients' => $recipients,
    'message'    => 'Thank you. Your commercial product enquiry has been received and routed to our sales & marketing desks.'
]);
