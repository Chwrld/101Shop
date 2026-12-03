<?php 

require __DIR__ . '/../../../app/handlers/Database.php';
require __DIR__ . '/../../../app/handlers/partsHandler.php';

require __DIR__ . '/apiGuard.php';
header("Content-Type: application/json");

function sendResponse($success, $data = null, $message = '', $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message,
        'error' => $success ? null : ($message ?: 'An error occured')
    ]);
    exit;
}

requireApiAuth(['admin', 'staff']);
$database = new Database();
$db =  $database->getConnection();

$partHandler = new PartsHandler($db);

$method = $_SERVER['REQUEST_METHOD'];

$input = json_decode(file_get_contents('php://input'), true);
$action = $_GET['action'] ?? '';

try{
    switch($action) {

        case 'getAllParts':
            try {
                $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
                $itemsPerPage = isset($_GET['itemsPerPage']) ? intval($_GET['itemsPerPage']) : 10;
                $search = isset($_GET['search']) ? trim($_GET['search']) : '';

                // Use paginated path
                $result = $partHandler->getAllPartsPaginated($page, $itemsPerPage, $search);
                if (!$result['success']) {
                    sendResponse(false, null, $result['message'], 400);
                }
                sendResponse(true, $result['data'], $result['message'] ?: 'Parts loaded');
            } catch (Throwable $e) {
                error_log('API error: ' . $e->getMessage());
                sendResponse(false, null, 'An internal error occurred', 500);
            }
            break;

        case 'getPartsById': 
            $id = apiPositiveId($_GET['id'] ?? null);

            $result = $partHandler->getPartsById($id);
            if (!$result) {
                sendResponse(false, null, 'Part not found', 400);
            }
            sendResponse(true, $result, 'Part retrieved successfully');
            break;

        case 'addPart':
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                sendResponse(false, null, 'Method not allowed', 405);
            }
            $required = [
                'parts_no', 'description', 'quantity_stock'
            ];

            foreach($required as $field) {
                if(empty($input[$field])) {
                    sendResponse(false, null, "Missing required field: $field", 400);
                }
            }

            $price = isset($input['price']) && $input['price'] !== '' ? $input['price'] : null;

            $result = $partHandler->addParts(
                $input['parts_no'],
                $input['description'],
                $price,
                $input['quantity_stock']
            );

            if($result === false) {
                sendResponse(false, null, 'Failed to add part', 500);
            }
            sendResponse(true, ['id' => $result], 'Part added successfully', 201);
            break;

        case 'updatePart':
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                sendResponse(false, null, 'Method not allowed', 405);
            }
            $required = [
                'part_id', 'parts_no', 'description', 'quantity_stock'
            ];
            foreach($required as $field) {
                if(empty($input[$field])) {
                    sendResponse(false, null, "Missing required field: $field", 400);
                }
            }

            $price = isset($input['price']) && $input['price'] !== '' ? $input['price'] : null;

            $result = $partHandler->updateParts(
                apiPositiveId($input['part_id'] ?? null),
                $input['parts_no'],
                $input['description'],
                $price,
                $input['quantity_stock'],
            );

            if($result === false) {
                sendResponse(false, null, 'Failed to update', 500);
            }
            sendResponse(true, null, 'Part updated successfully');
            break;

        case 'deletePart':
            if ($method !== 'DELETE') {
                sendResponse(false, null, 'Method not allowed', 405);
            }

            $id = apiPositiveId($_GET['id'] ?? null);

            $result = $partHandler->deleteParts($id);
            if (is_array($result) && isset($result['success'])) {
                if ($result['success'] === false) {
                    sendResponse(false, null, $result['message'] ?: 'Failed to delete part', 500);
                }
                sendResponse(true, null, $result['message'] ?: 'Part archived successfully');
            } else {
                // Legacy boolean return
                if ($result === false) {
                    sendResponse(false, null, 'Failed to delete part', 500);
                }
                sendResponse(true, null, 'Part archived successfully');
            }
            break;
            
    }
} catch (Throwable $e) {
    error_log('API error: ' . $e->getMessage());
    sendResponse(false, null, 'An internal error occurred', 500);
}
?>
