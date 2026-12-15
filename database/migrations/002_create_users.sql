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
