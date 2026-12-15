-- İzin ve gün içi istisnalar (K4)
CREATE TABLE time_off (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id INT UNSIGNED NOT NULL,
    starts_at DATETIME     NOT NULL,
    ends_at   DATETIME     NOT NULL,
    reason    VARCHAR(200) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY ix_time_off_doctor (doctor_id, starts_at),
    CONSTRAINT fk_time_off_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (user_id),
    CONSTRAINT ck_time_off_range CHECK (ends_at > starts_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;
