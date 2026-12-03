<?php

require __DIR__ . '/../../../app/handlers/archiveHandler.php';
require __DIR__ . '/../../../app/handlers/Database.php';

require __DIR__ . '/apiGuard.php';
header("Content-Type: application/json");

function sendResponse($success, $data = null, $message = '', $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message
    ]);
    exit;
}

requireApiAuth(['admin']);
$database = new Database();
$db = $database->getConnection();

$archiveHandler = new ArchiveHandler($db);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'getAll':
            if ($method !== 'GET') {
                sendResponse(false, null, 'Method not allowed', 405);
            }

            $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
            $itemsPerPage = isset($_GET['itemsPerPage']) ? intval($_GET['itemsPerPage']) : 10;
            $search = isset($_GET['search']) ? trim($_GET['search']) : '';

            $result = $archiveHandler->getArchivedRecords($page, $itemsPerPage, $search);
            
            sendResponse(true, $result, 'Archive records loaded successfully');
            break;

        case 'restore':
            if ($method !== 'POST') {
                sendResponse(false, null, 'Method not allowed', 405);
            }

            $input = json_decode(file_get_contents('php://input'), true);
            $archiveId = apiPositiveId($input['archive_id'] ?? null);

            $result = $archiveHandler->restoreRecord($archiveId);
            
            if ($result) {
                sendResponse(true, null, 'Record restored successfully');
            } else {
                sendResponse(false, null, 'Failed to restore record', 500);
            }
            break;

        default:
            sendResponse(false, null, 'Invalid action specified', 400);
            break;
    }
} catch (Throwable $e) {
    error_log("Archive API Exception: " . $e->getMessage());
    sendResponse(false, null, 'An internal error occurred', 500);
}
