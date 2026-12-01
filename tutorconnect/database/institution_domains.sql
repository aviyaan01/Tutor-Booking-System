-- ============================================================================
-- TutorConnect Migration: Multi-Domain Institution Support (Path A)
-- Creates institution_domains(id, institution_id, domain) and migrates
-- existing institutions.email_domain values. Keeps email_domain unused.
-- Also seeds "Demo University" with demo.edu.bd & student.demo.edu.bd.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS institution_domains (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT UNSIGNED NOT NULL,
    domain VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_institution_domain (institution_id, domain),
    KEY idx_institution_domains_domain (domain),
    CONSTRAINT fk_institution_domains_institution
        FOREIGN KEY (institution_id) REFERENCES institutions(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migrate existing single email_domain values into institution_domains
INSERT IGNORE INTO institution_domains (institution_id, domain)
SELECT id, LOWER(TRIM(LEADING '@' FROM TRIM(email_domain)))
FROM institutions
WHERE email_domain IS NOT NULL AND TRIM(email_domain) <> '';

-- Seed development institution "Demo University" with demo.edu.bd and student.demo.edu.bd
INSERT INTO institutions (name, type, email_domain, is_active)
SELECT 'Demo University', 'university', NULL, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM institutions WHERE LOWER(name) = 'demo university');

INSERT IGNORE INTO institution_domains (institution_id, domain)
SELECT id, 'demo.edu.bd' FROM institutions WHERE LOWER(name) = 'demo university' LIMIT 1;

INSERT IGNORE INTO institution_domains (institution_id, domain)
SELECT id, 'student.demo.edu.bd' FROM institutions WHERE LOWER(name) = 'demo university' LIMIT 1;
