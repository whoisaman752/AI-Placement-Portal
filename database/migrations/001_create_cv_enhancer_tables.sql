-- Migration: 001_create_cv_enhancer_tables.sql
-- Table: enhanced_resumes
CREATE TABLE IF NOT EXISTS enhanced_resumes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    source_resume_id INT NOT NULL,
    analysis_id INT DEFAULT NULL,
    enhanced_content LONGTEXT NOT NULL,
    latex_content LONGTEXT DEFAULT NULL,
    file_path VARCHAR(255) DEFAULT NULL,
    before_ats_score DECIMAL(5,2) DEFAULT 0.00,
    after_ats_score DECIMAL(5,2) DEFAULT 0.00,
    ats_reanalysis_json LONGTEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user_id (user_id),
    KEY idx_source_resume (source_resume_id),
    KEY idx_analysis_id (analysis_id),
    CONSTRAINT fk_enhanced_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: resume_suggestions
CREATE TABLE IF NOT EXISTS resume_suggestions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    analysis_id INT DEFAULT NULL,
    section VARCHAR(50) NOT NULL,
    original_text TEXT NOT NULL,
    suggested_text TEXT NOT NULL,
    suggestion_type VARCHAR(50) DEFAULT 'clarity',
    reason TEXT DEFAULT NULL,
    evidence TEXT DEFAULT NULL,
    evidence_status ENUM('SUPPORTED', 'PARTIALLY_SUPPORTED', 'UNSUPPORTED') DEFAULT 'SUPPORTED',
    confidence DECIMAL(4,3) DEFAULT 1.000,
    status ENUM('pending', 'accepted', 'rejected', 'edited') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_user_id (user_id),
    KEY idx_analysis_id (analysis_id),
    KEY idx_status (status),
    CONSTRAINT fk_sug_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
