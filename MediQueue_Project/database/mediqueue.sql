CREATE DATABASE IF NOT EXISTS mediqueue CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mediqueue;

CREATE TABLE IF NOT EXISTS users (
 id INT AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(120) NOT NULL,
 email VARCHAR(160) NOT NULL UNIQUE,
 phone VARCHAR(40) NULL,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('patient','receptionist','clinician','admin') NOT NULL DEFAULT 'patient',
 language ENUM('en','kr') NOT NULL DEFAULT 'en',
 status ENUM('active','disabled') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hospitals (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(150) NOT NULL,
 area VARCHAR(120) NOT NULL,
 address VARCHAR(255) NOT NULL,
 contact VARCHAR(80) NOT NULL,
 verification_status ENUM('demo','verified','pending') NOT NULL DEFAULT 'demo',
 last_verified DATE NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS departments (
 id INT AUTO_INCREMENT PRIMARY KEY,
 hospital_id INT NOT NULL,
 name VARCHAR(120) NOT NULL,
 service_hours VARCHAR(120) DEFAULT 'Weekdays, 08:00–16:00',
 FOREIGN KEY (hospital_id) REFERENCES hospitals(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appointments (
 id INT AUTO_INCREMENT PRIMARY KEY,
 patient_id INT NOT NULL,
 hospital_id INT NOT NULL,
 department_id INT NOT NULL,
 appointment_at DATETIME NOT NULL,
 reference_code VARCHAR(30) NOT NULL UNIQUE,
 status ENUM('requested','confirmed','rescheduled','cancelled','checked-in','completed','no-show') DEFAULT 'requested',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(patient_id) REFERENCES users(id),
 FOREIGN KEY(hospital_id) REFERENCES hospitals(id),
 FOREIGN KEY(department_id) REFERENCES departments(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS queue_tickets (
 id INT AUTO_INCREMENT PRIMARY KEY,
 patient_id INT NOT NULL,
 hospital_id INT NOT NULL,
 department_id INT NOT NULL,
 ticket_no VARCHAR(30) NOT NULL,
 service_date DATE NOT NULL,
 status ENUM('waiting','called','recalled','in_service','completed','cancelled','no_show') DEFAULT 'waiting',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 called_by INT NULL,
 UNIQUE KEY uq_ticket(ticket_no, service_date),
 FOREIGN KEY(patient_id) REFERENCES users(id),
 FOREIGN KEY(hospital_id) REFERENCES hospitals(id),
 FOREIGN KEY(department_id) REFERENCES departments(id),
 FOREIGN KEY(called_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS symptom_reports (
 id INT AUTO_INCREMENT PRIMARY KEY,
 patient_id INT NOT NULL,
 description TEXT NOT NULL,
 onset VARCHAR(120) NULL,
 duration VARCHAR(120) NULL,
 severity ENUM('not_sure','mild','moderate','severe') DEFAULT 'not_sure',
 language ENUM('en','kr') DEFAULT 'en',
 consent TINYINT(1) NOT NULL DEFAULT 0,
 status ENUM('submitted','under_review','reviewed') DEFAULT 'submitted',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(patient_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS voice_assets (
 id INT AUTO_INCREMENT PRIMARY KEY,
 report_id INT NOT NULL,
 private_filename VARCHAR(255) NOT NULL,
 mime_type VARCHAR(100) NOT NULL,
 file_size INT NOT NULL,
 retention_note VARCHAR(255) NOT NULL DEFAULT 'Demo file: delete after classroom evaluation',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(report_id) REFERENCES symptom_reports(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS health_articles (
 id INT AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(180) NOT NULL,
 category VARCHAR(100) NOT NULL,
 summary TEXT NOT NULL,
 content MEDIUMTEXT NOT NULL,
 source_name VARCHAR(180) NOT NULL,
 source_url VARCHAR(500) NULL,
 reviewed_on DATE NULL,
 status ENUM('draft','in_review','approved','expired','withdrawn') DEFAULT 'approved'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS health_alerts (
 id INT AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(180) NOT NULL,
 message TEXT NOT NULL,
 source_name VARCHAR(180) NOT NULL,
 source_url VARCHAR(500) NULL,
 published_at DATETIME NULL,
 expires_at DATETIME NULL,
 status ENUM('draft','in_review','approved','expired','withdrawn') DEFAULT 'draft'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
 id INT AUTO_INCREMENT PRIMARY KEY,
 actor_id INT NOT NULL,
 action VARCHAR(160) NOT NULL,
 record_type VARCHAR(80) NULL,
 record_id INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(actor_id) REFERENCES users(id)
) ENGINE=InnoDB;

INSERT INTO hospitals(name,area,address,contact,verification_status,last_verified)
SELECT 'MediQueue Demonstration Health Centre','Freetown','Fictional demo address, Freetown','Demo contact only','demo',NULL
WHERE NOT EXISTS (SELECT 1 FROM hospitals WHERE name='MediQueue Demonstration Health Centre');

INSERT INTO departments(hospital_id,name)
SELECT h.id, x.name FROM hospitals h
JOIN (SELECT 'Outpatient Department' name UNION SELECT 'Maternal and Child Health' UNION SELECT 'General Consultation') x
WHERE h.name='MediQueue Demonstration Health Centre'
AND NOT EXISTS (SELECT 1 FROM departments d WHERE d.hospital_id=h.id AND d.name=x.name);

INSERT INTO health_articles(title,category,summary,content,source_name,source_url,reviewed_on,status)
SELECT 'Using health services safely','Health access','General educational information about preparing for a health visit.',
'This demonstration article encourages patients to write down questions, bring relevant documents and ask healthcare workers to explain instructions. It is general education, not diagnosis or treatment advice.',
'World Health Organization – Digital Health','https://www.who.int/health-topics/digital-health',NULL,'approved'
WHERE NOT EXISTS (SELECT 1 FROM health_articles WHERE title='Using health services safely');

INSERT INTO health_articles(title,category,summary,content,source_name,source_url,reviewed_on,status)
SELECT 'Understanding appointments and follow-up','Patient guidance','Keep appointment details and follow the instructions provided by your facility.',
'Check the date, time and location on your appointment request. A requested appointment is not the same as a confirmed appointment. Contact the facility if the status is unclear.',
'MediQueue classroom demonstration content',NULL,NULL,'approved'
WHERE NOT EXISTS (SELECT 1 FROM health_articles WHERE title='Understanding appointments and follow-up');
