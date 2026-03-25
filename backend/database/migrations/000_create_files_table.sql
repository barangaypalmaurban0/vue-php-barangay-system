-- Migration: Create files table (alternative name for file_uploads)
-- This migration creates the files table with all required columns
-- Requirements: 2.3, 3.4
-- Note: This is for reference. The actual table is named 'file_uploads' in schema.sql

-- Create files table with all required columns
CREATE TABLE IF NOT EXISTS files (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES profiles(user_id) ON DELETE CASCADE,
    request_id UUID REFERENCES certificate_requests(id) ON DELETE CASCADE,
    filename VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_type VARCHAR(50) NOT NULL,
    file_size INTEGER NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    upload_type VARCHAR(50) NOT NULL CHECK (upload_type IN ('avatar', 'document', 'certificate')),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Create indexes for user_id and request_id
CREATE INDEX IF NOT EXISTS idx_files_user_id ON files(user_id);
CREATE INDEX IF NOT EXISTS idx_files_request_id ON files(request_id);
CREATE INDEX IF NOT EXISTS idx_files_upload_type ON files(upload_type);
CREATE INDEX IF NOT EXISTS idx_files_created_at ON files(created_at);

-- Add comments for documentation
COMMENT ON TABLE files IS 'Stores file metadata for avatars, documents, and certificates';
COMMENT ON COLUMN files.user_id IS 'References the user who uploaded the file';
COMMENT ON COLUMN files.request_id IS 'References the certificate request this file is associated with (nullable for avatars)';
COMMENT ON COLUMN files.filename IS 'Unique filename stored on server';
COMMENT ON COLUMN files.original_name IS 'Original filename from user upload';
COMMENT ON COLUMN files.file_type IS 'MIME type of the file';
COMMENT ON COLUMN files.file_size IS 'File size in bytes';
COMMENT ON COLUMN files.file_path IS 'Full path to the file on server';
COMMENT ON COLUMN files.upload_type IS 'Type of upload: avatar, document, or certificate';
