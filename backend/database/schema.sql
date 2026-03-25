-- Barangay Certificate System Database Schema

-- Drop existing tables
DROP TABLE IF EXISTS file_uploads CASCADE;
DROP TABLE IF EXISTS notifications CASCADE;
DROP TABLE IF EXISTS activity_logs CASCADE;
DROP TABLE IF EXISTS certificate_requests CASCADE;
DROP TABLE IF EXISTS user_roles CASCADE;
DROP TABLE IF EXISTS profiles CASCADE;

-- Create profiles table
CREATE TABLE profiles (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID UNIQUE NOT NULL DEFAULT gen_random_uuid(),
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100),
    age INTEGER CHECK (age > 0 AND age <= 150),
    date_of_birth DATE,
    address TEXT NOT NULL,
    contact VARCHAR(20) NOT NULL CHECK (contact ~ '^09[0-9]{9}$'),
    avatar_url TEXT,
    status VARCHAR(50) DEFAULT 'Pending Approval' CHECK (status IN ('Pending Approval', 'Active', 'Inactive')),
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW(),
    deleted_at TIMESTAMP NULL
);

-- Create user_roles table
CREATE TABLE user_roles (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES profiles(user_id) ON DELETE CASCADE,
    role VARCHAR(50) NOT NULL CHECK (role IN ('admin', 'resident')),
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE(user_id, role)
);

-- Create certificate_requests table
CREATE TABLE certificate_requests (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    resident_id UUID NOT NULL REFERENCES profiles(user_id) ON DELETE CASCADE,
    certificate_type VARCHAR(100) NOT NULL CHECK (certificate_type IN (
        'Barangay Clearance',
        'Application for Solo Parent', 
        'Certificate of Residency',
        'Certificate of Low Income',
        'Oath of Undertaking',
        'Business Permit'
    )),
    purpose TEXT NOT NULL CHECK (LENGTH(purpose) >= 10),
    notes TEXT,
    status VARCHAR(50) DEFAULT 'Pending' CHECK (status IN ('Pending', 'Approved', 'Denied')),
    date_requested TIMESTAMP DEFAULT NOW(),
    date_processed TIMESTAMP,
    valid_id_file TEXT,
    documents JSONB DEFAULT '[]'::jsonb,
    denial_reason TEXT,
    deleted_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW()
);

-- Create activity_logs table
CREATE TABLE activity_logs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES profiles(user_id) ON DELETE CASCADE,
    action VARCHAR(255) NOT NULL,
    details JSONB DEFAULT '{}'::jsonb,
    ip_address INET,
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT NOW()
);

-- Create notifications table
CREATE TABLE notifications (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES profiles(user_id) ON DELETE CASCADE,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type VARCHAR(50) DEFAULT 'info' CHECK (type IN ('info', 'success', 'warning', 'error')),
    read_at TIMESTAMP NULL,
    related_id UUID,
    related_type VARCHAR(50),
    created_at TIMESTAMP DEFAULT NOW()
);

-- Create file_uploads table
CREATE TABLE file_uploads (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES profiles(user_id) ON DELETE CASCADE,
    request_id UUID REFERENCES certificate_requests(id) ON DELETE CASCADE,
    filename VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_path TEXT NOT NULL,
    file_size INTEGER NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    upload_type VARCHAR(50) NOT NULL CHECK (upload_type IN ('avatar', 'document', 'valid_id', 'certificate')),
    related_id UUID,
    created_at TIMESTAMP DEFAULT NOW()
);

-- Create indexes
CREATE INDEX idx_profiles_user_id ON profiles(user_id);
CREATE INDEX idx_profiles_email ON profiles(email);
CREATE INDEX idx_profiles_status ON profiles(status);
CREATE INDEX idx_profiles_deleted_at ON profiles(deleted_at);
CREATE INDEX idx_profiles_created_at ON profiles(created_at);

CREATE INDEX idx_user_roles_user_id ON user_roles(user_id);
CREATE INDEX idx_user_roles_role ON user_roles(role);

CREATE INDEX idx_certificate_requests_resident_id ON certificate_requests(resident_id);
CREATE INDEX idx_certificate_requests_status ON certificate_requests(status);
CREATE INDEX idx_certificate_requests_certificate_type ON certificate_requests(certificate_type);
CREATE INDEX idx_certificate_requests_date_requested ON certificate_requests(date_requested);
CREATE INDEX idx_certificate_requests_deleted_at ON certificate_requests(deleted_at);

CREATE INDEX idx_activity_logs_user_id ON activity_logs(user_id);
CREATE INDEX idx_activity_logs_action ON activity_logs(action);
CREATE INDEX idx_activity_logs_created_at ON activity_logs(created_at);

CREATE INDEX idx_notifications_user_id ON notifications(user_id);
CREATE INDEX idx_notifications_read_at ON notifications(read_at);
CREATE INDEX idx_notifications_created_at ON notifications(created_at);

CREATE INDEX idx_file_uploads_user_id ON file_uploads(user_id);
CREATE INDEX idx_file_uploads_request_id ON file_uploads(request_id);
CREATE INDEX idx_file_uploads_upload_type ON file_uploads(upload_type);
CREATE INDEX idx_file_uploads_related_id ON file_uploads(related_id);

-- Create triggers
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = NOW();
    RETURN NEW;
END;
$$ language 'plpgsql';

CREATE TRIGGER update_profiles_updated_at 
    BEFORE UPDATE ON profiles 
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_certificate_requests_updated_at 
    BEFORE UPDATE ON certificate_requests 
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

-- Auto-set date_processed when status changes
CREATE OR REPLACE FUNCTION set_date_processed()
RETURNS TRIGGER AS $$
BEGIN
    IF NEW.status IN ('Approved', 'Denied') AND OLD.status = 'Pending' THEN
        NEW.date_processed = NOW();
    END IF;
    RETURN NEW;
END;
$$ language 'plpgsql';

CREATE TRIGGER set_certificate_date_processed
    BEFORE UPDATE ON certificate_requests
    FOR EACH ROW EXECUTE FUNCTION set_date_processed();

-- Insert default admin user
INSERT INTO profiles (email, password_hash, first_name, last_name, age, address, contact, status)
VALUES ('admin@barangay.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Admin', 'User', 30, 'Barangay Office', '09123456789', 'Active');

INSERT INTO user_roles (user_id, role)
SELECT user_id, 'admin' FROM profiles WHERE email = 'admin@barangay.com';

-- Insert sample resident
INSERT INTO profiles (email, password_hash, first_name, last_name, age, address, contact, status)
VALUES ('resident@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'John', 'Doe', 25, '123 Main Street', '09987654321', 'Active');

INSERT INTO user_roles (user_id, role)
SELECT user_id, 'resident' FROM profiles WHERE email = 'resident@example.com';
