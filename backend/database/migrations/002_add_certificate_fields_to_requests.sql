-- Add certificate-related fields to requests table
ALTER TABLE requests 
ADD COLUMN IF NOT EXISTS certificate_path VARCHAR(500),
ADD COLUMN IF NOT EXISTS approved_by UUID REFERENCES users(id),
ADD COLUMN IF NOT EXISTS approved_at TIMESTAMP,
ADD COLUMN IF NOT EXISTS denial_reason TEXT;

-- Add index for approved_by
CREATE INDEX IF NOT EXISTS idx_requests_approved_by ON requests(approved_by);
