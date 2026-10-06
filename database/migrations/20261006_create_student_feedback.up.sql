-- MindCheck Student Feedback Batch 1
-- Review the active database and take an appropriate backup before applying.
-- This migration creates one current feedback record per authenticated student.
-- It does not create or seed any feedback records.

CREATE TABLE student_feedback (
    feedback_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    feedback_text VARCHAR(1000) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (feedback_id),
    CONSTRAINT uq_student_feedback_user UNIQUE (user_id),
    CONSTRAINT fk_student_feedback_user
        FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
