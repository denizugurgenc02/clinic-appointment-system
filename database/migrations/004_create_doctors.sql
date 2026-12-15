-- Doktora özgü alanlar (users ile 1-1). slot_minutes: randevu süresi (K1)
CREATE TABLE doctors (
    user_id       INT UNSIGNED      NOT NULL,
    department_id INT UNSIGNED      NOT NULL,
    title         VARCHAR(50)       NOT NULL DEFAULT '',
    slot_minutes  SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id),
    KEY ix_doctors_department (department_id),
    CONSTRAINT fk_doctors_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_doctors_department FOREIGN KEY (department_id) REFERENCES departments (id),
    CONSTRAINT ck_doctors_slot_minutes CHECK (slot_minutes BETWEEN 5 AND 120)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;
