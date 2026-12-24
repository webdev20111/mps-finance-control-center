-- Run once in phpMyAdmin (select your database first, then Import or paste in the SQL tab).
-- Safe to run again: it only creates the table if it does not exist.
CREATE TABLE IF NOT EXISTS ai_proposals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  kind VARCHAR(40) NOT NULL,
  payload TEXT NOT NULL,
  status ENUM('Pending','Confirmed','Rejected','Expired','Failed') NOT NULL DEFAULT 'Pending',
  result_ref VARCHAR(60) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at DATETIME DEFAULT NULL,
  KEY idx_user_status (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
