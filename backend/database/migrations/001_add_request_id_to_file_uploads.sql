-- Migration: Add request_id column to file_uploads table
-- This migration adds proper request association to the file_uploads table
-- Requirements: 2.3, 3.4

-- Add request_id column with foreign key constraint
ALTER TABLE file_uploads 
ADD COLUMN request_id UUID REFERENCES certificate_requests(id) ON DELETE CASCADE;

-- Create index for request_id for better query performance
CREATE INDEX idx_file_uploads_request_id ON file_uploads(request_id);

-- Update upload_type constraint to include 'certificate' type
ALTER TABLE file_uploads 
DROP CONSTRAINT IF EXISTS file_uploads_upload_type_check;

ALTER TABLE file_uploads 
ADD CONSTRAINT file_uploads_upload_type_check 
CHECK (upload_type IN ('avatar', 'document', 'valid_id', 'certificate'));

-- Add comment to explain the table structure
COMMENT ON TABLE file_uploads IS 'Stores file metadata for avatars, documents, valid IDs, and certificates';
COMMENT ON COLUMN file_uploads.user_id IS 'References the user who uploaded the file';
COMMENT ON COLUMN file_uploads.request_id IS 'References the certificate request this file is associated with (nullable for avatars)';
COMMENT ON COLUMN file_uploads.related_id IS 'Generic relation ID for backward compatibility';
COMMENT ON COLUMN file_uploads.upload_type IS 'Type of upload: avatar, document, valid_id, or certificate';
