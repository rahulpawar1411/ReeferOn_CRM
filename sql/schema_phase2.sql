-- ReeferON CRM - Phase 2: Lead Progression
-- Run after schema.sql (database crm must exist)
-- Legacy name was followups; current table is lead_progressions.

USE crm;

CREATE TABLE IF NOT EXISTS lead_progressions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prospect_pk INT UNSIGNED NOT NULL,
  prospect_id VARCHAR(30) NOT NULL,
  company_name VARCHAR(200) NOT NULL,
  contact_person VARCHAR(150) NOT NULL,
  progression_date DATE NOT NULL,
  interaction_type VARCHAR(100) NOT NULL,
  discussion_summary TEXT DEFAULT NULL,
  next_progression_date DATE DEFAULT NULL,
  remarks TEXT DEFAULT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Open',
  created_by INT UNSIGNED NOT NULL,
  created_by_name VARCHAR(150) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_lead_prog_prospect (prospect_pk),
  KEY idx_lead_prog_date (progression_date),
  KEY idx_lead_prog_status (status),
  KEY idx_lead_prog_next (next_progression_date),
  CONSTRAINT fk_lead_prog_prospect FOREIGN KEY (prospect_pk) REFERENCES prospects(id) ON DELETE CASCADE,
  CONSTRAINT fk_lead_prog_created_by FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;
