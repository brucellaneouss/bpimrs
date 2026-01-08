-- IPIS Database Schema

CREATE DATABASE IF NOT EXISTS ipis;
USE ipis;

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'municipal', 'barangay', 'household_encoder') NOT NULL,
    municipality_id INT NULL,
    barangay_id INT NULL,
    phone VARCHAR(20),
    email VARCHAR(100),
    profile_pic VARCHAR(255) DEFAULT 'images/default-profile.png',
    reset_token VARCHAR(64) NULL,
    reset_expires DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Municipalities table
CREATE TABLE municipalities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL
);

-- Barangays table
CREATE TABLE barangays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    municipality_id INT NOT NULL,
    FOREIGN KEY (municipality_id) REFERENCES municipalities(id) ON DELETE CASCADE
);

-- Households table
CREATE TABLE households (
    id VARCHAR(50) PRIMARY KEY,
    household_number VARCHAR(50) UNIQUE,
    date_registered DATE NOT NULL,
    barangay_id INT NOT NULL,
    sitio_purok VARCHAR(100), -- Sitio/Purok
    barangay_name VARCHAR(100), -- Barangay
    pwd_household_member ENUM('Yes', 'No') DEFAULT 'No',
    pwd_id_card_number VARCHAR(50),
    respondent_lastname VARCHAR(50),
    respondent_firstname VARCHAR(50),
    respondent_middlename VARCHAR(50),
    respondent_relationship_to_head VARCHAR(50),
    respondent_contact_number VARCHAR(20),
    ethnicity ENUM('IP Household', 'Non-IP') DEFAULT 'Non-IP',
    ip_tribe VARCHAR(100),
    ip_household_member_name VARCHAR(100),
    socioeconomic_status ENUM('NHTS 4Ps', 'NHTS Non-4Ps', 'Non-NHTS') DEFAULT 'Non-NHTS',
    nhts_household_number VARCHAR(50),
    water_source ENUM('Level I – Point Source', 'Level II – Communal Faucet', 'Level III – Individual Connection', 'Others') NOT NULL,
    sanitation_type ENUM('A — Pour-flush type connected to septic tank', 'B — Pour-flush toilet connected to septic tank AND sewerage system', 'C — Ventilated Pit (VIP) latrine', 'D — Water-sealed toilet', 'E — Overhung latrine', 'F — Open pit latrine', 'G — Without toilet') NOT NULL,
    solid_waste_management ENUM('A — Waste segregation', 'B — Backyard composting', 'C — Recycling/reuse', 'D — Municipal collection', 'E — Others') NOT NULL,
    verified_by VARCHAR(100),
    position VARCHAR(100),
    date_verified DATE,
    signature_head VARCHAR(255), -- file path
    signature_officer VARCHAR(255), -- file path
    monthly_income DECIMAL(10,2),
    monthly_expenses DECIMAL(10,2),
    primary_income_source VARCHAR(255),
    secondary_income_source VARCHAR(255),
    government_beneficiaries VARCHAR(255), -- comma-separated values
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (barangay_id) REFERENCES barangays(id) ON DELETE CASCADE
);

-- Residents table (modified for household profiling)
CREATE TABLE residents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id VARCHAR(50),
    lastname VARCHAR(50) NOT NULL,
    firstname VARCHAR(50) NOT NULL,
    middlename VARCHAR(50),
    birthdate DATE NOT NULL,
    age INT, -- auto-computed
    sex ENUM('M', 'F') NOT NULL,
    civil_status ENUM('S', 'M', 'W', 'SP', 'C') NOT NULL,
    relationship_to_head ENUM('1', '2', '3', '4', '5') NOT NULL, -- 1-Head, 2-Spouse, 3-Son, 4-Daughter, 5-Others
    philhealth_id VARCHAR(50),
    philhealth_membership_type ENUM('M', 'D'), -- M-Member, D-Dependent
    philhealth_category ENUM('FEG', 'FEP', 'IE', 'N', 'SC', 'IP', 'U'),
    medical_history VARCHAR(255), -- e.g., HPN, DM, TB, S, etc.
    last_menstrual_period DATE, -- for WRA females
    using_fp_method ENUM('Yes', 'No'), -- for WRA females
    fp_method VARCHAR(100), -- Family Planning Method Used
    family_planning_method ENUM('None', 'COC', 'POP', 'Injectables', 'IUD', 'Condom', 'LAM', 'BTL', 'Implant', 'BDM', 'DPT', 'Withdrawal', 'Others'), -- Family Planning Method Used dropdown
    fp_status ENUM('NA', 'CU', 'CM', 'CC', 'DO', 'R') NULL, -- FP Status: NA-New Acceptor, CU-Current User, CM-Changing Method, CC-Changing Clinic, DO-Dropout, R-Restarter
    age_health_risk_group ENUM('N', 'I', 'U', 'S', 'A', 'AB', 'WRA', 'AP', 'P', 'PP', 'PWD', 'SC'), -- Classification by Age/Health Risk Group
    educational_attainment ENUM('N', 'K', 'ES', 'EG', 'HS', 'HG', 'V', 'CU', 'CG', 'PG'), -- Educational Attainment
    religion VARCHAR(100), -- e.g., Roman Catholic, Baptist, etc.
    occupation VARCHAR(100),
    quarter ENUM('1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter'), -- Group by quarter
    qr_code VARCHAR(255),
    barangay_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE,
    FOREIGN KEY (barangay_id) REFERENCES barangays(id) ON DELETE CASCADE
);


-- Reports table
CREATE TABLE reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type ENUM('case_summon', 'population') NOT NULL,
    data JSON,
    barangay_id INT NOT NULL,
    date_created TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (barangay_id) REFERENCES barangays(id) ON DELETE CASCADE
);

-- Messages table
CREATE TABLE messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    recipient_id INT NULL, -- NULL for broadcast messages
    recipient_role ENUM('admin', 'municipal', 'barangay', 'household_encoder') NULL, -- NULL for direct messages
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_read BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Message attachments table
CREATE TABLE message_attachments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id INT NOT NULL,
    filename VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size INT NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE
);

-- Household Agricultural Products table
CREATE TABLE household_agricultural_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id VARCHAR(50) NOT NULL,
    product_type VARCHAR(100) NOT NULL,
    quantity INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE
);

-- Household Other Products table
CREATE TABLE household_other_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id VARCHAR(50) NOT NULL,
    product_type VARCHAR(100) NOT NULL,
    quantity INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE
);

-- Household Animals table
CREATE TABLE household_animals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id VARCHAR(50) NOT NULL,
    animal_species VARCHAR(100) NOT NULL,
    animal_name VARCHAR(100),
    male_count INT NOT NULL DEFAULT 0,
    female_count INT NOT NULL DEFAULT 0,
    vaccinated_count INT NOT NULL DEFAULT 0,
    not_vaccinated_count INT NOT NULL DEFAULT 0,
    total_quantity INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE
);

-- Certificate issuances table
CREATE TABLE certificate_issuances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    certificate_type VARCHAR(255) NOT NULL,
    barangay_id INT NOT NULL,
    resident_id INT NOT NULL,
    issued_by INT NOT NULL,
    issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (barangay_id) REFERENCES barangays(id) ON DELETE CASCADE,
    FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE CASCADE,
    FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE CASCADE
);

-- Insert initial municipalities
INSERT INTO municipalities (name) VALUES
('Almeria'),
('Biliran'),
('Cabucgayan'),
('Caibiran'),
('Culaba'),
('Kawayan'),
('Maripipi'),
('Naval');

-- Insert admin user (password: admin123 hashed)
INSERT INTO users (username, password, role) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- Add password reset columns to existing users table (run this if table already exists)
-- ALTER TABLE users ADD COLUMN reset_token VARCHAR(64) NULL;
-- ALTER TABLE users ADD COLUMN reset_expires DATETIME NULL;
