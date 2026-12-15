-- Haftalık çalışma satırları. Öğle arası, aynı günün iki satırı arasındaki boşluktur (K2).
-- Satırların çakışmaması (K3) ScheduleService'te, doktor satırı kilitliyken denetlenir.
CREATE TABLE schedules (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    doctor_id   INT UNSIGNED     NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL COMMENT 'ISO-8601: 1 = Pazartesi, 7 = Pazar',
    start_time  TIME             NOT NULL,
    end_time    TIME             NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_schedules_row (doctor_id, day_of_week, start_time),
    CONSTRAINT fk_schedules_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (user_id),
    CONSTRAINT ck_schedules_day CHECK (day_of_week BETWEEN 1 AND 7),
    CONSTRAINT ck_schedules_range CHECK (end_time > start_time)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;
