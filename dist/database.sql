-- =====================================================================
-- Database Schema: Media Pembelajaran IPA - Materi Metamorfosis (Kelas IV)
-- Cara Import di XAMPP / Hosting cPanel:
-- 1. Buka http://localhost/phpmyadmin
-- 2. Klik "New" -> buat database bernama: db_metamorfosis
-- 3. Pilih database "db_metamorfosis", lalu klik tab "Import"
-- 4. Pilih file database.sql ini dan klik "Go / Import"
-- =====================================================================

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  role ENUM('siswa', 'guru') NOT NULL DEFAULT 'siswa',
  points INT NOT NULL DEFAULT 0,
  avatar_variant TINYINT NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_name_role (name, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quiz_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  score INT NOT NULL,
  correct_count INT NOT NULL,
  total_questions INT NOT NULL,
  points_earned INT NOT NULL,
  duration_seconds INT NOT NULL DEFAULT 0,
  answers_json TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_quiz_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learning_progress (
  user_id INT PRIMARY KEY,
  completed_topics_json TEXT NOT NULL,
  completed_puzzles_json TEXT NOT NULL,
  reviewed_flashcards_json TEXT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data awal papan peringkat kelas IV (aman dijalankan berulang)
INSERT IGNORE INTO users (name, role, points, avatar_variant) VALUES
  ('Raka', 'siswa', 1200, 1),
  ('Salsa', 'siswa', 1050, 2),
  ('Dimas', 'siswa', 980, 3),
  ('Budi', 'siswa', 860, 1),
  ('Nadia', 'siswa', 820, 2);
