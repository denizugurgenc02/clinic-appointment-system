-- Klinik Randevu Sistemi: tam veritabanı şeması
-- Bu dosya database/migrations/ klasöründen üretilir, elle düzenlenmez:
--   docker compose exec app php bin/migrate.php --write-schema
-- Boş bir veritabanına yüklenir. Örnek veri içermez.

SET NAMES utf8mb4;

-- Poliklinikler
CREATE TABLE departments (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    UNIQUE KEY uq_departments_name (name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;

-- Tüm rollerin ortak hesap bilgisi. Süper yönetici burada tutulmaz (config/app.php).
-- email: Türkçe sıralamada I ve i farklı harflerdir; e-posta için genel sıralama kullanılır.
CREATE TABLE users (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                VARCHAR(100) NOT NULL,
    email               VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    password_hash       VARCHAR(255) NOT NULL,
    password_changed_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    role                ENUM ('patient', 'doctor', 'secretary') NOT NULL,
    photo_path          VARCHAR(64)  NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;

-- Hastaya özgü alanlar (users ile 1-1)
CREATE TABLE patients (
    user_id INT UNSIGNED NOT NULL,
    phone   VARCHAR(20)  NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_patients_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;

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

-- Çalışmış migration kayıtları
CREATE TABLE IF NOT EXISTS migrations (
    name       VARCHAR(190) NOT NULL,
    applied_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci;

INSERT INTO migrations (name) VALUES
    ('001_create_departments.sql'),
    ('002_create_users.sql'),
    ('003_create_patients.sql'),
    ('004_create_doctors.sql'),
    ('005_create_schedules.sql'),
    ('006_create_time_off.sql'),
    ('007_create_appointments.sql'),
    ('008_create_waitlist.sql');
