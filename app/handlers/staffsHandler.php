<?php
require_once __DIR__ . '/auditLogger.php';

class StaffsHandler
{
    private const DIRECTORY_COLUMNS = 'staff_id, full_name, username, email, role, status, date_created, last_login';

    private $conn;
    private $table_name = "staffs";

    public function getTotalTechnicians()
    {
        $query = "SELECT COUNT(*) as total FROM {$this->table_name} WHERE role = 'technician'";
        $result = $this->conn->query($query);
        if ($result) {
            $row = $result->fetch_assoc();
            return intval($row['total']);
        }
        return 0;
    }

    private function formatResponse($success, $data = null, $message = '')
    {
        return [
            'success' => $success,
            'data' => $data,
            'message' => $message ?: ($success ? 'Operation successful' : 'Operation failed')
        ];
    }

    private function formatTime($datetime)
    {
        if (empty($datetime)) return '';
        $timestamp = strtotime($datetime);
        return date('Y-m-d g:ia', $timestamp);
    }

    private function formatDate($datetime)
    {
        if (empty($datetime)) return '';
        $datestamp = strtotime($datetime);
        return date("Y-m-d", $datestamp);
    }

    public function __construct($db)
    {
        $this->conn = $db;
    }

    public function getStaffByEmail(string $email): ?array
    {
        $stmt = $this->conn->prepare("SELECT staff_id, reset_token, reset_token_expiry FROM staffs WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }

    public function updateResetToken(int $staffId, string $token, ?string $previousToken): bool
    {
        $stmt = $this->conn->prepare("UPDATE staffs
            SET reset_token = ?, reset_token_expiry = DATE_ADD(NOW(), INTERVAL 1 HOUR)
            WHERE staff_id = ? AND reset_token <=> ?");
        $stmt->bind_param('sis', $token, $staffId, $previousToken);
        $stmt->execute();
        return $stmt->affected_rows === 1;
    }

    public function restoreResetToken(int $staffId, string $issuedToken, ?string $previousToken, ?string $previousExpiry): void
    {
        $stmt = $this->conn->prepare("UPDATE staffs SET reset_token = ?, reset_token_expiry = ?
            WHERE staff_id = ? AND reset_token = ?");
        $stmt->bind_param('ssis', $previousToken, $previousExpiry, $staffId, $issuedToken);
        $stmt->execute();
    }

    public function getAllStaffs($page = 1, $itemsPerPage = 10, $search = '')
    {
        try {
            // Calculate offset
            $offset = ($page - 1) * $itemsPerPage;
            
            // Base query
            $baseQuery = "FROM " . $this->table_name;
            
            // Add search condition if search term is provided
            if (!empty($search)) {
                $baseQuery .= " WHERE full_name LIKE ? OR username LIKE ? OR email LIKE ? OR role LIKE ?";
            }
            
            // Get total count for pagination
            $countQuery = "SELECT COUNT(*) as total " . $baseQuery;
            
            if (!empty($search)) {
                $stmt = $this->conn->prepare($countQuery);
                $searchTerm = "%{$search}%";
                $stmt->bind_param("ssss", $searchTerm, $searchTerm, $searchTerm, $searchTerm);
                $stmt->execute();
                $totalResult = $stmt->get_result();
            } else {
                $totalResult = $this->conn->query($countQuery);
            }
            
            $totalRow = $totalResult->fetch_assoc();
            $total = $totalRow['total'];
            
            // Get paginated data
            $query = "SELECT " . self::DIRECTORY_COLUMNS . " " . $baseQuery . " ORDER BY date_created DESC LIMIT ? OFFSET ?";
            
            if (!empty($search)) {
                $stmt = $this->conn->prepare($query);
                $searchTerm = "%{$search}%";
                $stmt->bind_param("ssssii", $searchTerm, $searchTerm, $searchTerm, $searchTerm, $itemsPerPage, $offset);
            } else {
                $stmt = $this->conn->prepare($query);
                $stmt->bind_param("ii", $itemsPerPage, $offset);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            $staffs = [];
            while ($row = $result->fetch_assoc()) {
                $row['last_login'] = $this->formatTime($row['last_login']);
                $row['date_created'] = $this->formatDate($row['date_created']);
                $staffs[] = $row;
            }
            
            $totalPages = ceil($total / $itemsPerPage);
            
            return $this->formatResponse(true, [
                'staffs' => $staffs,
                'currentPage' => $page,
                'totalPages' => $totalPages,
                'totalItems' => $total,
                'itemsPerPage' => $itemsPerPage
            ]);
        } catch (Exception $e) {
            error_log('Error in getAllStaffs: ' . $e->getMessage());
            error_log(__METHOD__ . ': ' . $e->getMessage());
            return $this->formatResponse(false, null, 'An internal error occurred');
        }
    }

    public function getStaffsById($id)
    {
        return $this->findStaff($id, self::DIRECTORY_COLUMNS);
    }

    private function findStaff($id, string $columns)
    {
        $query = "SELECT " . $columns . " FROM staffs WHERE staff_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param('i', $id);
        $stmt->execute();

        $result = $stmt->get_result();

        return $result->fetch_assoc();
    }

    public function addStaffs($fullname, $username, $email, $password, $role, $status)
    {
        //check first if username exists
        $checkQuery = "SELECT staff_id FROM " . $this->table_name . " WHERE username = ?";
        $checkStmt = $this->conn->prepare($checkQuery);
        $checkStmt->bind_param('s', $username);
        $checkStmt->execute();

        if ($checkStmt->get_result()->num_rows > 0) {
            return $this->formatResponse(false, null, 'Username already exists.');
        }

        $hashedpassword = password_hash($password, PASSWORD_DEFAULT);

        $query = "INSERT INTO " . $this->table_name . " 
                    (full_name, username, email, password, role, status) VALUES (?, ?, ?, ?, ?, ?)";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param('ssssss', $fullname, $username, $email, $hashedpassword, $role, $status);

        if ($stmt->execute()) {
            $staff_id = $stmt->insert_id;
            
            // Log the activity
            try {
                $new_data = $this->getStaffsById($staff_id);
                AuditLogger::logCreate($this->table_name, $staff_id, $new_data);
            } catch (Exception $e) {
                error_log('Audit logging error: ' . $e->getMessage());
            }
            
            return $this->formatResponse(true, ['id' => $staff_id], 'Staff added successfully');
        }

        return $this->formatResponse(false, null, 'Failed to add staff');
    }

    public function updateStaffs($id, $fullname, $username, $email, $password, $role, $status)
    {
        try {
            // Get old data before update for audit logging
            $old_data = $this->getStaffsById($id);
            
            //check if new username conflicts with others
            $checkQuery = "SELECT staff_id FROM " . $this->table_name . " WHERE username = ? AND staff_id != ?";
            $checkStmt = $this->conn->prepare($checkQuery);
            $checkStmt->bind_param('si', $username, $id);
            $checkStmt->execute();

            if ($checkStmt->get_result()->num_rows > 0) {
                return $this->formatResponse(false, null, 'Username already taken by another staff');
            }

            if ($password !== null) {
                $hashedpassword = password_hash($password, PASSWORD_DEFAULT);

                $query = "UPDATE " . $this->table_name . "  SET full_name = ?, username = ?, email = ?, password = ?, role = ?, status = ?
                            WHERE staff_id = ?";
                $stmt = $this->conn->prepare($query);
                $stmt->bind_param('ssssssi', $fullname, $username, $email, $hashedpassword, $role, $status, $id);
            } else {
                $query = "UPDATE " . $this->table_name . "
                        SET full_name = ?, username = ?, email = ?, role = ?, status = ?
                        WHERE staff_id = ?";
                $stmt = $this->conn->prepare($query);
                $stmt->bind_param('sssssi', $fullname, $username, $email, $role, $status, $id);
            }

            if ($stmt->execute()) {
                // Log the activity
                try {
                    $new_data = $this->getStaffsById($id);
                    AuditLogger::logUpdate($this->table_name, $id, $old_data, $new_data);
                } catch (Exception $e) {
                    error_log('Audit logging error: ' . $e->getMessage());
                }
                
                return $this->formatResponse(true, null, 'Staff updated successfully');
            } else {
                return $this->formatResponse(false, null, 'Failed to update staff');
            }
        } catch (Exception $e) {
            error_log(__METHOD__ . ': ' . $e->getMessage());
            return $this->formatResponse(false, null, 'An internal error occurred');
        }
    }

    public function verifyCurrentPassword($staffId, $currentPassword)
    {
        try {
            $query = "SELECT password FROM " . $this->table_name . " WHERE staff_id = ?";

            $stmt = $this->conn->prepare($query);
            $stmt->bind_param('i', $staffId);
            $stmt->execute();

            $result = $stmt->get_result();
            $staff = $result->fetch_assoc();

            if (!$staff) {
                return [
                    'success' => false,
                    'verified' => false,
                    'message' => 'Staff not found'
                ];
            }

            $isValid = password_verify($currentPassword, $staff['password']);

            return [
                'success' => true,
                'verified' => $isValid,
                'message' => $isValid ? 'Password verified' : 'Incorrect password'
            ];
        } catch (Throwable $e) {
            error_log(__METHOD__ . ': ' . $e->getMessage());
            return [
                'success' => false,
                'verified' => false,
                'message' => 'An internal error occurred'
            ];
        }
    }

    public function deleteStaffs($id)
    {
        try {
            // Get staff data before deletion for archiving
            $staff_data = $this->findStaff($id, '*');
            
            if (!$staff_data) {
                return $this->formatResponse(false, null, 'Staff not found');
            }

            // Start transaction - archive first, then delete staff
            $this->conn->begin_transaction();

            // Archive the record first
            $archive_success = true;
            $archive_failed_items = [];
            try {
                require_once __DIR__ . '/archiveHandler.php';
                $archiveHandler = new ArchiveHandler($this->conn);
                $archiveResult = $archiveHandler->archiveRecord($this->table_name, $id, $staff_data, $_SESSION['user_id'] ?? null, 'Staff deleted');
                $archive_success = $archive_success && $archiveResult;
                if (!$archiveResult) {
                    $archive_failed_items[] = $id;
                    error_log('Archive logging failed for staff id: ' . $id);
                }
            } catch (Exception $e) {
                error_log('Archive logging error: ' . $e->getMessage());
                $archive_success = false;
                $archive_failed_items[] = ['type' => 'staffs', 'id' => $id];
            }

            if (!$archive_success) {
                $this->conn->rollback();
                error_log(__METHOD__ . ': archival failed: ' . json_encode($archive_failed_items));
                $message = 'Unable to archive the record';
                return $this->formatResponse(false, null, $message);
            }

            // Proceed to delete the staff only if archiving succeeded
            $query = "DELETE FROM " . $this->table_name . " WHERE staff_id = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param('i', $id);

            if (!$stmt->execute()) {
                $this->conn->rollback();
                return $this->formatResponse(false, null, 'Failed to delete staff');
            }

            // Commit the transaction
            $this->conn->commit();

            // Log the activity
            try {
                AuditLogger::logDelete($this->table_name, $id, $staff_data);
            } catch (Exception $e) {
                error_log('Audit logging error: ' . $e->getMessage());
            }

            return $this->formatResponse(true, null, 'Staff deleted and archived successfully');

        } catch (Exception $e) {
            $this->conn->rollback();
            error_log(__METHOD__ . ': ' . $e->getMessage());
            return $this->formatResponse(false, null, 'An internal error occurred');
        }
    }

    //used as in service report page as a feature
    public function getStaffsbyRole($role = null)
    {
        try {
            $query = "SELECT staff_id, full_name, username, role FROM " . $this->table_name . " WHERE status = 'Active'";

            //role filter if specified
            if ($role !== null) {
                $query .= " AND role = ?";
                $stmt = $this->conn->prepare($query);
                $stmt->bind_param('s', $role);
            } else {
                $stmt = $this->conn->prepare($query);
            }

            $stmt->execute();
            $result = $stmt->get_result();
            $staffs = [];

            while ($row = $result->fetch_assoc()) {
                $staffs[] = $row;
            }

            return $this->formatResponse(
                true,
                $staffs,
                empty($staffs) ? 'No active staffs found' . ($role ? ' for role: ' . $role : '') : ''
            );
        } catch (Exception $e) {
            error_log(__METHOD__ . ': ' . $e->getMessage());
            return $this->formatResponse(false, null, 'An internal error occurred');
        }
    }

    public function resetTokenStatus(string $token, bool $lock = false): ?array
    {
        $sql = "SELECT staff_id, (reset_token_expiry > NOW()) AS valid
                FROM staffs WHERE reset_token = ? AND BINARY reset_token = ? LIMIT 1";
        $stmt = $this->conn->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('ss', $token, $token);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }

    public function resetPassword(string $token, string $password): string
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash)) {
            throw new RuntimeException('Password hashing failed');
        }
        $this->conn->begin_transaction();
        try {
            $staff = $this->resetTokenStatus($token, true);
            if (!$staff || !$staff['valid']) {
                $this->conn->rollback();
                return $staff ? 'expired' : 'invalid';
            }

            $staffId = (int) $staff['staff_id'];
            $stmt = $this->conn->prepare("UPDATE staffs
                SET password = ?, reset_token = NULL, reset_token_expiry = NULL
                WHERE staff_id = ? AND reset_token_expiry > NOW()");
            $stmt->bind_param('si', $hash, $staffId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                $this->conn->rollback();
                return 'expired';
            }

            $stmt = $this->conn->prepare("UPDATE user_sessions SET is_active = FALSE WHERE staff_id = ? AND is_active = TRUE");
            $stmt->bind_param('i', $staffId);
            $stmt->execute();
            $this->conn->commit();
            return 'success';
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }
}
