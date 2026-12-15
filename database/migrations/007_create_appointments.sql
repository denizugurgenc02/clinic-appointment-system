-- Randevular.
-- active_starts_at yalnızca aktif (booked) randevuda doludur. UNIQUE birden fazla NULL'a izin verdiği için
-- iptal edilen randevunun saati yeniden alınabilir, ama bir slotta iki aktif randevu olamaz (K6).
CREATE TABLE appointments (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id       INT UNSIGNED NOT NULL,
    doctor_id        INT UNSIGNED NOT NULL,
    starts_at        DATETIME     NOT NULL,
    ends_at          DATETIME     NOT NULL,
    status           ENUM ('booked', 'completed', 'cancelled', 'no_show') NOT NULL DEFAULT 'booked',
    patient_note     VARCHAR(500) NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_at     DATETIME     NULL,
    active_starts_at DATETIME GENERATED ALWAYS AS (IF(status = 'booked', starts_at, NULL)) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_appointments_active_slot (doctor_id, active_starts_at),
    KEY ix_appointments_doctor (doctor_id, starts_at),
    KEY ix_appointments_patient (patient_id, starts_at),
    KEY ix_appointments_starts_at (starts_at),
    CONSTRAINT fk_appointments_patient FOREIGN KEY (patient_id) REFERENCES patients (user_id),
    CONSTRAINT fk_appointments_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (user_id),
    CONSTRAINT ck_appointments_range CHECK (ends_at > starts_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;
