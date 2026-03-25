<?php
require_once __DIR__ . '/../utils/SupabaseClient.php';

class Request {
    private $supabase;
    private $table = 'certificate_requests';
    
    public function __construct() {
        $this->supabase = new SupabaseClient();
    }
    
    /**
     * Get all requests with minimal fields (for counting/stats only)
     * Much faster than getAll() because it doesn't fetch resident details
     * @return array Array of requests with only id, status, certificate_type, created_at
     */
    public function getAllMinimal() {
        try {
            error_log('[Request Model] getAllMinimal called');
            $startTime = microtime(true);
            
            // Fetch only the fields we need for stats
            $requests = $this->supabase->select(
                $this->table, 
                'id,status,certificate_type,created_at', // Only these fields!
                ['deleted_at' => ['operator' => 'is', 'value' => 'null']],
                null, // No limit - we need all for counting
                'created_at.desc'
            );
            
            $fetchTime = round((microtime(true) - $startTime) * 1000, 2);
            error_log("[Request Model] ✅ getAllMinimal fetched " . count($requests) . " requests in {$fetchTime}ms");
            
            return $requests;
        } catch (Exception $e) {
            error_log('[Request Model] ❌ getAllMinimal error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get all requests with optional filters
     * @param array $filters Optional filters for status and certificate_type
     * @return array Array of requests, empty array on error
     */
    public function getAll($filters = []) {
        try {
            error_log('[Request Model] getAll called with filters: ' . json_encode($filters));
            $startTime = microtime(true);
            
            $supabaseFilters = ['deleted_at' => ['operator' => 'is', 'value' => 'null']];
            
            // Add resident_id filter (for residents viewing their own requests)
            if (isset($filters['resident_id']) && !empty($filters['resident_id'])) {
                $supabaseFilters['resident_id'] = $filters['resident_id'];
            }
            
            // Add status filter
            if (isset($filters['status']) && !empty($filters['status'])) {
                $supabaseFilters['status'] = $filters['status'];
            }
            
            // Add certificate type filter
            if (isset($filters['certificate_type']) && !empty($filters['certificate_type'])) {
                $supabaseFilters['certificate_type'] = $filters['certificate_type'];
            }
            
            // Extract limit and offset BEFORE querying
            $limit = isset($filters['limit']) ? (int)$filters['limit'] : null;
            $offset = isset($filters['offset']) ? (int)$filters['offset'] : 0;
            
            error_log("[Request Model] Fetching from Supabase with limit={$limit}, offset={$offset}");
            
            // Get requests with ordering and LIMIT at database level
            $requests = $this->supabase->select(
                $this->table, 
                '*', 
                $supabaseFilters,
                $limit, // Pass limit to Supabase!
                'created_at.desc' // Order by created_at descending (latest first)
            );
            
            $fetchTime = round((microtime(true) - $startTime) * 1000, 2);
            error_log("[Request Model] Fetched " . count($requests) . " requests in {$fetchTime}ms");
            
            // If no requests, return early
            if (empty($requests)) {
                error_log('[Request Model] No requests found');
                return [];
            }
            
            // Apply search filter if provided (client-side since Supabase client doesn't support LIKE)
            if (isset($filters['search']) && !empty($filters['search'])) {
                $search = strtolower($filters['search']);
                error_log("[Request Model] Applying search filter: {$search}");
                $requests = array_filter($requests, function($req) use ($search) {
                    return strpos(strtolower($req['id']), $search) !== false ||
                           strpos(strtolower($req['certificate_type']), $search) !== false ||
                           strpos(strtolower($req['purpose']), $search) !== false;
                });
                $requests = array_values($requests); // Re-index array
                error_log("[Request Model] After search: " . count($requests) . " requests");
            }
            
            // Collect all unique resident IDs
            $residentIds = array_unique(array_column($requests, 'resident_id'));
            error_log("[Request Model] Fetching details for " . count($residentIds) . " residents");
            
            // Fetch all residents - one query per resident
            $residentsMap = [];
            $residentFetchStart = microtime(true);
            
            foreach ($residentIds as $residentId) {
                $residents = $this->supabase->select('profiles', 'user_id,first_name,last_name,email,avatar_url', [
                    'user_id' => $residentId
                ], 1, null);
                
                if (!empty($residents)) {
                    $residentsMap[$residentId] = $residents[0];
                }
            }
            
            $residentFetchTime = round((microtime(true) - $residentFetchStart) * 1000, 2);
            error_log("[Request Model] Fetched resident details in {$residentFetchTime}ms");
            
            // Attach resident details to each request
            foreach ($requests as &$request) {
                if (isset($residentsMap[$request['resident_id']])) {
                    $resident = $residentsMap[$request['resident_id']];
                    $request['resident_name'] = $resident['first_name'] . ' ' . $resident['last_name'];
                    $request['resident_email'] = $resident['email'];
                    $request['resident_avatar'] = $resident['avatar_url'];
                } else {
                    // Fallback if resident not found
                    $request['resident_name'] = 'Unknown';
                    $request['resident_email'] = '';
                    $request['resident_avatar'] = null;
                }
            }
            
            $totalTime = round((microtime(true) - $startTime) * 1000, 2);
            error_log("[Request Model] ✅ Total getAll time: {$totalTime}ms for " . count($requests) . " requests");
            
            return $requests;
        } catch (Exception $e) {
            error_log('[Request Model] ❌ getAll error: ' . $e->getMessage());
            return [];
        }
    }
    
    public function findById($id) {
        try {
            $requests = $this->supabase->select($this->table, '*', [
                'id' => $id,
                'deleted_at' => ['operator' => 'is', 'value' => 'null']
            ], 1, null);
            
            if (empty($requests)) {
                error_log("Request not found: $id");
                return null;
            }
            
            $request = $requests[0];
            error_log("Request found: " . json_encode($request));
            
            // IMPORTANT: Preserve the original documents JSONB column before it gets overwritten
            $originalDocumentsJsonb = $request['documents'] ?? null;
            error_log("[Request] Original documents JSONB: " . ($originalDocumentsJsonb ?? 'NULL'));
            
            // Get resident details with all fields
            error_log("Fetching resident details for user_id: " . $request['resident_id']);
            $residents = $this->supabase->select('profiles', 'first_name,last_name,email,contact,address,avatar_url', [
                'user_id' => $request['resident_id'],
                'deleted_at' => ['operator' => 'is', 'value' => 'null']
            ], 1, null);
            
            error_log("Resident query result: " . json_encode($residents));
            
            if (!empty($residents)) {
                $resident = $residents[0];
                // Add individual fields for modal display
                $request['first_name'] = $resident['first_name'] ?? 'Unknown';
                $request['last_name'] = $resident['last_name'] ?? 'Resident';
                $request['email'] = $resident['email'] ?? 'N/A';
                $request['contact'] = $resident['contact'] ?? null;
                $request['address'] = $resident['address'] ?? null;
                $request['avatar_url'] = $resident['avatar_url'] ?? null;
                // Keep legacy fields for backward compatibility
                $request['resident_name'] = ($resident['first_name'] ?? 'Unknown') . ' ' . ($resident['last_name'] ?? 'Resident');
                $request['resident_email'] = $resident['email'] ?? 'N/A';
                $request['resident_avatar'] = $resident['avatar_url'] ?? null;
                error_log("Resident details added to request");
            } else {
                error_log("WARNING: No resident found for user_id: " . $request['resident_id']);
                // Set default values when resident not found
                $request['first_name'] = 'Unknown';
                $request['last_name'] = 'Resident';
                $request['email'] = 'N/A';
                $request['contact'] = null;
                $request['address'] = null;
                $request['avatar_url'] = null;
                $request['resident_name'] = 'Unknown Resident';
                $request['resident_email'] = 'N/A';
                $request['resident_avatar'] = null;
            }
            
            // Get verified ID if exists (user-level, not request-level)
            error_log("[Request] Fetching verified ID for user: " . $request['resident_id']);
            $verifiedIdRecords = $this->supabase->select('user_verified_ids', '*', [
                'user_id' => $request['resident_id'],
                'status' => 'active'
            ], 1, null);
            
            if (!empty($verifiedIdRecords)) {
                $verifiedId = $verifiedIdRecords[0];
                error_log("[Request] Found active verified ID: " . $verifiedId['id']);
                
                // Get the file details using file_id
                $fileRecords = $this->supabase->select('file_uploads', '*', [
                    'id' => $verifiedId['file_id']
                ], 1, null);
                
                if (!empty($fileRecords)) {
                    $file = $fileRecords[0];
                    $publicUrl = $this->supabase->getPublicUrl('documents', $file['file_path']);
                    
                    // Add verified ID data to request
                    $request['verified_id'] = [
                        'image_url' => $publicUrl,
                        'id_type' => $verifiedId['id_type'] ?? null,
                        'extracted_name' => $verifiedId['extracted_name'] ?? null,
                        'match_score' => $verifiedId['match_score'] ?? null,
                        'confidence' => $verifiedId['confidence'] ?? null,
                        'verified_at' => $file['created_at'] ?? null
                    ];
                    
                    error_log("[Request] ✅ Verified ID found: $publicUrl");
                } else {
                    error_log("[Request] Verified ID record found but file not found: " . $verifiedId['file_id']);
                }
            } else {
                error_log("[Request] No active verified ID found for user: " . $request['resident_id']);
            }
            
            // Get uploaded documents (required_document type)
            error_log("[Request] Fetching uploaded documents for request: $id");
            $documentFiles = $this->supabase->select('file_uploads', 'id,original_filename,file_path,file_size,mime_type,created_at', [
                'request_id' => $id,
                'upload_type' => 'required_document'
            ], null, 'created_at.asc');
            
            if (!empty($documentFiles)) {
                $documents = [];
                foreach ($documentFiles as $doc) {
                    $publicUrl = $this->supabase->getPublicUrl('documents', $doc['file_path']);
                    $documents[] = [
                        'id' => $doc['id'],
                        'name' => $doc['original_filename'],
                        'url' => $publicUrl,
                        'size' => $doc['file_size'],
                        'type' => $doc['mime_type'],
                        'uploaded_at' => $doc['created_at']
                    ];
                }
                $request['documents'] = $documents;
                error_log("[Request] ✅ Found " . count($documents) . " uploaded document(s)");
            } else {
                $request['documents'] = [];
                error_log("[Request] No uploaded documents found for request: $id");
            }
            
            // Extract children data from dedicated children_data column for Solo Parent certificates
            if ($request['certificate_type'] === 'Affidavit for Solo Parent') {
                try {
                    // Use dedicated children_data column
                    if (!empty($request['children_data'])) {
                        if (is_string($request['children_data'])) {
                            $childrenData = json_decode($request['children_data'], true);
                            if (json_last_error() === JSON_ERROR_NONE && is_array($childrenData)) {
                                $request['children'] = $childrenData;
                                error_log("[Request] Children data extracted from dedicated children_data column: " . json_encode($request['children']));
                            } else {
                                error_log("[Request] Failed to decode children_data JSON: " . json_last_error_msg());
                            }
                        } else {
                            $request['children'] = $request['children_data'];
                            error_log("[Request] Children data already array from children_data column: " . json_encode($request['children']));
                        }
                    } else {
                        error_log("[Request] No children_data found for Solo Parent certificate");
                    }
                    
                    // Use dedicated solo_parent_category column
                    if (!empty($request['solo_parent_category'])) {
                        $request['soloParentCategory'] = $request['solo_parent_category'];
                        error_log("[Request] Solo parent category extracted from dedicated column: " . $request['soloParentCategory']);
                    } else {
                        error_log("[Request] No solo_parent_category found for Solo Parent certificate");
                    }
                } catch (Exception $e) {
                    error_log("[Request] Failed to extract Solo Parent data from dedicated columns: " . $e->getMessage());
                }
            }
            
            return $request;
        } catch (Exception $e) {
            error_log('Request findById error: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            return null;
        }
    }
    
    public function create($data) {
        try {
            $requestData = [
                'resident_id' => $data['resident_id'],
                'certificate_type' => $data['certificate_type'],
                'purpose' => $data['purpose'],
                'notes' => $data['notes'] ?? null,
                'status' => 'Pending'
            ];
            
            // Handle children data for Solo Parent certificates - use dedicated column
            if (isset($data['children']) && !empty($data['children'])) {
                $requestData['children_data'] = json_encode($data['children']);
                error_log('Request model: Storing children data in dedicated children_data column: ' . json_encode($data['children']));
            }
            
            // Handle solo parent category for Solo Parent certificates - use dedicated column
            if (isset($data['soloParentCategory']) && !empty($data['soloParentCategory'])) {
                $requestData['solo_parent_category'] = $data['soloParentCategory'];
                error_log('Request model: Storing solo parent category in dedicated solo_parent_category column: ' . $data['soloParentCategory']);
            }
            
            $result = $this->supabase->insert($this->table, $requestData);
            
            return !empty($result) ? $result[0]['id'] : null;
        } catch (Exception $e) {
            error_log('Request create error: ' . $e->getMessage());
            return null;
        }
    }
    
    public function approve($id, $approvedBy, $certificatePath = null) {
            try {
                // Calculate claim deadline (3 days from now)
                $claimDeadline = date('Y-m-d H:i:s', strtotime('+3 days'));

                $updateData = [
                    'status' => 'Approved',
                    'approved_by' => $approvedBy,
                    'approved_at' => date('Y-m-d H:i:s'),
                    'date_processed' => date('Y-m-d H:i:s'),
                    'claim_deadline' => $claimDeadline,
                    'claim_status' => 'pending_claim'
                ];

                if ($certificatePath) {
                    $updateData['certificate_path'] = $certificatePath;
                }

                $result = $this->supabase->update($this->table, $updateData, [
                    'id' => $id
                ]);

                return !empty($result);
            } catch (Exception $e) {
                error_log('Request approve error: ' . $e->getMessage());
                return false;
            }
        }

    
    public function deny($id, $reason) {
        try {
            $result = $this->supabase->update($this->table, [
                'status' => 'Denied',
                'denial_reason' => $reason,
                'date_processed' => date('Y-m-d H:i:s')
            ], [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('Request deny error: ' . $e->getMessage());
            return false;
        }
    }
    
    public function count($filters = []) {
        try {
            $supabaseFilters = ['deleted_at' => ['operator' => 'is', 'value' => 'null']];
            
            // Add resident_id filter (for residents viewing their own requests)
            if (isset($filters['resident_id']) && !empty($filters['resident_id'])) {
                $supabaseFilters['resident_id'] = $filters['resident_id'];
            }
            
            // Add status filter
            if (isset($filters['status']) && !empty($filters['status'])) {
                $supabaseFilters['status'] = $filters['status'];
            }
            
            // Add certificate type filter
            if (isset($filters['certificate_type']) && !empty($filters['certificate_type'])) {
                $supabaseFilters['certificate_type'] = $filters['certificate_type'];
            }
            
            // Get all requests matching filters
            $requests = $this->supabase->select($this->table, 'id', $supabaseFilters, null, null);
            
            // Apply search filter if provided
            if (isset($filters['search']) && !empty($filters['search'])) {
                // Need to fetch full records for search
                $requests = $this->supabase->select($this->table, '*', $supabaseFilters, null, null);
                $search = strtolower($filters['search']);
                $requests = array_filter($requests, function($req) use ($search) {
                    return strpos(strtolower($req['id']), $search) !== false ||
                           strpos(strtolower($req['certificate_type']), $search) !== false ||
                           strpos(strtolower($req['purpose']), $search) !== false;
                });
            }
            
            return count($requests);
        } catch (Exception $e) {
            error_log('Request count error: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get count of requests by status
     */
    public static function getRequestCounts() {
        try {
            $request = new self();
            $allRequests = $request->getAll();
            
            $counts = [
                'total' => count($allRequests),
                'pending' => 0,
                'approved' => 0,
                'denied' => 0
            ];
            
            foreach ($allRequests as $req) {
                switch ($req['status']) {
                    case 'Pending':
                        $counts['pending']++;
                        break;
                    case 'Approved':
                        $counts['approved']++;
                        break;
                    case 'Denied':
                        $counts['denied']++;
                        break;
                }
            }
            
            return $counts;
        } catch (Exception $e) {
            error_log('Request getRequestCounts error: ' . $e->getMessage());
            return ['total' => 0, 'pending' => 0, 'approved' => 0, 'denied' => 0];
        }
    }

    /**
     * Mark request as claimed at barangay hall
     */
    public function markAsClaimed($id) {
        error_log("🔄 [REQUEST MODEL] markAsClaimed called with ID: $id");
        
        try {
            $updateData = [
                'claimed_at' => date('Y-m-d H:i:s'),
                'claim_status' => 'claimed'
            ];
            
            error_log("📝 [REQUEST MODEL] Update data: " . json_encode($updateData));
            error_log("🎯 [REQUEST MODEL] Updating table: {$this->table}");
            error_log("🔍 [REQUEST MODEL] Where condition: id = $id");
            
            $result = $this->supabase->update($this->table, $updateData, [
                'id' => $id
            ]);
            
            error_log("📊 [REQUEST MODEL] Supabase update result: " . json_encode($result));
            error_log("✅ [REQUEST MODEL] Update successful: " . (!empty($result) ? 'YES' : 'NO'));
            
            return !empty($result);
        } catch (Exception $e) {
            error_log("❌ [REQUEST MODEL] markAsClaimed error: " . $e->getMessage());
            error_log("🔍 [REQUEST MODEL] Stack trace: " . $e->getTraceAsString());
            return false;
        }
    }
    
    /**
     * Get expired claims (approved but not claimed within 3 days)
     */
    public function getExpiredClaims() {
        try {
            $now = date('Y-m-d H:i:s');
            
            // Get all approved requests with expired claim deadline
            $requests = $this->supabase->select(
                $this->table,
                'id,resident_id,certificate_type,claim_deadline,approved_at',
                [
                    'status' => 'Approved',
                    'claim_status' => 'pending_claim',
                    'deleted_at' => ['operator' => 'is', 'value' => 'null']
                ],
                null,
                'claim_deadline.asc'
            );
            
            // Filter expired claims (claim_deadline < now)
            $expired = array_filter($requests, function($req) use ($now) {
                return isset($req['claim_deadline']) && $req['claim_deadline'] < $now;
            });
            
            return array_values($expired);
        } catch (Exception $e) {
            error_log('Request getExpiredClaims error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Soft delete request (move to trash)
     */
    public function softDelete($id, $deletedBy = null) {
        try {
            $updateData = [
                'deleted_at' => date('Y-m-d H:i:s')
            ];
            
            if ($deletedBy) {
                $updateData['deleted_by'] = $deletedBy;
            }
            
            $result = $this->supabase->update($this->table, $updateData, [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('Request softDelete error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Restore deleted request (undo)
     */
    public function restore($id) {
        try {
            $result = $this->supabase->update($this->table, [
                'deleted_at' => null,
                'deleted_by' => null
            ], [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('Request restore error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get deleted requests (trash bin)
     */
    public function getDeleted($limit = 50) {
        try {
            $requests = $this->supabase->select(
                $this->table,
                '*',
                [
                    'deleted_at' => ['operator' => 'is.not', 'value' => 'null']
                ],
                $limit,
                'deleted_at.desc'
            );
            
            // Attach resident details
            foreach ($requests as &$request) {
                $residents = $this->supabase->select('profiles', 'first_name,last_name,email', [
                    'user_id' => $request['resident_id']
                ], 1, null);
                
                if (!empty($residents)) {
                    $resident = $residents[0];
                    $request['resident_name'] = $resident['first_name'] . ' ' . $resident['last_name'];
                    $request['resident_email'] = $resident['email'];
                } else {
                    $request['resident_name'] = 'Unknown';
                    $request['resident_email'] = '';
                }
            }
            
            return $requests;
        } catch (Exception $e) {
            error_log('Request getDeleted error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Permanently delete expired claims
     */
    public function deleteExpiredClaims() {
        try {
            $expired = $this->getExpiredClaims();
            $deletedCount = 0;
            
            foreach ($expired as $request) {
                if ($this->softDelete($request['id'])) {
                    $deletedCount++;
                    error_log("Auto-deleted expired claim: {$request['id']} (deadline: {$request['claim_deadline']})");
                }
            }
            
            return $deletedCount;
        } catch (Exception $e) {
            error_log('Request deleteExpiredClaims error: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Deny request and move to trash in one operation
     */
    public function denyAndTrash($id, $denialReason, $deletedBy = null) {
        try {
            // Simply mark as Denied - no trash bin complexity
            $updateData = [
                'status' => 'Denied',
                'denial_reason' => $denialReason,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            $result = $this->supabase->update($this->table, $updateData, [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('Request denyAndTrash error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Undo approve - revert approved request back to pending
     */
    public function undoApprove($id) {
        try {
            $updateData = [
                'status' => 'Pending',
                'claim_deadline' => null,
                'claim_status' => null,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            $result = $this->supabase->update($this->table, $updateData, [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('Request undoApprove error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Undo deny - revert denied request back to its original status
     */
    public function undoDeny($id, $targetStatus = 'Pending') {
        try {
            $updateData = [
                'status' => $targetStatus,
                'denial_reason' => null,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            // If restoring to Approved, restore claim-related fields
            if ($targetStatus === 'Approved') {
                $claimDeadline = date('Y-m-d H:i:s', strtotime('+3 days'));
                $updateData['claim_deadline'] = $claimDeadline;
                $updateData['claim_status'] = 'pending_claim';
            }
            
            $result = $this->supabase->update($this->table, $updateData, [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('Request undoDeny error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Undo mark claimed - revert claimed status back to pending claim
     */
    public function undoMarkClaimed($id) {
        try {
            $updateData = [
                'claim_status' => 'pending_claim',
                'claimed_at' => null,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            $result = $this->supabase->update($this->table, $updateData, [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('Request undoMarkClaimed error: ' . $e->getMessage());
            return false;
        }
    }
}
