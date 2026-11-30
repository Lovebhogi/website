CREATE DATABASE IF NOT EXISTS alumni_registration
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE alumni_registration;

CREATE TABLE IF NOT EXISTS alumni_registrations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    registration_code CHAR(20) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    address VARCHAR(255) NOT NULL,
    graduation_batch VARCHAR(80) NOT NULL,
    current_position VARCHAR(160) DEFAULT NULL,
    phone VARCHAR(40) NOT NULL,
    email VARCHAR(254) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_alumni_registration_code (registration_code),
    KEY idx_alumni_graduation_batch (graduation_batch),
    KEY idx_alumni_created_at (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parent_registrations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    registration_code CHAR(19) NOT NULL,
    parent_name VARCHAR(120) NOT NULL,
    address VARCHAR(255) NOT NULL,
    phone VARCHAR(40) NOT NULL,
    email VARCHAR(254) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parent_registration_code (registration_code),
    KEY idx_parent_registration_created_at (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parent_students (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    parent_registration_id BIGINT UNSIGNED NOT NULL,
    student_name VARCHAR(120) NOT NULL,
    student_class VARCHAR(80) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_parent_student_registration (parent_registration_id),
    CONSTRAINT fk_parent_student_registration
        FOREIGN KEY (parent_registration_id) REFERENCES parent_registrations (id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS guest_registrations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    registration_code CHAR(19) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    phone VARCHAR(40) NOT NULL,
    address VARCHAR(255) DEFAULT NULL,
    email VARCHAR(254) DEFAULT NULL,
    visit_purpose VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_guest_registration_code (registration_code),
    KEY idx_guest_registration_created_at (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS community_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    registration_type ENUM('alumni', 'parent', 'guest') NOT NULL,
    registration_id BIGINT UNSIGNED NOT NULL,
    registration_code CHAR(20) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_community_account_registration (registration_type, registration_id),
    UNIQUE KEY uq_community_account_code (registration_code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS memory_wall_posts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    community_account_id BIGINT UNSIGNED NOT NULL,
    content TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_memory_wall_created_at (created_at),
    KEY idx_memory_wall_account (community_account_id),
    CONSTRAINT fk_memory_wall_account
        FOREIGN KEY (community_account_id) REFERENCES community_accounts (id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS live_stream_settings (
    id TINYINT UNSIGNED NOT NULL,
    platform ENUM('youtube', 'facebook') NOT NULL DEFAULT 'youtube',
    stream_url VARCHAR(512) NOT NULL DEFAULT '',
    is_live TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB;

INSERT IGNORE INTO live_stream_settings (id, platform, stream_url, is_live)
VALUES (1, 'youtube', '', 0);

CREATE TABLE IF NOT EXISTS sub_committees (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    committee_no TINYINT UNSIGNED NOT NULL,
    title_en VARCHAR(180) NOT NULL,
    title_ne VARCHAR(180) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sub_committee_number (committee_no)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS committee_members (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sub_committee_id BIGINT UNSIGNED NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    member_role ENUM('coordinator', 'member', 'student_member') NOT NULL,
    photo_path VARCHAR(255) DEFAULT NULL,
    is_tba TINYINT(1) NOT NULL DEFAULT 0,
    seed_key VARCHAR(16) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_committee_member_seed (seed_key),
    KEY idx_committee_member_order (sub_committee_id, member_role, id),
    CONSTRAINT fk_committee_member_subcommittee
        FOREIGN KEY (sub_committee_id) REFERENCES sub_committees (id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO sub_committees (committee_no, title_en, title_ne) VALUES
    (1, 'Inauguration Session Preparation Sub-Committee', 'उद्घाटन सत्र तयारी उप-समिति'),
    (2, 'Cultural Program Preparation Sub-Committee', 'सांस्कृतिक कार्यक्रम तयारी उप-समिति'),
    (3, 'Science and Technology Exhibition Sub-Committee', 'विज्ञान तथा प्रविधि प्रदर्शनी उप-समिति'),
    (4, 'Arts and Crafts Sub-Committee', 'कला र शिल्प उप-समिति'),
    (5, 'Souvenir Publication Sub-Committee', 'स्मारिका निर्माण उप-समिति'),
    (6, 'Sports and Extracurricular Activities Sub-Committee', 'खेलकुद तथा अतिरिक्त क्रियाकलाप उप-समिति'),
    (7, 'Digital Operations Sub-Committee', 'डिजिटल कार्य सम्बन्धी उप-समिति'),
    (8, 'Municipal-Level Elocution Competition Sub-Committee', 'नगरस्तरीय वक्तृत्वकला प्रतियोगिता उप-समिति'),
    (9, 'Health Camp Management Sub-Committee', 'स्वास्थ्य शिविर संचालन उप-समिति'),
    (10, 'Administrative Preparation Sub-Committee', 'प्रशासनिक कार्य तयारी उप-समिति'),
    (11, 'Advisory Sub-Committee', 'परामर्श उप-समिति'),
    (12, 'Welcome and Hospitality Sub-Committee', 'स्वागत तथा सम्मान उप-समिति'),
    (13, 'Food and Guest Reception Management Sub-Committee', 'भोजन अतिथि सत्कार व्यवस्थापन उप-समिति')
ON DUPLICATE KEY UPDATE
    title_en = VALUES(title_en),
    title_ne = VALUES(title_ne);

INSERT INTO committee_members (sub_committee_id, full_name, member_role, is_tba, seed_key)
SELECT sub.id, seed.full_name, seed.member_role, seed.is_tba, seed.seed_key
FROM sub_committees AS sub
JOIN (
    SELECT 1 AS committee_no, '1-01' AS seed_key, 'Nabin Kumar Safi' AS full_name, 'coordinator' AS member_role, 0 AS is_tba
    UNION ALL SELECT 1, '1-02', 'Ram Kumar Adhikari', 'member', 0
    UNION ALL SELECT 1, '1-03', 'Pankaj Sah', 'member', 0
    UNION ALL SELECT 1, '1-04', 'Priya Darshani Rai', 'member', 0
    UNION ALL SELECT 1, '1-05', 'Diksha Sah', 'member', 0
    UNION ALL SELECT 2, '2-01', 'Uttam Rai', 'coordinator', 0
    UNION ALL SELECT 2, '2-02', 'Susmita Ghimire', 'member', 0
    UNION ALL SELECT 2, '2-03', 'Karina Rai', 'member', 0
    UNION ALL SELECT 2, '2-04', 'Aashika Sah', 'student_member', 0
    UNION ALL SELECT 2, '2-05', 'Pari Karna', 'student_member', 0
    UNION ALL SELECT 2, '2-06', 'Simran Sah', 'student_member', 0
    UNION ALL SELECT 2, '2-07', 'Asmita Yadav', 'student_member', 0
    UNION ALL SELECT 3, '3-01', 'Sonu Agrawal', 'coordinator', 0
    UNION ALL SELECT 3, '3-02', 'Sanjay Kumar Pasman', 'member', 0
    UNION ALL SELECT 3, '3-03', 'Rahul Yadav', 'member', 0
    UNION ALL SELECT 3, '3-04', 'Student Representative 1', 'student_member', 1
    UNION ALL SELECT 3, '3-05', 'Student Representative 2', 'student_member', 1
    UNION ALL SELECT 4, '4-01', 'Hriday Narayan Thakur', 'coordinator', 0
    UNION ALL SELECT 4, '4-02', 'Uttam Rai', 'member', 0
    UNION ALL SELECT 4, '4-03', 'Priyanka Pasman', 'member', 0
    UNION ALL SELECT 4, '4-04', 'Student Representative 1', 'student_member', 1
    UNION ALL SELECT 4, '4-05', 'Student Representative 2', 'student_member', 1
    UNION ALL SELECT 5, '5-01', 'Arun Kumar Pasman', 'coordinator', 0
    UNION ALL SELECT 5, '5-02', 'Ashok Kumar Sah', 'member', 0
    UNION ALL SELECT 5, '5-03', 'Ram Kabir Pasman', 'member', 0
    UNION ALL SELECT 5, '5-04', 'Priya Darshani Rai', 'student_member', 0
    UNION ALL SELECT 5, '5-05', 'Simran Sah', 'student_member', 0
    UNION ALL SELECT 6, '6-01', 'Hriday Narayan Thakur', 'coordinator', 0
    UNION ALL SELECT 6, '6-02', 'Ashok Kumar Sah', 'member', 0
    UNION ALL SELECT 6, '6-03', 'Jibu Kumar Yadav', 'member', 0
    UNION ALL SELECT 6, '6-04', 'Sharada Bhujel', 'member', 0
    UNION ALL SELECT 6, '6-05', 'Tara Katel', 'member', 0
    UNION ALL SELECT 6, '6-06', 'Sabita Yadav', 'member', 0
    UNION ALL SELECT 6, '6-07', 'Param Kumari Yadav', 'member', 0
    UNION ALL SELECT 6, '6-08', 'Tika Sharma', 'student_member', 0
    UNION ALL SELECT 6, '6-09', 'Gunika Sah', 'student_member', 0
    UNION ALL SELECT 7, '7-01', 'Bhogendra Kusawaha', 'coordinator', 0
    UNION ALL SELECT 7, '7-02', 'Suman Yadav', 'member', 0
    UNION ALL SELECT 7, '7-03', 'Anil Pasman', 'member', 0
    UNION ALL SELECT 7, '7-04', 'Pankaj Sah', 'member', 0
    UNION ALL SELECT 7, '7-05', 'Shivam Yadav', 'student_member', 0
    UNION ALL SELECT 7, '7-06', 'Madhu Nayak', 'student_member', 0
    UNION ALL SELECT 7, '7-07', 'Student Representative', 'student_member', 1
    UNION ALL SELECT 8, '8-01', 'Arun Kumar Pasman', 'coordinator', 0
    UNION ALL SELECT 8, '8-02', 'Niraj Kumar Yadav', 'member', 0
    UNION ALL SELECT 8, '8-03', 'Nabin Kumar Safi', 'member', 0
    UNION ALL SELECT 8, '8-04', 'Ram Kabir Pasman', 'member', 0
    UNION ALL SELECT 8, '8-05', 'Student Representative 1', 'student_member', 1
    UNION ALL SELECT 8, '8-06', 'Student Representative 2', 'student_member', 1
    UNION ALL SELECT 8, '8-07', 'Student Representative 3', 'student_member', 1
    UNION ALL SELECT 9, '9-01', 'Ashok Kumar Sah', 'coordinator', 0
    UNION ALL SELECT 9, '9-02', 'Tanu Jha', 'member', 0
    UNION ALL SELECT 9, '9-03', 'Ram Kabir Pasman', 'member', 0
    UNION ALL SELECT 9, '9-04', 'Madhu Nayak', 'student_member', 0
    UNION ALL SELECT 9, '9-05', 'Rashmi Gupta', 'member', 0
    UNION ALL SELECT 9, '9-06', 'Gunika Sah', 'member', 0
    UNION ALL SELECT 10, '10-01', 'Arjun K.C.', 'coordinator', 0
    UNION ALL SELECT 10, '10-02', 'Ram Kabir Pasman', 'member', 0
    UNION ALL SELECT 10, '10-03', 'Tanu Jha', 'member', 0
    UNION ALL SELECT 10, '10-04', 'Pankaj Sah', 'member', 0
    UNION ALL SELECT 10, '10-05', 'Anil Pasman', 'member', 0
    UNION ALL SELECT 11, '11-01', 'Niraj Kumar Yadav', 'coordinator', 0
    UNION ALL SELECT 11, '11-02', 'Ashok Kumar Sah', 'member', 0
    UNION ALL SELECT 11, '11-03', 'Nabin Kumar Safi', 'member', 0
    UNION ALL SELECT 12, '12-01', 'Priyanka Yadav', 'coordinator', 0
    UNION ALL SELECT 12, '12-02', 'Sabita Yadav', 'member', 0
    UNION ALL SELECT 12, '12-03', 'Param Kumari Yadav', 'member', 0
    UNION ALL SELECT 12, '12-04', 'Babita Yadav', 'member', 0
    UNION ALL SELECT 13, '13-01', 'Arjun K.C.', 'coordinator', 0
    UNION ALL SELECT 13, '13-02', 'Ashok Kumar Sah', 'member', 0
    UNION ALL SELECT 13, '13-03', 'Hriday Narayan Thakur', 'member', 0
    UNION ALL SELECT 13, '13-04', 'Tanu Jha', 'member', 0
) AS seed ON seed.committee_no = sub.committee_no
ON DUPLICATE KEY UPDATE seed_key = VALUES(seed_key);
