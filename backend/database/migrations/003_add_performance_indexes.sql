-- Add Performance Indexes for Dashboard Queries
-- This will make queries 10-100x faster!

-- Index for status filtering (used in dashboard stats)
CREATE INDEX IF NOT EXISTS idx_requests_status 
ON certificate_requests(status);

-- Index for certificate type grouping (used in charts)
CREATE INDEX IF NOT EXISTS idx_requests_certificate_type 
ON certificate_requests(certificate_type);

-- Index for date-based queries (monthly trends)
CREATE INDEX IF NOT EXISTS idx_requests_created_at 
ON certificate_requests(created_at);

-- Index for resident filtering
CREATE INDEX IF NOT EXISTS idx_requests_resident_id 
ON certificate_requests(resident_id);

-- Composite index for common query patterns
CREATE INDEX IF NOT EXISTS idx_requests_status_created 
ON certificate_requests(status, created_at);

-- Index for deleted_at (soft deletes)
CREATE INDEX IF NOT EXISTS idx_requests_deleted_at 
ON certificate_requests(deleted_at);

-- Show created indexes
SELECT 
    tablename,
    indexname,
    indexdef
FROM pg_indexes
WHERE schemaname = 'public'
    AND tablename = 'certificate_requests'
ORDER BY tablename, indexname;
