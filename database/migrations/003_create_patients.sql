-- Hastaya özgü alanlar (users ile 1-1)
CREATE TABLE patients (
    user_id INT UNSIGNED NOT NULL,
    phone   VARCHAR(20)  NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_patients_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;
