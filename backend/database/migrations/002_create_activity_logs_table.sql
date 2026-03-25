-- Migration: Create activity_logs table
-- Purpose: Track user activities and system events for audit and reporting
-- Requirements: 12.1

-- Create activity_logs table
CREATE TABLE IF NOT EXISTS activity_logs (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  user_id UUID REFERENCES profiles(user_id) ON DELETE SET NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(50) NOT NULL,
  entity_id UUID,
  details JSONB,
  ip_address VARCHAR(45),
  user_agent TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Create indexes for performance
CREATE INDEX IF NOT EXISTS idx_activity_logs_user_id ON activity_logs(user_id);
CREATE INDEX IF NOT EXISTS idx_activity_logs_created_at ON activity_logs(created_at);
CREATE INDEX IF NOT EXISTS idx_activity_logs_action ON activity_logs(action);
CREATE INDEX IF NOT EXISTS idx_activity_logs_entity_type ON activity_logs(entity_type);

-- Add comment to table
COMMENT ON TABLE activity_logs IS 'Stores audit trail of user activities and system events';
COMMENT ON COLUMN activity_logs.action IS 'Action performed (e.g., login, logout, create_resident, approve_request)';
COMMENT ON COLUMN activity_logs.entity_type IS 'Type of entity affected (e.g., user, resident, request)';
COMMENT ON COLUMN activity_logs.entity_id IS 'ID of the affected entity';
COMMENT ON COLUMN activity_logs.details IS 'Additional details about the action in JSON format';
