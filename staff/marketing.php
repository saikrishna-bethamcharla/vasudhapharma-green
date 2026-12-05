<?php
require __DIR__ . '/includes/auth.php';
staff_require_desk('marketing');
$u = staff_user();

$currentTab = $_GET['tab'] ?? 'leads';
if (!in_array($currentTab, ['leads', 'catalog', 'cards'], true)) {
  $currentTab = 'leads';
}

$msg = '';
$err = '';

// Load product cards for Homepage and Products page
$prodCards = staff_load_product_cards();

// Load data sources
$data = staff_load_desk('marketing');
if (!isset($data['items']) || !is_array($data['items'])) $data['items'] = [];

// Fallback: If empty, load from marketing.json or products catalog
if (empty($data['items'])) {
  $seedFile = __DIR__ . '/data/marketing.json';
  if (is_file($seedFile)) {
    $seeded = json_decode(file_get_contents($seedFile), true);
    if (!empty($seeded['items'])) {
      $data['items'] = $seeded['items'];
      staff_save_desk('marketing', $data);
    }
  }
}

$enquiries = staff_load_enquiries();
$contacts = staff_load_contacts();

// Combine and unify leads stream
$unifiedLeads = [];
foreach ($enquiries as $enq) {
  $enq['source_origin'] = 'enquiries';
  $unifiedLeads[] = $enq;
}
foreach ($contacts as $con) {
  $con['source_origin'] = 'contacts';
  // Normalize contact record to match lead fields
  if (!isset($con['type'])) {
    $con['type'] = !empty($con['department']) ? ('Contact Form (' . $con['department'] . ')') : 'Website Contact';
  }
  $unifiedLeads[] = $con;
}

// Sort newest first by timestamp or date
usort($unifiedLeads, function ($a, $b) {
  $tA = intval($a['timestamp'] ?? 0);
  $tB = intval($b['timestamp'] ?? 0);
  if ($tA && $tB) return $tB - $tA;
  return strcmp($b['date'] ?? '', $a['date'] ?? '');
});

// =========================================================================
// CSV EXPORT HANDLER
// =========================================================================
if (isset($_GET['export']) && $_GET['export'] === 'leads_csv') {
  staff_log_audit('leads_export_csv', 'Exported commercial inquiry leads to CSV (' . count($allLeads) . ' records)', 'leads.csv', 'Commercial Leads');
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=vasudha-commercial-leads-' . date('Y-m-d') . '.csv');
  $out = fopen('php://output', 'w');
  // Output BOM for Excel UTF-8 compatibility
  fputs($out, "\xEF\xBB\xBF");
  fputcsv($out, ['Reference ID', 'Type / Channel', 'Date', 'Client Name', 'Email', 'Phone', 'Company / Org', 'Product / Service', 'Category', 'Quantity', 'Grade / Reg', 'Technical Dossier / Requirements']);
  foreach ($unifiedLeads as $l) {
    fputcsv($out, [
      $l['id'] ?? '',
      $l['type'] ?? 'Inquiry',
      $l['date'] ?? '',
      $l['name'] ?? '',
      $l['email'] ?? '',
      $l['phone'] ?? '',
      $l['company'] ?? '',
      $l['product'] ?? ($l['productName'] ?? ''),
      $l['category'] ?? ($l['productCategory'] ?? ''),
      $l['quantity'] ?? ($l['qty'] ?? ''),
      $l['reg'] ?? ($l['regulatoryStatus'] ?? ($l['spec'] ?? '')),
      str_replace(["\r\n", "\r", "\n"], ' | ', $l['description'] ?? ($l['message'] ?? ''))
    ]);
  }
  fclose($out);
  exit;
}

// =========================================================================
// POST ACTIONS
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  staff_verify_csrf();
  $action = $_POST['action'] ?? '';



  // 2. Catalog: Save Product Item
  if ($action === 'save_item') {
    $id = trim($_POST['id'] ?? '');
    if (!$id) {
      $cleanName = preg_replace('/[^a-z0-9]+/i', '-', strtolower(trim($_POST['name'] ?? '')));
      $id = 'pr-' . trim($cleanName, '-') . '-' . mt_rand(100, 999);
    }

    $item = [
      'id' => $id,
      'name' => trim($_POST['name'] ?? ''),
      'category' => trim($_POST['category'] ?? 'APIs'),
      'cas_no' => trim($_POST['cas_no'] ?? ''),
      'therapeutic' => trim($_POST['therapeutic'] ?? ''),
      'specifications' => trim($_POST['specifications'] ?? 'IP / USP / BP / In-House'),
      'dmf_status' => trim($_POST['dmf_status'] ?? 'Available'),
      'intermediate_name' => trim($_POST['intermediate_name'] ?? ''),
      'composition' => trim($_POST['composition'] ?? ''),
      'pellet_type' => trim($_POST['pellet_type'] ?? ''),
      'product_code' => trim($_POST['product_code'] ?? ''),
      'group' => trim($_POST['group'] ?? ''),
      'status' => trim($_POST['status'] ?? 'active'),
      'note' => trim($_POST['note'] ?? ''),
      'updated_at' => date('Y-m-d H:i:s'),
    ];

    if ($item['name'] === '') {
      $err = 'Product name is required.';
    } else {
      $found = false;
      foreach ($data['items'] as $i => $it) {
        if ($it['id'] === $item['id']) {
          $data['items'][$i] = array_merge($it, $item);
          $found = true;
          break;
        }
      }
      if (!$found) {
        array_unshift($data['items'], $item);
      }
      staff_save_desk('marketing', $data);
      staff_log_audit($found ? 'product_updated' : 'product_created', ($found ? 'Updated' : 'Added') . " product '{$item['name']}' in commercial catalog", $item['id'], 'Commercial Leads');
      $msg = 'Product "' . htmlspecialchars($item['name']) . '" successfully saved to Marketing portfolio.';
    }
  }

  // 3. Catalog: Delete Product Item
  if ($action === 'delete') {
    $id = $_POST['id'] ?? '';
    $deletedName = '';
    foreach ($data['items'] as $it) {
      if ($it['id'] === $id) { $deletedName = $it['name']; break; }
    }
    $data['items'] = array_values(array_filter($data['items'], function ($it) use ($id) { return $it['id'] !== $id; }));
    staff_save_desk('marketing', $data);
    $msg = 'Product "' . htmlspecialchars($deletedName ?: $id) . '" removed from portfolio.';
  }

  // 4. Catalog: Re-sync the public pages from the registry without editing a product
  if ($action === 'resync_catalog') {
    $syncProblems = staff_sync_html_product_catalogs($data, dirname(__DIR__));
    staff_catalog_write_sync_status($syncProblems, $data);
    staff_log_audit(
      'catalog_resync',
      $syncProblems
        ? 'Manual catalogue re-sync finished with problems: ' . implode('; ', $syncProblems)
        : 'Manual catalogue re-sync completed',
      'marketing',
      'Commercial Leads',
      $syncProblems ? 'warning' : 'info'
    );
    $msg = $syncProblems
      ? 'Re-sync finished, but some pages could not be updated.'
      : 'Public catalogue, structured data and molecule viewer re-synced from the registry.';
  }

  // 5. Product Cards: Save / Update Product Card
  if ($action === 'save_product_card') {
    $cardId = trim($_POST['card_id'] ?? '');
    $title = trim($_POST['title'] ?? '');
    $total = trim($_POST['total'] ?? '');
    $desc = trim($_POST['desc'] ?? '');
    $link = trim($_POST['link'] ?? '');
    $btnText = trim($_POST['btn_text'] ?? 'View &rarr;');
    $imagePath = trim($_POST['image_path'] ?? '');
    $videoPath = trim($_POST['video_path'] ?? '');

    // Handle Image Upload
    if (!empty($_FILES['card_image_file']['tmp_name']) && is_uploaded_file($_FILES['card_image_file']['tmp_name'])) {
      $siteRoot = dirname(staff_root());
      $cleanId = preg_replace('/[^a-z0-9_-]/i', '', strtolower($cardId ?: 'card'));
      $up = staff_sanitize_and_save_image($_FILES['card_image_file'], $siteRoot . '/assets/products', 'card-' . $cleanId . '-', 8 * 1024 * 1024);
      if ($up['ok']) {
        $imagePath = 'assets/products/' . $up['filename'];
      } else {
        $err = $up['error'];
      }
    }

    if (!$err && $title !== '') {
      $found = false;
      foreach ($prodCards as $idx => $c) {
        if (($c['id'] ?? '') === $cardId) {
          $prodCards[$idx]['title'] = $title;
          $prodCards[$idx]['total'] = $total;
          $prodCards[$idx]['desc'] = $desc;
          $prodCards[$idx]['link'] = $link;
          $prodCards[$idx]['btn_text'] = $btnText;
          if ($imagePath !== '') $prodCards[$idx]['image'] = $imagePath;
          $prodCards[$idx]['video'] = $videoPath;
          $found = true;
          break;
        }
      }
      if (!$found) {
        $prodCards[] = [
          'id' => $cardId ?: ('card-' . time()),
          'title' => $title,
          'total' => $total,
          'desc' => $desc,
          'link' => $link ?: 'products.html',
          'btn_text' => $btnText ?: 'View &rarr;',
          'image' => $imagePath ?: 'assets/products/api_motion.jpg',
          'video' => $videoPath
        ];
      }
      staff_save_product_cards($prodCards);
      $siteRoot = dirname(staff_root());
      staff_sync_product_cards_to_html($prodCards, $siteRoot);
      staff_log_audit('product_card_updated', "Updated product card '{$title}' across Homepage and Products page", $cardId, 'Marketing');
      $msg = 'Product card "' . htmlspecialchars($title) . '" successfully saved and synchronized to Homepage and Products page.';
    } elseif (!$err && $title === '') {
      $err = 'Card title is required.';
    }

    header('Location: marketing.php?tab=cards&msg=' . urlencode($msg) . ($err ? ('&err=' . urlencode($err)) : ''));
    exit;
  }

  // 6. Product Cards: Delete Card
  if ($action === 'delete_product_card') {
    $cardId = trim($_POST['card_id'] ?? '');
    $deletedTitle = $cardId;
    $prodCards = array_values(array_filter($prodCards, function($c) use ($cardId, &$deletedTitle) {
      if (($c['id'] ?? '') === $cardId) {
        $deletedTitle = $c['title'] ?? $cardId;
        return false;
      }
      return true;
    }));
    staff_save_product_cards($prodCards);
    $siteRoot = dirname(staff_root());
    staff_sync_product_cards_to_html($prodCards, $siteRoot);
    staff_log_audit('product_card_deleted', "Deleted product card '{$deletedTitle}' from Homepage and Products page", $cardId, 'Marketing');
    $msg = 'Product card "' . htmlspecialchars($deletedTitle) . '" removed from Homepage and Products page.';
    header('Location: marketing.php?tab=cards&msg=' . urlencode($msg));
    exit;
  }

  // 7. Product Cards: Manual Re-sync
  if ($action === 'resync_product_cards') {
    $siteRoot = dirname(staff_root());
    staff_sync_product_cards_to_html($prodCards, $siteRoot);
    staff_log_audit('product_cards_resync', "Re-synced product cards to Homepage and Products page", 'prod_cards', 'Marketing');
    $msg = 'Product cards successfully re-synchronized across Homepage and Products page.';
    header('Location: marketing.php?tab=cards&msg=' . urlencode($msg));
    exit;
  }
}

if (!empty($_GET['msg'])) {
  $msg = $_GET['msg'];
}

$staff_title = 'Marketing & Commercial Operations';
require __DIR__ . '/includes/header.php';

$edit = null;
if (isset($_GET['edit'])) {
  foreach ($data['items'] as $it) {
    if ($it['id'] === $_GET['edit']) {
      $edit = $it;
      break;
    }
  }
}

// Compute Leads Metrics
$leadStats = [
  'total'     => count($unifiedLeads),
  'new'       => 0,
  'in_review' => 0,
  'quoted'    => 0,
  'closed'    => 0,
  'cdmo'      => 0,
  'rfq'       => 0,
  'bot'       => 0,
  'regional'  => 0,
  'contact'   => 0
];

foreach ($unifiedLeads as $l) {
  $st = $l['status'] ?? 'New';
  if ($st === 'New') $leadStats['new']++;
  elseif ($st === 'In Review') $leadStats['in_review']++;
  elseif ($st === 'Quoted') $leadStats['quoted']++;
  elseif ($st === 'Closed') $leadStats['closed']++;

  $tp = strtolower($l['type'] ?? '');
  if (strpos($tp, 'cdmo') !== false) $leadStats['cdmo']++;
  elseif (strpos($tp, 'virtual') !== false || strpos($tp, 'bot') !== false) $leadStats['bot']++;
  elseif (strpos($tp, 'regional') !== false) $leadStats['regional']++;
  elseif (strpos($tp, 'rfq') !== false || strpos($tp, 'product') !== false) $leadStats['rfq']++;
  else $leadStats['contact']++;
}

// Calculate Catalog Category Counts
$counts = [
  'All' => count($data['items']),
  'APIs' => 0,
  'Intermediates' => 0,
  'Pellets' => 0,
  'Piperidone Derivatives' => 0,
  'Under Development' => 0,
];
foreach ($data['items'] as $it) {
  $cat = $it['category'] ?? 'APIs';
  if (isset($counts[$cat])) $counts[$cat]++;
  else $counts[$cat] = 1;
}
?>

<style>
.cat-pill {
  border: 1px solid var(--sp-border);
  background: #FFFFFF;
  color: var(--sp-text-muted);
  font-size: 12.5px;
  font-weight: 600;
  padding: 6px 14px;
  border-radius: 9999px;
  cursor: pointer;
  transition: all 0.15s ease;
  user-select: none;
}
.cat-pill:hover {
  background: var(--sp-primary-light);
  color: var(--sp-primary-dark);
  border-color: #A7F3D0;
}
.cat-pill.is-active {
  background: var(--sp-primary);
  color: #FFFFFF;
  border-color: var(--sp-primary-dark);
  box-shadow: 0 2px 8px rgba(14, 143, 108, 0.25);
}
.badge-cat {
  display: inline-block;
  padding: 2px 8px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.02em;
}
.badge-cat-api { background: #ECFDF5; color: #059669; border: 1px solid #A7F3D0; }
.badge-cat-int { background: #EFF6FF; color: #2563EB; border: 1px solid #BFDBFE; }
.badge-cat-pel { background: #F5F3FF; color: #7C3AED; border: 1px solid #DDD6FE; }
.badge-cat-pip { background: #FFFBEB; color: #D97706; border: 1px solid #FDE68A; }
.badge-cat-dev { background: #FEF2F2; color: #DC2626; border: 1px solid #FECACA; }
.badge-cat-def { background: #F1F5F9; color: #475569; border: 1px solid #E2E8F0; }

.lead-type-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 8px;
  border-radius: 6px;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
}
.badge-cdmo { background: #FEF3C7; color: #B45309; border: 1px solid #FDE68A; }
.badge-rfq { background: #EFF6FF; color: #1D4ED8; border: 1px solid #BFDBFE; }
.badge-bot { background: #F3E8FF; color: #7E22CE; border: 1px solid #E9D5FF; }
.badge-regional { background: #ECFDF5; color: #047857; border: 1px solid #A7F3D0; }
.badge-contact { background: #F1F5F9; color: #475569; border: 1px solid #CBD5E1; }

.status-pill {
  padding: 3px 9px;
  border-radius: 9999px;
  font-size: 11px;
  font-weight: 700;
  display: inline-block;
}
.status-new { background: #DCFCE7; color: #15803D; border: 1px solid #86EFAC; }
.status-review { background: #FEF9C3; color: #A16207; border: 1px solid #FDE047; }
.status-quoted { background: #DBEAFE; color: #1E40AF; border: 1px solid #93C5FD; }
.status-closed { background: #F1F5F9; color: #64748B; border: 1px solid #CBD5E1; }

/* Synchronized Top Scrollbar */
.top-scrollbar-wrap {
  width: 100%;
  overflow-x: auto;
  overflow-y: hidden;
  height: 16px;
  background: #F8FAFC;
  border: 1px solid var(--sp-border);
  border-radius: 6px;
}
.top-scrollbar-inner {
  height: 1px;
}
.top-scrollbar-wrap::-webkit-scrollbar,
.table-container::-webkit-scrollbar {
  height: 12px;
}
.top-scrollbar-wrap::-webkit-scrollbar-track,
.table-container::-webkit-scrollbar-track {
  background: #F1F5F9;
  border-radius: 6px;
}
.top-scrollbar-wrap::-webkit-scrollbar-thumb,
.table-container::-webkit-scrollbar-thumb {
  background: #CBD5E1;
  border-radius: 6px;
  border: 2px solid #F1F5F9;
}
.top-scrollbar-wrap::-webkit-scrollbar-thumb:hover,
.table-container::-webkit-scrollbar-thumb:hover {
  background: #0E8F6C;
}

/* Table Container & Responsiveness */
.table-container {
  width: 100%;
  overflow-x: auto;
  border: 1px solid var(--sp-border);
  border-radius: 10px;
  background: #FFFFFF;
  box-shadow: 0 1px 3px rgba(0,0,0,0.02);
  margin-bottom: 8px;
}

/* Standardized Product Catalog Table */
.catalog-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 13px;
  text-align: left;
}
.catalog-table th {
  background: #F8FAFC;
  color: #475569;
  font-weight: 700;
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  padding: 12px 14px;
  border-bottom: 2px solid var(--sp-border);
  white-space: nowrap;
  user-select: none;
}
.catalog-table td {
  padding: 12px 14px;
  border-bottom: 1px solid #F1F5F9;
  vertical-align: middle;
  color: #1E293B;
}
.catalog-table tbody tr {
  transition: background-color 0.15s ease;
}
.catalog-table tbody tr:hover {
  background-color: #F8FAFC;
}
.catalog-table tbody tr:last-child td {
  border-bottom: 0;
}

/* Catalog Column Formatting */
.col-code {
  white-space: nowrap;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 11.5px;
  color: #475569;
  background: #F1F5F9;
  padding: 3px 7px;
  border-radius: 5px;
  border: 1px solid #E2E8F0;
  display: inline-block;
}
.col-name {
  font-size: 13.5px;
  font-weight: 700;
  color: #0F172A;
  letter-spacing: -0.01em;
  white-space: nowrap;
  display: inline-block;
}
.col-cas {
  white-space: nowrap;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 12px;
  font-weight: 600;
  color: #334155;
}
.col-therapeutic {
  font-size: 12.5px;
  color: #334155;
  white-space: nowrap;
}
.col-spec {
  display: inline-block;
  font-size: 11px;
  font-weight: 600;
  color: #0369A1;
  background: #F0F9FF;
  border: 1px solid #BAE6FD;
  padding: 2px 7px;
  border-radius: 4px;
  white-space: nowrap;
}
.col-dmf {
  display: inline-block;
  font-size: 11px;
  font-weight: 600;
  color: #475569;
  background: #F8FAFC;
  border: 1px solid #E2E8F0;
  padding: 2px 7px;
  border-radius: 4px;
  white-space: nowrap;
}

/* Badges & Status */
.badge-status-active {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 9px;
  border-radius: 9999px;
  font-size: 11.5px;
  font-weight: 600;
  background: #DCFCE7;
  color: #15803D;
  white-space: nowrap;
}
.badge-status-pipeline {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 9px;
  border-radius: 9999px;
  font-size: 11.5px;
  font-weight: 600;
  background: #F1F5F9;
  color: #64748B;
  white-space: nowrap;
}

/* Action Buttons */
.actions-cell {
  text-align: right;
  white-space: nowrap;
}
.btn-action-edit {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 5px 10px;
  font-size: 12px;
  font-weight: 600;
  color: #0E8F6C;
  background: #ECFDF5;
  border: 1px solid #A7F3D0;
  border-radius: 6px;
  text-decoration: none;
  transition: all 0.15s ease;
  cursor: pointer;
}
.btn-action-edit:hover {
  background: #D1FAE5;
  color: #096B51;
  border-color: #6EE7B7;
  transform: translateY(-1px);
}
.btn-action-delete {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 5px 9px;
  font-size: 12px;
  font-weight: 600;
  color: #DC2626;
  background: #FEF2F2;
  border: 1px solid #FECACA;
  border-radius: 6px;
  transition: all 0.15s ease;
  cursor: pointer;
  font-family: inherit;
}
.btn-action-delete:hover {
  background: #FEE2E2;
  color: #B91C1C;
  border-color: #FCA5A5;
  transform: translateY(-1px);
}


/* Modal Backdrop & Box */
.vp-lead-modal-backdrop {
  position: fixed;
  top: 0; left: 0; right: 0; bottom: 0;
  background: rgba(15, 23, 42, 0.6);
  backdrop-filter: blur(4px);
  z-index: 9999;
  display: none;
  align-items: center;
  justify-content: center;
  padding: 16px;
}
.vp-lead-modal-box {
  background: #FFFFFF;
  border-radius: 14px;
  width: 100%;
  max-width: 640px;
  max-height: 90vh;
  overflow-y: auto;
  box-shadow: 0 20px 40px rgba(0,0,0,0.2);
  border: 1px solid #E2E8F0;
  padding: 24px;
}
</style>

<?php if ($msg): ?>
  <div class="card ok">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg>
    <span><?php echo htmlspecialchars($msg); ?></span>
  </div>
<?php endif; ?>

<?php if ($err): ?>
  <div class="card err-box">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <span><?php echo htmlspecialchars($err); ?></span>
  </div>
<?php endif; ?>

<?php $syncStatus = staff_catalog_read_sync_status(); if ($syncStatus):
  $syncWhen = strtotime($syncStatus['checked_at']);
  $syncWhen = $syncWhen ? date('d M Y, H:i', $syncWhen) : $syncStatus['checked_at'];
?>
  <div class="card <?php echo $syncStatus['ok'] ? 'ok' : 'err-box'; ?>" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
    <?php if ($syncStatus['ok']): ?>
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg>
      <span>Public catalogue in sync &mdash; <strong><?php echo (int)$syncStatus['products']; ?></strong> products live on the website, structured data included. Last checked <?php echo htmlspecialchars($syncWhen); ?>.</span>
    <?php else: ?>
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <span>Last save (<?php echo htmlspecialchars($syncWhen); ?>) left the website out of step: <?php echo htmlspecialchars(implode(' ', $syncStatus['problems'])); ?></span>
    <?php endif; ?>
    <form method="post" action="marketing.php?tab=catalog" style="margin-left:auto;">
      <?php echo staff_csrf_field(); ?>
      <input type="hidden" name="action" value="resync_catalog">
      <button type="submit" class="btn" style="background:<?php echo $syncStatus['ok'] ? 'var(--sp-primary-dark)' : '#B45309'; ?>; color:#FFFFFF; border:none; padding:8px 14px; border-radius:8px; font-size:12.5px; font-weight:600; cursor:pointer;">Re-sync website</button>
    </form>
  </div>
<?php endif; ?>

<!-- Desk Overview Hero Banner -->
<div class="desk-hero-banner">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; position:relative; z-index:1;">
    <div>
      <div style="text-transform:uppercase; font-size:11px; letter-spacing:0.1em; opacity:0.85; font-weight:700; margin-bottom:6px;">
        Commercial Desk &bull; Sales &amp; Business Development
      </div>
      <h1 style="margin:0 0 4px; font-size:24px; color:#FFFFFF;">Marketing &amp; Commercial Operations Hub</h1>
      <p style="margin:0; opacity:0.9; font-size:13px; color:#E2E8F0; max-width:720px;">
        Live intake stream for CDMO proposals, multi-ton API inquiries, RFQ carts, and pharmaceutical catalog management.
      </p>
    </div>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <?php if ($currentTab === 'leads'): ?>
        <a href="marketing.php?tab=leads&export=leads_csv" class="btn" style="background:#FFFFFF; color:var(--sp-primary-dark); font-weight:700; font-size:12.5px; box-shadow:0 4px 12px rgba(0,0,0,0.15);">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
          Export Leads CSV
        </a>
        <a href="../cmo-cdmo.html" target="_blank" rel="noopener" class="btn" style="background:rgba(255,255,255,0.14); color:#FFFFFF; border:1px solid rgba(255,255,255,0.25); font-weight:600; font-size:12.5px;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/></svg>
          CDMO Portal
        </a>
      <?php else: ?>
        <a href="#productForm" class="btn" style="background:#FFFFFF; color:var(--sp-primary-dark); font-weight:700; font-size:12.5px; box-shadow:0 4px 12px rgba(0,0,0,0.15);">
          + Register Product
        </a>
        <a href="../products.html" target="_blank" rel="noopener" class="btn" style="background:rgba(255,255,255,0.14); color:#FFFFFF; border:1px solid rgba(255,255,255,0.25); font-weight:600; font-size:12.5px;">
          View Public Catalog
        </a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Primary Sub-Desk Switcher Tabs -->
<div style="display:inline-flex; background:#E2E8F0; padding:4px; border-radius:10px; gap:4px; margin-bottom:22px; flex-wrap:wrap;">
  <a href="marketing.php?tab=leads" class="btn" style="<?php echo $currentTab === 'leads' ? 'background:var(--sp-primary); color:#FFFFFF; font-weight:600; box-shadow:0 1px 3px rgba(0,0,0,0.1);' : 'background:transparent; color:#475569; font-weight:500; border:none; box-shadow:none;'; ?> font-size:12.5px; border-radius:8px; padding:7px 14px;">
    <span>Commercial Inquiries &amp; Leads</span>
    <span style="background:<?php echo $currentTab === 'leads' ? 'rgba(255,255,255,0.25)' : '#CBD5E1'; ?>; color:<?php echo $currentTab === 'leads' ? '#FFFFFF' : '#334155'; ?>; padding:1px 7px; border-radius:10px; font-size:11px; margin-left:4px;"><?php echo $leadStats['total']; ?></span>
  </a>
  <a href="marketing.php?tab=catalog" class="btn" style="<?php echo $currentTab === 'catalog' ? 'background:var(--sp-primary); color:#FFFFFF; font-weight:600; box-shadow:0 1px 3px rgba(0,0,0,0.1);' : 'background:transparent; color:#475569; font-weight:500; border:none; box-shadow:none;'; ?> font-size:12.5px; border-radius:8px; padding:7px 14px;">
    <span>Product Catalog Manager</span>
    <span style="background:<?php echo $currentTab === 'catalog' ? 'rgba(255,255,255,0.25)' : '#CBD5E1'; ?>; color:<?php echo $currentTab === 'catalog' ? '#FFFFFF' : '#334155'; ?>; padding:1px 7px; border-radius:10px; font-size:11px; margin-left:4px;"><?php echo count($data['items']); ?></span>
  </a>
  <a href="marketing.php?tab=cards" class="btn" style="<?php echo $currentTab === 'cards' ? 'background:var(--sp-primary); color:#FFFFFF; font-weight:600; box-shadow:0 1px 3px rgba(0,0,0,0.1);' : 'background:transparent; color:#475569; font-weight:500; border:none; box-shadow:none;'; ?> font-size:12.5px; border-radius:8px; padding:7px 14px;">
    <span>Homepage &amp; Products Page Cards</span>
    <span style="background:<?php echo $currentTab === 'cards' ? 'rgba(255,255,255,0.25)' : '#CBD5E1'; ?>; color:<?php echo $currentTab === 'cards' ? '#FFFFFF' : '#334155'; ?>; padding:1px 7px; border-radius:10px; font-size:11px; margin-left:4px;"><?php echo count($prodCards); ?></span>
  </a>
</div>

<?php if ($currentTab === 'leads'): ?>
  <!-- ======================================================================= -->
  <!-- TAB 1: COMMERCIAL INQUIRIES & LEADS STREAM                              -->
  <!-- ======================================================================= -->

  <!-- Lead Metrics Cards -->
  <div class="row-4" style="margin-bottom: 22px;">
    <div class="stat-card">
      <div class="stat-label">Total Received Leads</div>
      <div class="stat-num"><?php echo $leadStats['total']; ?></div>
      <div class="stat-sub">All incoming website channels</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">CDMO &amp; CDA Proposals</div>
      <div class="stat-num" style="color: #D97706;"><?php echo $leadStats['cdmo']; ?></div>
      <div class="stat-sub">Custom synthesis &amp; scale-up</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Product RFQs &amp; Carts</div>
      <div class="stat-num" style="color: #2563EB;"><?php echo $leadStats['rfq']; ?></div>
      <div class="stat-sub">Commercial molecules &amp; sourcing</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Bot &amp; Regional Inquiries</div>
      <div class="stat-num" style="color: #7C3AED;"><?php echo $leadStats['bot'] + $leadStats['regional']; ?></div>
      <div class="stat-sub"><?php echo $leadStats['bot']; ?> bot RFQs &bull; <?php echo $leadStats['regional']; ?> regional</div>
    </div>
  </div>

  <!-- Leads Table Card -->
  <div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:12px;">
      <div>
        <h2 style="margin:0; font-size:18px;">Incoming Client Leads Registry (<span id="visibleLeadsCount"><?php echo count($unifiedLeads); ?></span> / <?php echo count($unifiedLeads); ?>)</h2>
        <div style="font-size:12.5px; color:var(--sp-text-muted); margin-top:2px;">
          Filter by channel, search by client, company, or molecule, and inspect technical dossiers.
        </div>
      </div>
    </div>

    <!-- Channel Filter Pills -->
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px;">
      <button type="button" class="cat-pill is-active" data-lead-filter="all">All Channels (<?php echo $leadStats['total']; ?>)</button>
      <button type="button" class="cat-pill" data-lead-filter="cdmo">CDMO Proposals (<?php echo $leadStats['cdmo']; ?>)</button>
      <button type="button" class="cat-pill" data-lead-filter="rfq">Product RFQs (<?php echo $leadStats['rfq']; ?>)</button>
      <button type="button" class="cat-pill" data-lead-filter="bot">AI Assistant Bot (<?php echo $leadStats['bot']; ?>)</button>
      <button type="button" class="cat-pill" data-lead-filter="regional">Regional Portals (<?php echo $leadStats['regional']; ?>)</button>
      <button type="button" class="cat-pill" data-lead-filter="contact">General Contact (<?php echo $leadStats['contact']; ?>)</button>
    </div>

    <!-- Search Input -->
    <div class="table-search-bar" style="margin-bottom:16px;">
      <input type="text" id="leadSearchInput" placeholder="Quick search by buyer name, email, company, molecule, or reference ID..." style="width: 100%; max-width: 520px;">
    </div>

    <div class="table-container">
    <table id="leadsTable">
      <thead>
        <tr>
          <th>Reference &amp; Date</th>
          <th>Lead Channel</th>
          <th>Buyer / Company</th>
          <th>Product / Molecule</th>
          <th>Quantity &amp; Specs</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($unifiedLeads as $l):
        $type = $l['type'] ?? 'Inquiry';
        $lowType = strtolower($type);
        $channelKey = 'contact';
        $badgeClass = 'badge-contact';
        if (strpos($lowType, 'cdmo') !== false) { $channelKey = 'cdmo'; $badgeClass = 'badge-cdmo'; }
        elseif (strpos($lowType, 'virtual') !== false || strpos($lowType, 'bot') !== false) { $channelKey = 'bot'; $badgeClass = 'badge-bot'; }
        elseif (strpos($lowType, 'regional') !== false) { $channelKey = 'regional'; $badgeClass = 'badge-regional'; }
        elseif (strpos($lowType, 'rfq') !== false || strpos($lowType, 'product') !== false) { $channelKey = 'rfq'; $badgeClass = 'badge-rfq'; }

        $phone = preg_replace('/[^0-9+]/', '', $l['phone'] ?? '');
        $email = $l['email'] ?? '';
        $name = $l['name'] ?? 'Prospective Client';
        $comp = $l['company'] ?? ($l['organisation'] ?? 'Organization');
        $prod = $l['product'] ?? ($l['productName'] ?? ($l['molecule'] ?? 'Multiple Active Substances'));
        $qty = $l['quantity'] ?? ($l['qty'] ?? ($l['quantityRequired'] ?? '—'));
        $desc = $l['description'] ?? ($l['message'] ?? '');
        $leadId = $l['id'] ?? 'VP-LEAD';
      ?>
        <tr data-channel="<?php echo $channelKey; ?>">
          <td>
            <code style="background:#F1F5F9; font-weight:700; color:#0F172A; padding:2px 6px; border-radius:4px; font-size:11.5px;"><?php echo htmlspecialchars($leadId); ?></code>
            <div style="font-size:11.5px; color:#64748B; margin-top:3px;"><?php echo htmlspecialchars($l['date'] ?? 'Recent'); ?></div>
          </td>
          <td>
            <span class="lead-type-badge <?php echo $badgeClass; ?>">
              <?php echo htmlspecialchars($type); ?>
            </span>
          </td>
          <td>
            <div style="font-weight:700; color:#0F172A; font-size:13.5px;"><?php echo htmlspecialchars($name); ?></div>
            <div style="font-size:12px; color:#475569;"><?php echo htmlspecialchars($comp); ?></div>
            <div style="font-size:11.5px; color:#64748B; margin-top:2px;">
              <a href="mailto:<?php echo htmlspecialchars($email); ?>" style="color:#0E8F6C; text-decoration:none;"><?php echo htmlspecialchars($email); ?></a>
              <?php if (!empty($l['phone'])): ?>
                &bull; <?php echo htmlspecialchars($l['phone']); ?>
              <?php endif; ?>
            </div>
          </td>
          <td>
            <strong style="color:#0F172A; font-size:13px;"><?php echo htmlspecialchars($prod); ?></strong>
            <?php if (!empty($l['category'])): ?>
              <div style="font-size:11px; color:#64748B;"><?php echo htmlspecialchars($l['category']); ?></div>
            <?php endif; ?>
          </td>
          <td>
            <div style="font-size:12.5px; font-weight:600; color:#0F172A;"><?php echo htmlspecialchars($qty); ?></div>
            <?php if (!empty($l['reg']) || !empty($l['spec'])): ?>
              <div style="font-size:11px; color:#64748B;"><?php echo htmlspecialchars($l['reg'] ?: $l['spec']); ?></div>
            <?php endif; ?>
          </td>
          <td style="text-align:right; white-space:nowrap;">
            <button type="button" class="btn btn-ghost" style="padding:5px 9px; font-size:11.5px;" onclick="openLeadModal(<?php echo htmlspecialchars(json_encode($l), ENT_QUOTES, 'UTF-8'); ?>)">
              📋 Dossier
            </button>
            <?php if ($email): ?>
              <a class="btn btn-ghost" style="padding:5px 8px; font-size:11.5px; color:#0E8F6C;" href="mailto:<?php echo htmlspecialchars($email); ?>?subject=<?php echo urlencode('[Vasudha Pharma Chem] Inquiry Follow-up (' . $leadId . ')'); ?>" title="Direct Email">
                ✉️ Email
              </a>
            <?php endif; ?>
            <?php if ($phone): ?>
              <a class="btn btn-ghost" style="padding:5px 8px; font-size:11.5px; color:#16A34A;" href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $phone); ?>" target="_blank" rel="noopener" title="Direct WhatsApp Chat">
                💬 WA
              </a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$unifiedLeads): ?>
        <tr><td colspan="7" style="text-align:center; padding:32px; color:#64748B;">No commercial inquiries or client leads recorded yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    </div>
  </div>

  <!-- Lead Detail & Status Update Modal -->
  <div class="vp-lead-modal-backdrop" id="leadModalBackdrop" onclick="if(event.target===this)closeLeadModal();">
    <div class="vp-lead-modal-box">
      <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:16px; border-bottom:1px solid #E2E8F0; padding-bottom:12px;">
        <div>
          <span id="modalLeadBadge" class="lead-type-badge badge-rfq" style="margin-bottom:6px;"></span>
          <h3 id="modalLeadTitle" style="margin:0; font-size:18px; color:#0F172A;">Lead Details</h3>
          <div id="modalLeadDate" style="font-size:12px; color:#64748B; margin-top:2px;"></div>
        </div>
        <button type="button" onclick="closeLeadModal();" style="background:transparent; border:none; font-size:20px; color:#64748B; cursor:pointer;">&times;</button>
      </div>

      <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px; margin-bottom:16px; font-size:13px; background:#F8FAFC; padding:14px; border-radius:10px; border:1px solid #E2E8F0;">
        <div><strong>Buyer Name:</strong> <span id="modalBuyerName"></span></div>
        <div><strong>Company / Org:</strong> <span id="modalCompany"></span></div>
        <div><strong>Work Email:</strong> <span id="modalEmail"></span></div>
        <div><strong>Direct Phone:</strong> <span id="modalPhone"></span></div>
        <div><strong>Product Requested:</strong> <span id="modalProduct"></span></div>
        <div><strong>Batch Quantity:</strong> <span id="modalQty"></span></div>
      </div>

      <div style="margin-bottom:16px;">
        <label style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.04em; display:block; margin-bottom:6px;">Technical Dossier / Campaign Scope</label>
        <div id="modalDescription" style="background:#FFFFFF; border:1px solid #E2E8F0; border-radius:10px; padding:14px; font-size:13px; line-height:1.55; max-height:290px; overflow-y:auto; color:#1E293B;"></div>
      </div>

      <div style="display:flex; justify-content:flex-end;">
        <button type="button" onclick="closeLeadModal();" class="btn btn-ghost" style="font-size:12.5px;">Close</button>
      </div>
    </div>
  </div>

  <script>
  // Filter & Search Logic for Leads
  (function() {
    const searchInput = document.getElementById('leadSearchInput');
    const filterPills = document.querySelectorAll('[data-lead-filter]');
    const table = document.getElementById('leadsTable');
    const visibleCountEl = document.getElementById('visibleLeadsCount');
    if (!table) return;

    const rows = Array.from(table.querySelectorAll('tbody tr'));
    let activeChannel = 'all';

    function applyFilters() {
      const term = (searchInput ? searchInput.value : '').toLowerCase().trim();
      let visible = 0;

      rows.forEach(r => {
        if (r.querySelector('td[colspan]')) return;
        const rChannel = (r.getAttribute('data-channel') || '').trim();
        const channelMatch = (activeChannel === 'all' || rChannel === activeChannel);
        const textMatch = !term || r.textContent.toLowerCase().includes(term);

        if (channelMatch && textMatch) {
          r.style.display = '';
          visible++;
        } else {
          r.style.display = 'none';
        }
      });

      if (visibleCountEl) visibleCountEl.textContent = visible;
    }

    filterPills.forEach(pill => {
      pill.addEventListener('click', function() {
        filterPills.forEach(p => p.classList.remove('is-active'));
        this.classList.add('is-active');
        activeChannel = this.getAttribute('data-lead-filter') || 'all';
        applyFilters();
      });
    });

    if (searchInput) {
      searchInput.addEventListener('input', applyFilters);
    }
  })();

  function openLeadModal(lead) {
    if (!lead) return;
    document.getElementById('modalLeadBadge').textContent = lead.type || 'Commercial Inquiry';
    document.getElementById('modalLeadTitle').textContent = (lead.product || lead.productName || lead.company || 'Inquiry') + ' (' + (lead.id || '') + ')';
    document.getElementById('modalLeadDate').textContent = 'Received on ' + (lead.date || 'Recent');
    document.getElementById('modalBuyerName').textContent = lead.name || 'Not provided';
    document.getElementById('modalCompany').textContent = lead.company || lead.organisation || 'Not provided';
    document.getElementById('modalEmail').textContent = lead.email || 'Not provided';
    document.getElementById('modalPhone').textContent = lead.phone || 'Not provided';
    document.getElementById('modalProduct').textContent = lead.product || lead.productName || 'General Sourcing';
    document.getElementById('modalQty').textContent = lead.quantity || lead.qty || lead.quantityRequired || 'Not specified';

    var descEl = document.getElementById('modalDescription');
    descEl.innerHTML = '';

    function makeFieldBox(label, val, fullWidth) {
      var box = document.createElement('div');
      box.style.cssText = 'background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:8px 10px;' + (fullWidth ? 'grid-column:1 / -1;' : '');
      var lbl = document.createElement('div');
      lbl.style.cssText = 'font-size:10.5px; font-weight:700; color:#64748B; text-transform:uppercase; letter-spacing:0.04em; margin-bottom:2px;';
      lbl.textContent = label;
      var v = document.createElement('div');
      v.style.cssText = 'font-size:13px; font-weight:600; color:#0F172A; line-height:1.45;';
      v.textContent = val;
      box.appendChild(lbl);
      box.appendChild(v);
      return box;
    }

    var fieldsGrid = document.createElement('div');
    fieldsGrid.style.cssText = 'display:grid; grid-template-columns:1fr 1fr; gap:8px;';

    // Top-level structured metadata if not already in summary box
    if (lead.category || lead.productCategory) fieldsGrid.appendChild(makeFieldBox('Category', lead.category || lead.productCategory));
    if (lead.cas) fieldsGrid.appendChild(makeFieldBox('CAS Number', lead.cas));
    if (lead.reg || lead.regulatoryStatus) fieldsGrid.appendChild(makeFieldBox('Regulatory / Grade', lead.reg || lead.regulatoryStatus));
    if (lead.ther) fieldsGrid.appendChild(makeFieldBox('Therapeutic Area', lead.ther));
    if (lead.country) fieldsGrid.appendChild(makeFieldBox('Country / Region', lead.country));
    if (lead.designation) fieldsGrid.appendChild(makeFieldBox('Designation', lead.designation));

    var rawText = String(lead.description || lead.message || '').trim();
    var lines = rawText ? rawText.split(/\r?\n/) : [];
    var extraParagraphs = [];
    var parsedItems = [];

    lines.forEach(function(line) {
      var t = line.trim();
      if (!t || /^===.*===$/.test(t) || /^CONSOLIDATED MULTI-PRODUCT RFQ/i.test(t)) return;
      var numMatch = t.match(/^\d+\.\s+(.+)$/);
      if (numMatch) {
        parsedItems.push(numMatch[1]);
        return;
      }
      var kvMatch = t.match(/^([A-Za-z0-9 &\/\-]{2,36}):\s+(.+)$/);
      if (kvMatch) {
        var key = kvMatch[1].trim();
        var val = kvMatch[2].trim();
        var isLong = val.length > 75 || /requirement|note|message|scope/i.test(key);
        fieldsGrid.appendChild(makeFieldBox(key, val, isLong));
      } else {
        extraParagraphs.push(t);
      }
    });

    if (fieldsGrid.children.length > 0) {
      descEl.appendChild(fieldsGrid);
    }

    // Render multi-product items if present
    var itemList = (Array.isArray(lead.items) && lead.items.length > 0) ? lead.items : null;
    if (itemList || parsedItems.length > 0) {
      var prodWrap = document.createElement('div');
      prodWrap.style.cssText = 'margin-top:10px; border:1px solid #E2E8F0; border-radius:8px; overflow:hidden;';
      var prodHead = document.createElement('div');
      prodHead.style.cssText = 'background:#F1F5F9; padding:7px 10px; font-size:11px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.04em;';
      prodHead.textContent = 'Requested Products Breakdown';
      prodWrap.appendChild(prodHead);
      if (itemList) {
        itemList.forEach(function(it) {
          var row = document.createElement('div');
          row.style.cssText = 'display:flex; justify-content:space-between; gap:10px; padding:7px 10px; border-top:1px solid #F1F5F9; font-size:12.5px;';
          var left = document.createElement('span');
          left.style.fontWeight = '600';
          left.textContent = (it.name || 'Product') + (it.cas ? ' (CAS ' + it.cas + ')' : '');
          var right = document.createElement('span');
          right.style.cssText = 'color:#0A7356; font-weight:700; white-space:nowrap;';
          right.textContent = it.qty || '';
          row.appendChild(left);
          row.appendChild(right);
          prodWrap.appendChild(row);
        });
      } else {
        parsedItems.forEach(function(txt) {
          var row = document.createElement('div');
          row.style.cssText = 'padding:7px 10px; border-top:1px solid #F1F5F9; font-size:12.5px; color:#0F172A;';
          row.textContent = txt;
          prodWrap.appendChild(row);
        });
      }
      descEl.appendChild(prodWrap);
    }

    if (extraParagraphs.length > 0) {
      var msgBox = document.createElement('div');
      msgBox.style.cssText = (descEl.children.length > 0 ? 'margin-top:10px; ' : '') + 'background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:10px 12px; font-size:13px; color:#1E293B; line-height:1.55;';
      msgBox.textContent = extraParagraphs.join(' ');
      descEl.appendChild(msgBox);
    }

    if (descEl.children.length === 0) {
      descEl.textContent = 'No additional technical notes provided.';
    }

    document.getElementById('leadModalBackdrop').style.display = 'flex';
  }

  function closeLeadModal() {
    document.getElementById('leadModalBackdrop').style.display = 'none';
  }
  </script>

<?php elseif ($currentTab === 'catalog'): ?>
  <!-- ======================================================================= -->
  <!-- TAB 2: PRODUCT PORTFOLIO & CATALOG MANAGER                              -->
  <!-- ======================================================================= -->

  <!-- Category Metrics Overview -->
  <div class="row-4" style="margin-bottom: 22px;">
    <div class="stat-card">
      <div class="stat-label">Total Portfolio</div>
      <div class="stat-num"><?php echo $counts['All']; ?></div>
      <div class="stat-sub">Commercial &amp; Pipeline</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">APIs (Active)</div>
      <div class="stat-num" style="color: #059669;"><?php echo $counts['APIs'] ?? 0; ?></div>
      <div class="stat-sub">Commercial APIs</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Intermediates</div>
      <div class="stat-num" style="color: #2563EB;"><?php echo $counts['Intermediates'] ?? 0; ?></div>
      <div class="stat-sub">Advanced Intermediates</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Pellets &amp; Derivatives</div>
      <div class="stat-num" style="color: #7C3AED;"><?php echo ($counts['Pellets'] ?? 0) + ($counts['Piperidone Derivatives'] ?? 0); ?></div>
      <div class="stat-sub">Pellets &amp; Piperidones</div>
    </div>
  </div>

  <!-- Product Table Card -->
  <div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:12px;">
      <div>
        <h2 style="margin:0; font-size:18px;">Product Registry &amp; Directory (<span id="visibleCount"><?php echo count($data['items']); ?></span> / <?php echo count($data['items']); ?>)</h2>
        <div style="font-size:12.5px; color:var(--sp-text-muted); margin-top:2px;">
          Filter by category, search by chemical name or CAS #, and click Edit to update any product.
        </div>
      </div>
    </div>

    <!-- Interactive Category Filter Pills -->
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px;">
      <button type="button" class="cat-pill is-active" data-cat="all">All (<?php echo $counts['All']; ?>)</button>
      <button type="button" class="cat-pill" data-cat="APIs">APIs (<?php echo $counts['APIs'] ?? 0; ?>)</button>
      <button type="button" class="cat-pill" data-cat="Intermediates">Intermediates (<?php echo $counts['Intermediates'] ?? 0; ?>)</button>
      <button type="button" class="cat-pill" data-cat="Pellets">Pellets (<?php echo $counts['Pellets'] ?? 0; ?>)</button>
      <button type="button" class="cat-pill" data-cat="Piperidone Derivatives">Piperidone (<?php echo $counts['Piperidone Derivatives'] ?? 0; ?>)</button>
      <button type="button" class="cat-pill" data-cat="Under Development">Pipeline / Dev (<?php echo $counts['Under Development'] ?? 0; ?>)</button>
    </div>

    <!-- Search Input -->
    <div class="table-search-bar" style="margin-bottom: 16px; position: relative; max-width: 480px;">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); pointer-events: none;"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
      <input type="text" id="productSearchInput" placeholder="Quick search by product name, CAS #, therapeutic use, or specs..." style="width: 100%; padding: 9px 14px 9px 36px; border: 1px solid var(--sp-border); border-radius: 8px; font-size: 13px; background: #FAFAFA;">
    </div>

    <!-- Synchronized Top Horizontal Scrollbar -->
    <div class="top-scrollbar-container" id="topScrollbarContainer" style="margin-bottom: 10px;">
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; font-size: 11.5px; color: #64748B;">
        <span style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 8L22 12L18 16"/><path d="M6 8L2 12L6 16"/><line x1="2" y1="12" x2="22" y2="12"/></svg>
          <span>Top Horizontal Scrollbar:</span>
          <span style="font-weight: 400; color: #94A3B8;">(Drag bar or click buttons to quickly view Specifications, DMF Status &amp; Action controls)</span>
        </span>
        <div style="display: flex; gap: 6px;">
          <button type="button" class="btn btn-ghost" onclick="scrollTableTo('left')" style="padding: 2px 9px; font-size: 11px; height: 24px; line-height: 1; border-radius: 4px;">◄ Scroll Left</button>
          <button type="button" class="btn btn-ghost" onclick="scrollTableTo('right')" style="padding: 2px 9px; font-size: 11px; height: 24px; line-height: 1; border-radius: 4px; color: #0E8F6C; font-weight: 700; border-color: #A7F3D0; background: #ECFDF5;">Scroll to Actions ►</button>
        </div>
      </div>
      <div class="top-scrollbar-wrap" id="topScrollbarWrap">
        <div class="top-scrollbar-inner" id="topScrollbarInner"></div>
      </div>
    </div>

    <div class="table-container" id="marketingTableContainer">
      <table class="catalog-table" id="marketingTable">
        <thead>
          <tr>
            <th style="width: 140px; white-space: nowrap;">Code / ID</th>
            <th style="min-width: 170px; white-space: nowrap;">Product Name</th>
            <th style="width: 100px; white-space: nowrap;">Category</th>
            <th style="width: 115px; white-space: nowrap;">CAS #</th>
            <th style="min-width: 140px; white-space: nowrap;">Therapeutic Segment</th>
            <th style="min-width: 130px; white-space: nowrap;">Specifications</th>
            <th style="min-width: 140px; white-space: nowrap;">DMF Status</th>
            <th style="width: 95px; text-align: center; white-space: nowrap;">Status</th>
            <th style="width: 130px; text-align: right; white-space: nowrap;">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($data['items'] as $it): 
          $isActive = ($it['status'] ?? 'active') === 'active';
          $cat = $it['category'] ?? 'APIs';
          $catBadgeClass = 'badge-cat-def';
          if ($cat === 'APIs') $catBadgeClass = 'badge-cat-api';
          elseif ($cat === 'Intermediates') $catBadgeClass = 'badge-cat-int';
          elseif ($cat === 'Pellets') $catBadgeClass = 'badge-cat-pel';
          elseif ($cat === 'Piperidone Derivatives') $catBadgeClass = 'badge-cat-pip';
          elseif ($cat === 'Under Development') $catBadgeClass = 'badge-cat-dev';
        ?>
          <tr data-cat="<?php echo htmlspecialchars($cat); ?>">
            <td><span class="col-code"><?php echo htmlspecialchars($it['id']); ?></span></td>
            <td>
              <strong class="col-name"><?php echo htmlspecialchars($it['name']); ?></strong>
              <?php if (!empty($it['note'])): ?>
                <div style="font-size:11px; color:#64748B; margin-top:2px;">📝 <?php echo htmlspecialchars($it['note']); ?></div>
              <?php endif; ?>
            </td>
            <td><span class="badge-cat <?php echo $catBadgeClass; ?>"><?php echo htmlspecialchars($cat); ?></span></td>
            <td><span class="col-cas"><?php echo htmlspecialchars($it['cas_no'] ?? '—'); ?></span></td>
            <td><span class="col-therapeutic"><?php echo htmlspecialchars($it['therapeutic'] ?? '—'); ?></span></td>
            <td><span class="col-spec"><?php echo htmlspecialchars($it['specifications'] ?? 'IP/USP/BP'); ?></span></td>
            <td><span class="col-dmf"><?php echo htmlspecialchars($it['dmf_status'] ?? 'Available'); ?></span></td>
            <td style="text-align:center;">
              <span class="<?php echo $isActive ? 'badge-status-active' : 'badge-status-pipeline'; ?>">
                <?php echo $isActive ? '● Active' : '○ Pipeline'; ?>
              </span>
            </td>
            <td class="actions-cell">
              <a class="btn-action-edit" href="marketing.php?tab=catalog&edit=<?php echo urlencode($it['id']); ?>#productForm">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                <span>Edit</span>
              </a>
              <form method="post" action="marketing.php?tab=catalog" style="display:inline">
                <?php echo staff_csrf_field(); ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($it['id']); ?>">
                <button class="btn-action-delete" type="submit" onclick="return confirm('Remove product <?php echo htmlspecialchars($it['name']); ?>?');">
                  <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                  <span>Delete</span>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$data['items']): ?>
          <tr><td colspan="9" style="text-align:center; padding:24px; color:#64748B;">No products found in portfolio registry.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Add / Edit Product Form Card -->
  <div class="card" id="productForm" style="<?php echo $edit ? 'border: 2px solid var(--sp-primary); background: #FAFDFB;' : ''; ?>">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; flex-wrap:wrap; gap:8px;">
      <div>
        <h2 style="margin:0; font-size:18px;">
          <?php if ($edit): ?>
            ✏️ Edit Product: <span style="color:var(--sp-primary-dark);"><?php echo htmlspecialchars($edit['name']); ?></span>
          <?php else: ?>
            ➕ Register New Product / Molecule
          <?php endif; ?>
        </h2>
        <div style="font-size:12.5px; color:var(--sp-text-muted); margin-top:2px;">
          <?php echo $edit ? 'Update specifications, CAS numbers, commercial status, or regulatory filings below.' : 'Add a new API, intermediate, pellet, or pipeline molecule to the marketing catalogue.'; ?>
        </div>
      </div>
      <?php if ($edit): ?>
        <a class="btn btn-ghost" href="marketing.php?tab=catalog" style="font-size:12.5px; color:var(--sp-text-muted);">✖ Cancel Edit</a>
      <?php endif; ?>
    </div>

    <form method="post" action="marketing.php?tab=catalog">
      <?php echo staff_csrf_field(); ?>
      <input type="hidden" name="action" value="save_item">

      <div class="row">
        <div>
          <label>Product Code / ID</label>
          <input name="id" value="<?php echo htmlspecialchars($edit['id'] ?? ''); ?>" placeholder="e.g. PR-API-001 (leave blank to auto-generate)" <?php echo $edit ? 'readonly style="background:#F1F5F9;"' : ''; ?>>
        </div>
        <div>
          <label>Commercial Status</label>
          <select name="status">
            <option value="active" <?php echo (($edit['status'] ?? 'active')==='active')?'selected':''; ?>>Active Commercial Supply</option>
            <option value="pipeline" <?php echo (($edit['status'] ?? '')==='pipeline')?'selected':''; ?>>Under Development / Pipeline</option>
            <option value="evaluation" <?php echo (($edit['status'] ?? '')==='evaluation')?'selected':''; ?>>Feasibility Evaluation</option>
          </select>
        </div>
      </div>

      <label>Product / Chemical Name <span style="color:#DC2626;">*</span></label>
      <input name="name" required value="<?php echo htmlspecialchars($edit['name'] ?? ''); ?>" placeholder="e.g. Atorvastatin Calcium Trihydrate">

      <div class="row-3">
        <div>
          <label>Category</label>
          <select name="category">
            <?php
              $cats = ["APIs", "Intermediates", "Pellets", "Piperidone Derivatives", "Under Development", "Custom Synthesis / CDMO"];
              $curCat = $edit["category"] ?? "APIs";
              foreach ($cats as $c) {
                $sel = ($curCat === $c) ? " selected" : "";
                echo "<option value=\"".htmlspecialchars($c)."\"".$sel.">".htmlspecialchars($c)."</option>";
              }
            ?>
          </select>
        </div>
        <div>
          <label>CAS Number</label>
          <input name="cas_no" value="<?php echo htmlspecialchars($edit['cas_no'] ?? ''); ?>" placeholder="e.g. 134523-03-8">
        </div>
        <div>
          <label>Therapeutic Segment</label>
          <input name="therapeutic" value="<?php echo htmlspecialchars($edit['therapeutic'] ?? ''); ?>" placeholder="e.g. Cardiovascular / Statin">
        </div>
      </div>

      <div class="row">
        <div>
          <label>Pharmacopeial Specifications</label>
          <input name="specifications" value="<?php echo htmlspecialchars($edit['specifications'] ?? 'IP / USP / BP / Ph.Eur / In-House'); ?>" placeholder="e.g. IP/USP/BP/Ph.Eur/JP">
        </div>
        <div>
          <label>DMF / Regulatory Filing Status</label>
          <input name="dmf_status" value="<?php echo htmlspecialchars($edit['dmf_status'] ?? 'Available'); ?>" placeholder="e.g. USDMF, CEP, KDMF, EU-GMP">
        </div>
      </div>

      <div class="row" style="margin-top:10px;">
        <div>
          <label>Derivative Group <span style="font-size:11px; color:#64748B;">(For Piperidone Derivatives — drives the public catalogue filter)</span></label>
          <select name="group">
            <?php
              $pipGroups = staff_catalog_piperidone_groups();
              $curGroup = strtolower(trim($edit['group'] ?? ''));
              foreach ($pipGroups as $gKey => $gLabel) {
                if ($curGroup === strtolower($gLabel)) $curGroup = $gKey;
              }
              echo '<option value=""' . ($curGroup === '' ? ' selected' : '') . '>— Not a piperidone derivative —</option>';
              foreach ($pipGroups as $gKey => $gLabel) {
                $sel = ($curGroup === $gKey) ? ' selected' : '';
                echo '<option value="' . htmlspecialchars($gKey) . '"' . $sel . '>' . htmlspecialchars($gLabel) . '</option>';
              }
            ?>
          </select>
        </div>
      </div>

      <div class="row" style="margin-top:10px;">
        <div>
          <label>Intermediate Name <span style="font-size:11px; color:#64748B;">(For Intermediates)</span></label>
          <input name="intermediate_name" value="<?php echo htmlspecialchars($edit['intermediate_name'] ?? ''); ?>" placeholder="e.g. N-Methyl-4-chloro piperidine or Dibenzosuberone">
        </div>
        <div>
          <label>Product Code / Short Code <span style="font-size:11px; color:#64748B;">(e.g. NMP for Piperidones)</span></label>
          <input name="product_code" value="<?php echo htmlspecialchars($edit['product_code'] ?? ''); ?>" placeholder="e.g. NMP, NMHP, NP">
        </div>
      </div>

      <div class="row" style="margin-top:10px;">
        <div>
          <label>Pellet Type <span style="font-size:11px; color:#64748B;">(For Pellets &amp; MUPS)</span></label>
          <input name="pellet_type" value="<?php echo htmlspecialchars($edit['pellet_type'] ?? ''); ?>" placeholder="e.g. EC, SR, IR, MUPS">
        </div>
        <div>
          <label>Pellet Composition / Strength <span style="font-size:11px; color:#64748B;">(For Pellets &amp; MUPS)</span></label>
          <input name="composition" value="<?php echo htmlspecialchars($edit['composition'] ?? ''); ?>" placeholder="e.g. 17%, 20%, 22%, 22.5%">
        </div>
      </div>

      <label>Internal Marketing &amp; Client Note</label>
      <input name="note" value="<?php echo htmlspecialchars($edit['note'] ?? ''); ?>" placeholder="e.g. Commercial batch availability, target markets, scale...">

      <p style="margin-top:22px;">
        <button class="btn btn-primary" type="submit" style="padding:10px 22px; font-weight:700;">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
          <?php echo $edit ? 'Save Product Updates' : 'Register Product'; ?>
        </button>
        <?php if ($edit): ?>
          <a class="btn btn-ghost" href="marketing.php?tab=catalog" style="margin-left:8px;">Cancel</a>
        <?php endif; ?>
      </p>
    </form>
  </div>

  <script>
  function scrollTableTo(dir) {
    const tableWrap = document.getElementById('marketingTableContainer');
    if (!tableWrap) return;
    if (dir === 'right') {
      tableWrap.scrollTo({ left: tableWrap.scrollWidth, behavior: 'smooth' });
    } else {
      tableWrap.scrollTo({ left: 0, behavior: 'smooth' });
    }
  }

  // Top Scrollbar Synchronization
  (function() {
    const topWrap = document.getElementById('topScrollbarWrap');
    const topInner = document.getElementById('topScrollbarInner');
    const tableWrap = document.getElementById('marketingTableContainer');
    const table = document.getElementById('marketingTable');
    if (!topWrap || !topInner || !tableWrap || !table) return;

    function syncWidth() {
      const scrollW = table.scrollWidth;
      const clientW = tableWrap.clientWidth;
      topInner.style.width = scrollW + 'px';
      
      const topContainer = document.getElementById('topScrollbarContainer');
      if (topContainer) {
        if (scrollW <= clientW + 2) {
          topContainer.style.opacity = '0.4';
          topContainer.style.pointerEvents = 'none';
        } else {
          topContainer.style.opacity = '1';
          topContainer.style.pointerEvents = 'auto';
        }
      }
    }

    let isSyncingTop = false;
    let isSyncingTable = false;

    topWrap.addEventListener('scroll', function() {
      if (!isSyncingTop) {
        isSyncingTable = true;
        tableWrap.scrollLeft = topWrap.scrollLeft;
      }
      isSyncingTop = false;
    });

    tableWrap.addEventListener('scroll', function() {
      if (!isSyncingTable) {
        isSyncingTop = true;
        topWrap.scrollLeft = tableWrap.scrollLeft;
      }
      isSyncingTable = false;
    });

    window.addEventListener('resize', syncWidth);
    if (window.ResizeObserver) {
      const ro = new ResizeObserver(syncWidth);
      ro.observe(table);
      ro.observe(tableWrap);
    }

    syncWidth();
    setTimeout(syncWidth, 150);
    setTimeout(syncWidth, 500);

    window.syncCatalogScrollbarWidth = syncWidth;
  })();

  // Live Product Filter & Search
  (function() {
    const searchInput = document.getElementById('productSearchInput');
    const catPills = document.querySelectorAll('.cat-pill');
    const table = document.getElementById('marketingTable');
    const visibleCountEl = document.getElementById('visibleCount');
    if (!table) return;

    const rows = Array.from(table.querySelectorAll('tbody tr'));
    let activeCat = 'all';

    function applyFilters() {
      const term = (searchInput ? searchInput.value : '').toLowerCase().trim();
      let visible = 0;

      rows.forEach(r => {
        if (r.querySelector('td[colspan]')) return;
        const rowCat = (r.getAttribute('data-cat') || '').trim();
        const catMatch = (activeCat === 'all' || rowCat === activeCat);
        const textMatch = !term || r.textContent.toLowerCase().includes(term);

        if (catMatch && textMatch) {
          r.style.display = '';
          visible++;
        } else {
          r.style.display = 'none';
        }
      });

      if (visibleCountEl) visibleCountEl.textContent = visible;
      if (window.syncCatalogScrollbarWidth) window.syncCatalogScrollbarWidth();

      let noResults = table.querySelector('.search-no-results');
      if (visible === 0 && rows.length > 0) {
        if (!noResults) {
          noResults = document.createElement('tr');
          noResults.className = 'search-no-results';
          noResults.innerHTML = '<td colspan="9" style="text-align:center;padding:24px;color:#94A3B8;">No products matching your search or category filter.</td>';
          table.querySelector('tbody').appendChild(noResults);
        }
      } else if (noResults) {
        noResults.remove();
      }
    }

    catPills.forEach(pill => {
      pill.addEventListener('click', function() {
        catPills.forEach(p => p.classList.remove('is-active'));
        this.classList.add('is-active');
        activeCat = this.getAttribute('data-cat') || 'all';
        applyFilters();
      });
    });

    if (searchInput) {
      searchInput.addEventListener('input', applyFilters);
    }
  })();
  </script>
<?php endif; ?>

<?php if ($currentTab === 'cards'): ?>
  <!-- ======================================================================= -->
  <!-- TAB 3: HOMEPAGE & PRODUCTS PAGE PRODUCT CARDS                           -->
  <!-- ======================================================================= -->

  <!-- Top Hero Action Banner -->
  <div class="card" style="margin-bottom: 24px; background: linear-gradient(135deg, #F0FDF4 0%, #FFFFFF 100%); border-left: 4px solid #10B981;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
      <div>
        <div style="display:inline-flex; align-items:center; gap:6px; font-size:11px; font-weight:700; text-transform:uppercase; color:#065F46; background:#ECFDF5; border:1px solid #A7F3D0; padding:2px 8px; border-radius:12px; margin-bottom:6px;">
          <span style="display:inline-block; width:6px; height:6px; background:#10B981; border-radius:50%;"></span>
          Synchronized to Homepage &amp; Products Page
        </div>
        <h2 style="margin:0 0 4px; font-size:18px; color:#0F172A;">Homepage &amp; Products Page Product Showcase Cards</h2>
        <p style="margin:0; font-size:13px; color:#475569; max-width:760px; line-height:1.5;">
          These category cards populate the <code>.prod-grid</code> showcase on the Homepage (<code>index.html#products</code>) and the Products overview page (<code>products.html#products</code>). Any changes made to card titles, total count badges, descriptions, links, or uploaded images update both live pages simultaneously.
        </p>
      </div>

      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <button type="button" class="btn btn-primary" onclick="openAddCardModal()" style="font-weight:700; font-size:12.5px;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          + Add Category Card
        </button>

        <form method="post" style="display:inline;">
          <?php echo staff_csrf_field(); ?>
          <input type="hidden" name="action" value="resync_product_cards">
          <button type="submit" class="btn btn-ghost" style="border:1px solid #CBD5E1; font-weight:600; font-size:12px;" title="Re-sync current card registry to index.html and products.html">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
            Re-sync Live Pages
          </button>
        </form>

        <a href="../index.html#products" target="_blank" rel="noopener" class="btn btn-ghost" style="border:1px solid #CBD5E1; font-size:12px; font-weight:600;">
          Homepage &rarr;
        </a>
        <a href="../products.html#products" target="_blank" rel="noopener" class="btn btn-ghost" style="border:1px solid #CBD5E1; font-size:12px; font-weight:600;">
          Products Page &rarr;
        </a>
      </div>
    </div>
  </div>

  <!-- Cards Grid Showcase -->
  <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap:20px; margin-bottom:30px;">
    <?php foreach ($prodCards as $idx => $card): ?>
      <div class="card" style="display:flex; flex-direction:column; justify-content:space-between; padding:18px; border:1px solid var(--sp-border); border-radius:12px; box-shadow:var(--sp-shadow-xs); transition:all 0.2s ease;">
        <div>
          <!-- Card Header & Badge -->
          <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px; gap:10px;">
            <div>
              <span style="font-size:11px; font-weight:700; color:#64748B; text-transform:uppercase; letter-spacing:0.05em;">#<?php echo ($idx + 1); ?> &bull; <code><?php echo htmlspecialchars($card['id']); ?></code></span>
              <h3 style="margin:2px 0 0; font-size:17px; color:var(--sp-primary); font-weight:700;"><?php echo htmlspecialchars($card['title']); ?></h3>
            </div>
            <?php if (!empty($card['total'])): ?>
              <span style="background:#ECFDF5; color:#065F46; border:1px solid #A7F3D0; font-size:11.5px; font-weight:700; padding:3px 9px; border-radius:20px; white-space:nowrap;">
                <?php echo htmlspecialchars($card['total']); ?>
              </span>
            <?php endif; ?>
          </div>

          <!-- Media Preview (Image & Video) -->
          <div style="position:relative; height:160px; border-radius:8px; overflow:hidden; background:#0F172A; margin-bottom:12px; border:1px solid #E2E8F0;">
            <img src="../<?php echo htmlspecialchars($card['image']); ?>" alt="<?php echo htmlspecialchars($card['title']); ?>" style="width:100%; height:100%; object-fit:cover;">
            <?php if (!empty($card['video'])): ?>
              <span style="position:absolute; top:8px; right:8px; background:rgba(0,0,0,0.7); color:#fff; font-size:10.5px; font-weight:600; padding:2px 8px; border-radius:4px; backdrop-filter:blur(4px); display:flex; align-items:center; gap:4px;">
                <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                Video Loop
              </span>
            <?php endif; ?>
            <div style="position:absolute; bottom:6px; left:8px; font-size:10.5px; color:#FFFFFF; background:rgba(0,0,0,0.6); padding:2px 6px; border-radius:4px; max-width:90%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-family:'JetBrains Mono', monospace;">
              <?php echo htmlspecialchars($card['image']); ?>
            </div>
          </div>

          <!-- Description Text -->
          <p style="margin:0 0 12px; font-size:12.5px; color:var(--sp-text-muted); line-height:1.55; min-height:58px;">
            <?php echo htmlspecialchars($card['desc']); ?>
          </p>

          <!-- Link & Button Preview -->
          <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; padding:6px 10px; font-size:11.5px; margin-bottom:14px; display:flex; justify-content:space-between; align-items:center;">
            <span style="color:#64748B;">Target: <strong style="color:#0F172A; font-family:'JetBrains Mono', monospace;"><?php echo htmlspecialchars($card['link']); ?></strong></span>
            <span style="color:var(--sp-primary); font-weight:700;"><?php echo htmlspecialchars($card['btn_text'] ?? 'View &rarr;'); ?></span>
          </div>
        </div>

        <!-- Action Buttons -->
        <div style="display:flex; gap:8px; border-top:1px solid #F1F5F9; padding-top:12px;">
          <button type="button" class="btn btn-primary" style="flex:2; font-size:12px; font-weight:600; justify-content:center;" onclick='openEditCardModal(<?php echo json_encode($card, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES); ?>)'>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            Edit Details &amp; Image
          </button>

          <form method="post" onsubmit="return confirm('Delete product card \'<?php echo addslashes($card['title']); ?>\' from Homepage &amp; Products page?');" style="flex:1;">
            <?php echo staff_csrf_field(); ?>
            <input type="hidden" name="action" value="delete_product_card">
            <input type="hidden" name="card_id" value="<?php echo htmlspecialchars($card['id']); ?>">
            <button class="btn btn-danger" type="submit" style="width:100%; font-size:12px; font-weight:600; justify-content:center; padding:7px 10px;">
              Remove
            </button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Edit Product Card Modal -->
  <div id="editCardModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.65); z-index:9999; align-items:center; justify-content:center; padding:20px; backdrop-filter:blur(3px);">
    <div class="card" style="max-width:580px; width:100%; box-shadow:var(--sp-shadow-lg); position:relative; border-radius:12px; background:#fff; padding:24px; max-height:90vh; overflow-y:auto;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid #E2E8F0; padding-bottom:12px;">
        <div>
          <h3 style="margin:0; font-size:17px; color:#0F172A; font-weight:700;">Edit Product Category Card</h3>
          <span style="font-size:12px; color:#64748B;">Updates synchronously to Homepage and Products page</span>
        </div>
        <button type="button" onclick="closeEditCardModal()" style="background:none; border:none; font-size:24px; cursor:pointer; color:#64748B; line-height:1;">&times;</button>
      </div>

      <form method="post" enctype="multipart/form-data">
        <?php echo staff_csrf_field(); ?>
        <input type="hidden" name="action" value="save_product_card">
        <input type="hidden" name="card_id" id="editCardId" value="">

        <div class="row" style="margin-bottom:12px;">
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Category Title *</label>
            <input type="text" name="title" id="editCardTitle" required style="width:100%;">
          </div>
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Total Count / Badge (optional)</label>
            <input type="text" name="total" id="editCardTotal" placeholder="e.g. Total: 55" style="width:100%;">
          </div>
        </div>

        <div style="margin-bottom:12px;">
          <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Description Paragraph</label>
          <textarea name="desc" id="editCardDesc" rows="3" style="width:100%; min-height:80px;"></textarea>
        </div>

        <!-- Image Upload & Path Section -->
        <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:14px; margin-bottom:14px;">
          <label style="font-weight:700; font-size:12.5px; color:#006039; display:flex; align-items:center; gap:6px; margin-top:0;">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            Card Image (Upload New or Choose Asset)
          </label>
          <div style="display:flex; gap:14px; align-items:center; margin-top:8px;">
            <img id="editCardImgPreview" src="" alt="Preview" style="width:90px; height:60px; object-fit:cover; border-radius:6px; border:1px solid #CBD5E1; background:#fff;">
            <div style="flex:1;">
              <span style="font-size:11px; font-weight:600; color:#475569; display:block; margin-bottom:3px;">Upload replacement file:</span>
              <input type="file" name="card_image_file" accept="image/jpeg,image/png,image/webp,image/gif" style="font-size:12px; width:100%;">
            </div>
          </div>
          <div style="margin-top:10px;">
            <span style="font-size:11px; font-weight:600; color:#475569; display:block; margin-bottom:3px;">Or existing asset path:</span>
            <input type="text" name="image_path" id="editCardImagePath" placeholder="e.g. assets/products/api_motion.jpg" style="width:100%; font-family:'JetBrains Mono', monospace; font-size:12px;">
          </div>
        </div>

        <div class="row" style="margin-bottom:14px;">
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Target Anchor / Link URL</label>
            <input type="text" name="link" id="editCardLink" placeholder="e.g. apis.html#apis" style="width:100%;">
          </div>
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Button / CTA Label</label>
            <input type="text" name="btn_text" id="editCardBtnText" placeholder="e.g. View APIs &rarr;" style="width:100%;">
          </div>
        </div>

        <div style="margin-bottom:16px;">
          <label style="font-weight:700; font-size:12px; color:#64748B;">Optional Video Loop URL / Path</label>
          <input type="text" name="video_path" id="editCardVideoPath" placeholder="e.g. assets/products/api_motion.mp4" style="width:100%; font-family:'JetBrains Mono', monospace; font-size:11.5px;">
        </div>

        <div style="display:flex; justify-content:flex-end; gap:10px; border-top:1px solid #E2E8F0; padding-top:14px;">
          <button type="button" class="btn btn-ghost" onclick="closeEditCardModal()">Cancel</button>
          <button type="submit" class="btn btn-primary" style="font-weight:700;">Save &amp; Synchronize Card</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Add Product Card Modal -->
  <div id="addCardModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.65); z-index:9999; align-items:center; justify-content:center; padding:20px; backdrop-filter:blur(3px);">
    <div class="card" style="max-width:580px; width:100%; box-shadow:var(--sp-shadow-lg); position:relative; border-radius:12px; background:#fff; padding:24px; max-height:90vh; overflow-y:auto;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid #E2E8F0; padding-bottom:12px;">
        <div>
          <h3 style="margin:0; font-size:17px; color:#0F172A; font-weight:700;">Add New Product Category Card</h3>
          <span style="font-size:12px; color:#64748B;">Will be added to Homepage and Products page showcase</span>
        </div>
        <button type="button" onclick="closeAddCardModal()" style="background:none; border:none; font-size:24px; cursor:pointer; color:#64748B; line-height:1;">&times;</button>
      </div>

      <form method="post" enctype="multipart/form-data">
        <?php echo staff_csrf_field(); ?>
        <input type="hidden" name="action" value="save_product_card">

        <div class="row" style="margin-bottom:12px;">
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Unique Card ID *</label>
            <input type="text" name="card_id" placeholder="e.g. custom-synthesis" required style="width:100%;">
          </div>
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Category Title *</label>
            <input type="text" name="title" placeholder="e.g. Custom Synthesis" required style="width:100%;">
          </div>
        </div>

        <div class="row" style="margin-bottom:12px;">
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Total Count / Badge (optional)</label>
            <input type="text" name="total" placeholder="e.g. Total: 20" style="width:100%;">
          </div>
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Target Anchor / Link URL</label>
            <input type="text" name="link" placeholder="e.g. custom-synthesis.html" style="width:100%;">
          </div>
        </div>

        <div style="margin-bottom:12px;">
          <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Description Paragraph</label>
          <textarea name="desc" rows="3" placeholder="Overview of this category's commercial offerings..." style="width:100%; min-height:80px;"></textarea>
        </div>

        <!-- Image Upload Section -->
        <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:14px; margin-bottom:14px;">
          <label style="font-weight:700; font-size:12.5px; color:#006039; display:flex; align-items:center; gap:6px; margin-top:0;">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            Card Image File (Upload or Enter Path)
          </label>
          <div style="margin-top:8px;">
            <input type="file" name="card_image_file" accept="image/jpeg,image/png,image/webp,image/gif" style="font-size:12px; width:100%;">
          </div>
          <div style="margin-top:10px;">
            <input type="text" name="image_path" placeholder="Or enter existing path, e.g. assets/products/api_motion.jpg" style="width:100%; font-family:'JetBrains Mono', monospace; font-size:12px;">
          </div>
        </div>

        <div class="row" style="margin-bottom:14px;">
          <div>
            <label style="font-weight:700; font-size:12.5px; color:#1E293B;">Button / CTA Label</label>
            <input type="text" name="btn_text" value="Read more &rarr;" style="width:100%;">
          </div>
          <div>
            <label style="font-weight:700; font-size:12px; color:#64748B;">Optional Video Loop URL</label>
            <input type="text" name="video_path" placeholder="e.g. assets/products/video.mp4" style="width:100%; font-family:'JetBrains Mono', monospace; font-size:11.5px;">
          </div>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:10px; border-top:1px solid #E2E8F0; padding-top:14px;">
          <button type="button" class="btn btn-ghost" onclick="closeAddCardModal()">Cancel</button>
          <button type="submit" class="btn btn-primary" style="font-weight:700;">+ Add &amp; Sync Card</button>
        </div>
      </form>
    </div>
  </div>

  <script>
  function openEditCardModal(card) {
    document.getElementById('editCardId').value = card.id || '';
    document.getElementById('editCardTitle').value = card.title || '';
    document.getElementById('editCardTotal').value = card.total || '';
    document.getElementById('editCardDesc').value = card.desc || '';
    document.getElementById('editCardLink').value = card.link || '';
    document.getElementById('editCardBtnText').value = card.btn_text || 'View &rarr;';
    document.getElementById('editCardImagePath').value = card.image || '';
    document.getElementById('editCardVideoPath').value = card.video || '';
    document.getElementById('editCardImgPreview').src = card.image ? ('../' + card.image) : '';
    document.getElementById('editCardModal').style.display = 'flex';
  }
  function closeEditCardModal() {
    document.getElementById('editCardModal').style.display = 'none';
  }
  function openAddCardModal() {
    document.getElementById('addCardModal').style.display = 'flex';
  }
  function closeAddCardModal() {
    document.getElementById('addCardModal').style.display = 'none';
  }
  window.addEventListener('click', function(e) {
    if (e.target === document.getElementById('editCardModal')) closeEditCardModal();
    if (e.target === document.getElementById('addCardModal')) closeAddCardModal();
  });
  </script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
