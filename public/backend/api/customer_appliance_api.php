<?php 

require __DIR__ . '/../../../app/handlers/Database.php';
require __DIR__ . '/../../../app/handlers/customersHandler.php';
require __DIR__ . '/../../../app/handlers/appliancesHandler.php';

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

// create connection with the database
requireApiAuth(['admin', 'staff']);
$database = new Database();
$db = $database->getConnection();

//Instantiate handlers
$customerHandler = new CustomerHandler($db);
$applianceHandler = new ApplianceHandler($db);

//Get request method
$method = $_SERVER['REQUEST_METHOD'];

//get input data
$input = json_decode(file_get_contents('php://input'), true);
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        //customer endpoints
        case 'getAllCustomers': 
            try {
                $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
                $itemsPerPage = isset($_GET['itemsPerPage']) ? intval($_GET['itemsPerPage']) : 10;
                $search = isset($_GET['search']) ? trim($_GET['search']) : '';

                $result = $customerHandler->getAllCustomersPaginated($page, $itemsPerPage, $search);
                if ($result === false) {
                     sendResponse(false, null, 'Failed to retrieve customers', 500);
                }
                sendResponse(true, $result, 'Customers loaded');
            } catch (Throwable $e) {
                error_log('API error: ' . $e->getMessage());
                sendResponse(false, null, 'An internal error occurred', 500);
            }     
            break;

        case 'getCustomerById': 
            $id = apiPositiveId($_GET['id'] ?? null);
            
            $result = $customerHandler->getCustomerById($id);

            if (!$result) {
                sendResponse(false, null, 'Customer not found', 400);
            }
            sendResponse(true, $result, 'Customer retrieved successfully');
            break;

        case 'addCustomer': 
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                sendResponse(false, null, 'Method not allowed', 405);
            }
            $required = ['first_name', 'last_name', 'address', 'phone_no'];
            foreach ($required as $field) {
                if (empty($input[$field])) {
                    sendResponse(false, null, "Missing required field: $field", 400);
                }
            }

            // Must not input/add a same customer if it already has a record.
            $existing = $customerHandler->findDuplicateCustomer(
                $input['first_name'],
                $input['last_name'],
                $input['address'],
                $input['phone_no']
            );
            if ($existing !== null) {
                sendResponse(
                    false,
                    ['existing' => $existing],
                    'Customer already has a record. A same customer cannot be added again.',
                    409
                );
            }

            $result = $customerHandler->addCustomer(
                $input['first_name'],
                $input['last_name'],
                $input['address'],
                $input['phone_no']
            );

            if ($result === false) {
                // Lost a race or insert failed; never add a same customer twice.
                $existing = $customerHandler->findDuplicateCustomer(
                    $input['first_name'],
                    $input['last_name'],
                    $input['address'],
                    $input['phone_no']
                );
                if ($existing !== null) {
                    sendResponse(
                        false,
                        ['existing' => $existing],
                        'Customer already has a record. A same customer cannot be added again.',
                        409
                    );
                }
                sendResponse(false, null, 'Failed to add customer', 500);
            }
            sendResponse(true, ['id' => $result], 'Customer added successfully', 201);
            break;

        case 'updateCustomer':
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                sendResponse(false, null, 'Method not allowed', 405);
            }
            $required = ['customer_id', 'first_name', 'last_name', 'address', 'phone_no'];
            foreach ($required as $field) {
                if (empty($input[$field])) {
                    sendResponse(false, null, "Missing required field: $field", 400);
                }
            }

            $customerId = apiPositiveId($input['customer_id']);

            // Must not update into a same customer that already has a record
            // (excluding the record being updated itself).
            $existing = $customerHandler->findDuplicateCustomer(
                $input['first_name'],
                $input['last_name'],
                $input['address'],
                $input['phone_no'],
                $customerId
            );
            if ($existing !== null) {
                sendResponse(
                    false,
                    ['existing' => $existing],
                    'Customer already has a record. A same customer cannot be added again.',
                    409
                );
            }

            $result = $customerHandler->updateCustomer(
                $customerId,
                $input['first_name'],
                $input['last_name'],
                $input['address'],
                $input['phone_no']
            );

            if ($result === false) {
                sendResponse(false, null, 'Failed to update', 500);
            }
            sendResponse(true, null, 'Customer updated successfully');
            break;

        case 'deleteCustomer':
            if ($method !== 'DELETE') {
                sendResponse(false, null, 'Method not allowed', 405);
            }

            $id = apiPositiveId($_GET['id'] ?? null);

            $result = $customerHandler->deleteCustomer($id);
            if (is_array($result) && isset($result['success'])) {
                if ($result['success'] === false) {
                    sendResponse(false, null, $result['message'] ?: 'Failed to delete customer', 500);
                }
                sendResponse(true, null, $result['message'] ?: 'Customer deleted successfully');
            } else {
                if ($result === false) {
                    sendResponse(false, null, 'Failed to delete customer', 500);
                }
                sendResponse(true, null, 'Customer deleted successfully');
            }
            break;

        //appliances endpoints
        case 'getAllAppliances':
            try {
                $result = $applianceHandler->getAllAppliances();
                if($result === false) {
                    sendResponse(false, null, 'Failed to retrive appliances', 500);
                }
                sendResponse(true, $result, count($result) . ' Appliances found');
            } catch(Exception $e) {
                error_log('API error: ' . $e->getMessage());
                sendResponse(false, null, 'An internal error occurred', 500);
            }
            break;


        case 'getAppliancesByCustomerId':
            $customerId = apiPositiveId($_GET['customerId'] ?? null);
            
            $result = $applianceHandler->getAppliancesByCustomerId($customerId);
            if ($result === false) {
                sendResponse(false, null, 'Failed to retrieve appliances', 500);
            }

            sendResponse(true, $result, count($result) . ' appliances found');
            break;

        case 'addAppliance':
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                sendResponse(false, null, 'Method not allowed', 405);
            }
            $required = [
                'customer_id', 'brand', 'product', 'category', 'status'
            ];
            foreach ($required as $field) {
                if (empty($input[$field])) {
                    sendResponse(false, null, "Missing required field: $field", 400);
                }
            }

            // $warranty_end = isset($input['warranty_end']) && $input['warranty_end'] !== '' ? $input['warranty_end'] : null;
            $warranty_end = null;
            if(isset($input['warranty_end']) && $input['warranty_end'] !== '' && $input['warranty_end'] !== 'Other') {
                $warranty_end = $input['warranty_end'];
            }

            $result = $applianceHandler->addAppliance(
                apiPositiveId($input['customer_id'] ?? null),
                $input['brand'],
                $input['product'],
                $input['model_no'],
                $input['serial_no'],
                $input['date_in'] ?? null,
                $warranty_end,
                $input['category'],
                $input['status'] ?? 'Active',
            );

            if ($result === false) {
                 sendResponse(false, null, 'Failed to add appliance', 500);
            } 
            sendResponse(true, ['id' => $result], 'Appliance added successfully', 201);
            break;
        
        case 'updateAppliance': 
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                sendResponse(false, null, 'Method not allowed', 405);
            }
            $required = [
                'appliance_id', 'brand', 'product', 'category', 'status'
            ];
            foreach ($required as $field) {
                if (empty($input[$field])) {
                    sendResponse(false, null, "Missing required field: $field", 400);
                }
            }

            // $warranty_end = isset($input['warranty_end']) && $input['warranty_end'] !== '' ? $input['warranty_end'] : null;
            $warranty_end = null;
            if(isset($input['warranty_end']) && $input['warranty_end'] !== '' && $input['warranty_end'] !== 'Other') {
                $warranty_end = $input['warranty_end'];
            }

            $result = $applianceHandler->updateAppliance(
                apiPositiveId($input['appliance_id'] ?? null),
                $input['brand'],
                $input['product'],
                $input['model_no'],
                $input['serial_no'],
                $input['date_in'] ?? null,
                $warranty_end,
                $input['category'],
                $input['status'] ?? 'Active',
            );

            if ($result === false) {
                sendResponse(false, null, 'Failed to update appliance', 500);
            }
            sendResponse(true, null, 'Appliance updated successfully');
            break;

        case 'deleteAppliance':
            if ($method !== 'DELETE') {
                sendResponse(false, null, 'Method not allowed', 405);
            }

            $id = apiPositiveId($_GET['id'] ?? null);
            $result = $applianceHandler->deleteAppliance($id);

            if ($result === false) {
                sendResponse(false, null, 'Failed to delete appliance', 500);
            }
            sendResponse(true, null, 'Appliance deleted successfully');
            break;

        default: 
            sendResponse(false, null, 'Endpoint not found', 404);
    }
}  catch (Exception $e) {
     error_log('API error: ' . $e->getMessage());
     sendResponse(false, null, 'An internal error occurred', 500);
}
