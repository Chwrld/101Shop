<?php
require_once __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../../app/handlers/authHandler.php';
$auth = new AuthHandler();
$userSession = $auth->requireAuth('admin'); // require login; adjust if you want other roles

require __DIR__ . '/../../app/handlers/serviceHandler.php';
require __DIR__ . '/../../app/handlers/Database.php';
require __DIR__ . '/../../app/service_report_print.php';

$reportId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$reportId) {
    http_response_code(400);
    echo 'Report ID required';
    exit;
}

$database = new Database();
$db = $database->getConnection();
$serviceHandler = new ServiceHandler($db);
$result = $serviceHandler->getById($reportId);

if (!$result['success'] || empty($result['data'])) {
    http_response_code(404);
    echo 'Service report not found.';
    exit;
}

$data = $result['data'];
$reportIdEsc = htmlspecialchars((string)$data['report_id'], ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<title>Service Report - #<?php echo $reportIdEsc; ?></title>
<style>
  * { box-sizing: border-box; }
  body { font-family: Arial, sans-serif; color: #000; margin: 0; padding: 12px; font-size: 12px; }
  .no-print { margin-bottom: 10px; }
  .print-section { width: 900px; max-width: 100%; margin: 0 auto; }
  @page { size: 8.5in 11in; margin: 1in 1in 0.25in 0.5in; }
  @media print {
    body { padding: 0; }
    .no-print { display: none !important; }
    .print-section { width: 7in; max-width: none; }
  }
</style>
</head>
<body>
  <div class="print-section">
    <div class="no-print"><button id="print-btn" type="button" style="padding:6px 14px;cursor:pointer;">Print</button></div>
    <?php echo renderServiceReportHtml($data, 2); ?>
  </div>

<script>
(function() {
  var btn = document.getElementById('print-btn');
  if (btn) btn.addEventListener('click', function(){ window.print(); });
})();
</script>
</body>
</html>
