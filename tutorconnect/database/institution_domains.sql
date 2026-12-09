-- ============================================================================
-- TutorConnect Migration: Multi-Domain Institution Support (Path A)
-- Creates institution_domains(id, institution_id, domain) and migrates
-- existing institutions.email_domain values. Keeps email_domain unused.
-- Also seeds "Rajshahi University of Engineering & Technology (RUET)" with ruet.ac.bd & student.ruet.ac.bd.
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

-- Seed institution "Rajshahi University of Engineering & Technology (RUET)" with ruet.ac.bd and student.ruet.ac.bd
INSERT INTO institutions (name, type, email_domain, is_active)
SELECT 'Rajshahi University of Engineering & Technology (RUET)', 'university', 'ruet.ac.bd', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM institutions WHERE LOWER(name) = 'rajshahi university of engineering & technology (ruet)');

INSERT IGNORE INTO institution_domains (institution_id, domain)
SELECT id, 'ruet.ac.bd' FROM institutions WHERE LOWER(name) = 'rajshahi university of engineering & technology (ruet)' LIMIT 1;

INSERT IGNORE INTO institution_domains (institution_id, domain)
SELECT id, 'student.ruet.ac.bd' FROM institutions WHERE LOWER(name) = 'rajshahi university of engineering & technology (ruet)' LIMIT 1;
