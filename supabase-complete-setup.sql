-- ============================================
-- BARANGAY VUE-PHP SYSTEM - COMPLETE SUPABASE SETUP
-- ============================================
-- 
-- This file contains ALL SQL commands needed to set up
-- the Supabase database for the Vue-PHP Barangay System.
--
-- INSTRUCTIONS:
-- 1. Create buckets via Supabase UI first (avatars, documents, certificates)
-- 2. Copy and paste this entire file into Supabase SQL Editor
-- 3. Click "Run" to execute all commands
--
-- ============================================

-- ============================================
-- PART 1: DROP EXISTING TABLES (Clean Setup)
-- ============================================

DROP TABLE IF EXISTS public.file_uploads CASCADE;
DROP TABLE IF EXISTS public.notifications CASCADE;
DROP TABLE IF EXISTS public.activity_logs CASCADE;
DROP TABLE IF EXISTS public.certificate_requests CASCADE;
DROP TABLE IF EXISTS public.user_roles CASCADE;
DROP TABLE IF EXISTS public.profiles CASCADE;

-- ============================================
-- PART 2: CREATE TABLES
-- ============================================

-- 1. PROFILES TABLE
CREATE TABLE public.profiles (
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
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    deleted_at TIMESTAMP WITH TIME ZONE NULL
);

-- 2. USER ROLES TABLE
CREATE TABLE public.user_roles (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES public.profiles(user_id) ON DELETE CASCADE,
    role VARCHAR(50) NOT NULL CHECK (role IN ('admin', 'resident')),
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    UNIQUE(user_id, role)
);

-- 3. CERTIFICATE REQUESTS TABLE
CREATE TABLE public.certificate_requests (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    resident_id UUID NOT NULL REFERENCES public.profiles(user_id) ON DELETE CASCADE,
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
    date_requested TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    date_processed TIMESTAMP WITH TIME ZONE,
    valid_id_file TEXT,
    documents JSONB DEFAULT '[]'::jsonb,
    denial_reason TEXT,
    certificate_path TEXT,
    approved_by UUID REFERENCES public.profiles(user_id),
    approved_at TIMESTAMP WITH TIME ZONE,
    deleted_at TIMESTAMP WITH TIME ZONE NULL,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

-- 4. ACTIVITY LOGS TABLE
CREATE TABLE public.activity_logs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES public.profiles(user_id) ON DELETE CASCADE,
    action VARCHAR(255) NOT NULL,
    entity_type VARCHAR(50),
    entity_id UUID,
    details JSONB DEFAULT '{}'::jsonb,
    ip_address INET,
    user_agent TEXT,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

-- 5. NOTIFICATIONS TABLE
CREATE TABLE public.notifications (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES public.profiles(user_id) ON DELETE CASCADE,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type VARCHAR(50) DEFAULT 'info' CHECK (type IN ('info', 'success', 'warning', 'error')),
    read_at TIMESTAMP WITH TIME ZONE NULL,
    related_id UUID,
    related_type VARCHAR(50),
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

-- 6. FILE UPLOADS TABLE
CREATE TABLE public.file_uploads (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id UUID NOT NULL REFERENCES public.profiles(user_id) ON DELETE CASCADE,
    request_id UUID REFERENCES public.certificate_requests(id) ON DELETE CASCADE,
    filename VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_path TEXT NOT NULL,
    file_size INTEGER NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    upload_type VARCHAR(50) NOT NULL CHECK (upload_type IN ('avatar', 'document', 'valid_id', 'certificate')),
    related_id UUID,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

-- ============================================
-- PART 3: CREATE INDEXES
-- ============================================

-- Profiles indexes
CREATE INDEX idx_profiles_user_id ON public.profiles(user_id);
CREATE INDEX idx_profiles_email ON public.profiles(email);
CREATE INDEX idx_profiles_status ON public.profiles(status);
CREATE INDEX idx_profiles_deleted_at ON public.profiles(deleted_at);
CREATE INDEX idx_profiles_created_at ON public.profiles(created_at);

-- User roles indexes
CREATE INDEX idx_user_roles_user_id ON public.user_roles(user_id);
CREATE INDEX idx_user_roles_role ON public.user_roles(role);

-- Certificate requests indexes
CREATE INDEX idx_certificate_requests_resident_id ON public.certificate_requests(resident_id);
CREATE INDEX idx_certificate_requests_status ON public.certificate_requests(status);
CREATE INDEX idx_certificate_requests_certificate_type ON public.certificate_requests(certificate_type);
CREATE INDEX idx_certificate_requests_date_requested ON public.certificate_requests(date_requested);
CREATE INDEX idx_certificate_requests_deleted_at ON public.certificate_requests(deleted_at);

-- Activity logs indexes
CREATE INDEX idx_activity_logs_user_id ON public.activity_logs(user_id);
CREATE INDEX idx_activity_logs_action ON public.activity_logs(action);
CREATE INDEX idx_activity_logs_entity_type ON public.activity_logs(entity_type);
CREATE INDEX idx_activity_logs_created_at ON public.activity_logs(created_at);

-- Notifications indexes
CREATE INDEX idx_notifications_user_id ON public.notifications(user_id);
CREATE INDEX idx_notifications_read_at ON public.notifications(read_at);
CREATE INDEX idx_notifications_created_at ON public.notifications(created_at);

-- File uploads indexes
CREATE INDEX idx_file_uploads_user_id ON public.file_uploads(user_id);
CREATE INDEX idx_file_uploads_request_id ON public.file_uploads(request_id);
CREATE INDEX idx_file_uploads_upload_type ON public.file_uploads(upload_type);
CREATE INDEX idx_file_uploads_related_id ON public.file_uploads(related_id);

-- ============================================
-- PART 4: CREATE TRIGGERS
-- ============================================

-- Trigger function to update updated_at timestamp
CREATE OR REPLACE FUNCTION public.update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = NOW();
    RETURN NEW;
END;
$$ language 'plpgsql';

-- Apply trigger to profiles table
CREATE TRIGGER update_profiles_updated_at 
    BEFORE UPDATE ON public.profiles 
    FOR EACH ROW EXECUTE FUNCTION public.update_updated_at_column();

-- Apply trigger to certificate_requests table
CREATE TRIGGER update_certificate_requests_updated_at 
    BEFORE UPDATE ON public.certificate_requests 
    FOR EACH ROW EXECUTE FUNCTION public.update_updated_at_column();

-- Trigger function to auto-set date_processed when status changes
CREATE OR REPLACE FUNCTION public.set_date_processed()
RETURNS TRIGGER AS $$
BEGIN
    IF NEW.status IN ('Approved', 'Denied') AND OLD.status = 'Pending' THEN
        NEW.date_processed = NOW();
    END IF;
    RETURN NEW;
END;
$$ language 'plpgsql';

-- Apply trigger to certificate_requests table
CREATE TRIGGER set_certificate_date_processed
    BEFORE UPDATE ON public.certificate_requests
    FOR EACH ROW EXECUTE FUNCTION public.set_date_processed();

-- ============================================
-- PART 5: INSERT DEFAULT DATA
-- ============================================

-- Insert default admin user (password: 'password')
INSERT INTO public.profiles (email, password_hash, first_name, last_name, age, address, contact, status)
VALUES (
    'admin@barangay.com', 
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 
    'Admin', 
    'User', 
    30, 
    'Barangay Office', 
    '09123456789', 
    'Active'
);

-- Assign admin role
INSERT INTO public.user_roles (user_id, role)
SELECT user_id, 'admin' FROM public.profiles WHERE email = 'admin@barangay.com';

-- Insert sample resident (password: 'password')
INSERT INTO public.profiles (email, password_hash, first_name, last_name, age, address, contact, status)
VALUES (
    'resident@example.com', 
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 
    'John', 
    'Doe', 
    25, 
    '123 Main Street', 
    '09987654321', 
    'Active'
);

-- Assign resident role
INSERT INTO public.user_roles (user_id, role)
SELECT user_id, 'resident' FROM public.profiles WHERE email = 'resident@example.com';

-- ============================================
-- PART 6: ENABLE ROW LEVEL SECURITY
-- ============================================

ALTER TABLE public.profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.user_roles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.certificate_requests ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.activity_logs ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.notifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.file_uploads ENABLE ROW LEVEL SECURITY;

-- ============================================
-- PART 7: CREATE RLS POLICIES FOR TABLES
-- ============================================

-- PROFILES TABLE POLICIES
CREATE POLICY "Service role has full access to profiles"
    ON public.profiles
    FOR ALL
    TO service_role
    USING (true)
    WITH CHECK (true);

CREATE POLICY "Anyone can view active profiles"
    ON public.profiles
    FOR SELECT
    TO anon
    USING (status = 'Active' AND deleted_at IS NULL);

-- USER ROLES TABLE POLICIES
CREATE POLICY "Service role has full access to user_roles"
    ON public.user_roles
    FOR ALL
    TO service_role
    USING (true)
    WITH CHECK (true);

-- CERTIFICATE REQUESTS TABLE POLICIES
CREATE POLICY "Service role has full access to certificate_requests"
    ON public.certificate_requests
    FOR ALL
    TO service_role
    USING (true)
    WITH CHECK (true);

-- ACTIVITY LOGS TABLE POLICIES
CREATE POLICY "Service role has full access to activity_logs"
    ON public.activity_logs
    FOR ALL
    TO service_role
    USING (true)
    WITH CHECK (true);

-- NOTIFICATIONS TABLE POLICIES
CREATE POLICY "Service role has full access to notifications"
    ON public.notifications
    FOR ALL
    TO service_role
    USING (true)
    WITH CHECK (true);

-- FILE UPLOADS TABLE POLICIES
CREATE POLICY "Service role has full access to file_uploads"
    ON public.file_uploads
    FOR ALL
    TO service_role
    USING (true)
    WITH CHECK (true);

-- ============================================
-- PART 8: STORAGE BUCKET POLICIES
-- ============================================
-- NOTE: Storage policies CANNOT be created via SQL Editor!
-- You must create them through the Supabase UI.
--
-- INSTRUCTIONS:
-- 1. Create buckets via Supabase UI first:
--    - avatars (public, 5MB, image/jpeg,image/png,image/gif)
--    - documents (private, 10MB, application/pdf,image/jpeg,image/png)
--    - certificates (private, 5MB, application/pdf)
--
-- 2. Add policies via UI:
--    Go to Storage > Click bucket > Policies tab > New Policy
--
-- OR use the Supabase Dashboard SQL Editor with postgres role
-- (not available in standard SQL Editor)
--
-- See SUPABASE_SETUP_COMPLETE_GUIDE.md Step 4 for detailed instructions
-- ============================================

-- ============================================
-- PART 9: HELPER FUNCTIONS
-- ============================================

-- Function to get user role
CREATE OR REPLACE FUNCTION public.get_user_role(p_user_id UUID)
RETURNS VARCHAR AS $$
DECLARE
    v_role VARCHAR;
BEGIN
    SELECT role INTO v_role
    FROM public.user_roles
    WHERE user_id = p_user_id
    LIMIT 1;
    
    RETURN v_role;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to check if user is admin
CREATE OR REPLACE FUNCTION public.is_admin(p_user_id UUID)
RETURNS BOOLEAN AS $$
BEGIN
    RETURN EXISTS (
        SELECT 1 FROM public.user_roles
        WHERE user_id = p_user_id AND role = 'admin'
    );
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to log activity
CREATE OR REPLACE FUNCTION public.log_activity(
    p_user_id UUID,
    p_action VARCHAR,
    p_entity_type VARCHAR DEFAULT NULL,
    p_entity_id UUID DEFAULT NULL,
    p_details JSONB DEFAULT '{}'::jsonb,
    p_ip_address INET DEFAULT NULL,
    p_user_agent TEXT DEFAULT NULL
)
RETURNS UUID AS $$
DECLARE
    v_log_id UUID;
BEGIN
    INSERT INTO public.activity_logs (
        user_id, action, entity_type, entity_id, details, ip_address, user_agent
    )
    VALUES (
        p_user_id, p_action, p_entity_type, p_entity_id, p_details, p_ip_address, p_user_agent
    )
    RETURNING id INTO v_log_id;
    
    RETURN v_log_id;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Function to create notification
CREATE OR REPLACE FUNCTION public.create_notification(
    p_user_id UUID,
    p_title VARCHAR,
    p_message TEXT,
    p_type VARCHAR DEFAULT 'info',
    p_related_id UUID DEFAULT NULL,
    p_related_type VARCHAR DEFAULT NULL
)
RETURNS UUID AS $$
DECLARE
    v_notification_id UUID;
BEGIN
    INSERT INTO public.notifications (
        user_id, title, message, type, related_id, related_type
    )
    VALUES (
        p_user_id, p_title, p_message, p_type, p_related_id, p_related_type
    )
    RETURNING id INTO v_notification_id;
    
    RETURN v_notification_id;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- ============================================
-- SETUP COMPLETE!
-- ============================================
-- 
-- Verify setup with these queries:
--
-- SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'public';
-- -- Should return 6
--
-- SELECT email, first_name, last_name, status FROM public.profiles;
-- -- Should show admin and resident users
--
-- SELECT p.email, ur.role FROM public.profiles p
-- JOIN public.user_roles ur ON p.user_id = ur.user_id;
-- -- Should show admin and resident roles
--
-- ============================================
