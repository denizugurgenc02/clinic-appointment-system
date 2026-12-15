-- Bekleme listesi. Sıra: created_at, eşitlikte id (K11).
CREATE TABLE waitlist (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id        INT UNSIGNED NOT NULL,
    doctor_id         INT UNSIGNED NOT NULL,
    desired_date      DATE         NULL COMMENT 'Boşsa herhangi bir gün',
    status            ENUM ('waiting', 'offered', 'accepted', 'declined', 'expired') NOT NULL DEFAULT 'waiting',
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    offered_starts_at DATETIME     NULL,
    offered_ends_at   DATETIME     NULL,
    offer_expires_at  DATETIME     NULL,
    PRIMARY KEY (id),
    KEY ix_waitlist_queue (doctor_id, status, created_at, id),
    KEY ix_waitlist_patient (patient_id, doctor_id, status),
    KEY ix_waitlist_expiry (status, offer_expires_at),
    CONSTRAINT fk_waitlist_patient FOREIGN KEY (patient_id) REFERENCES patients (user_id),
    CONSTRAINT fk_waitlist_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (user_id),
    CONSTRAINT ck_waitlist_offer CHECK (
        status <> 'offered'
        OR (offered_starts_at IS NOT NULL AND offered_ends_at IS NOT NULL AND offer_expires_at IS NOT NULL)
    )
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;
