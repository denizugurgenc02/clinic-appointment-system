<?php

declare(strict_types=1);

use App\Core\Clock\ClockInterface;
use App\Core\Config;
use App\Core\Container;
use App\Core\Database\ConnectionFactory;
use App\Core\Database\Migrator;
use App\Core\Event\EventDispatcher;
use App\Repository\BuiltIn\SuperAdminUserRepository;
use App\Repository\Contract\AppointmentRepositoryInterface;
use App\Repository\Contract\DepartmentRepositoryInterface;
use App\Repository\Contract\DoctorRepositoryInterface;
use App\Repository\Contract\PatientRepositoryInterface;
use App\Repository\Contract\ScheduleRepositoryInterface;
use App\Repository\Contract\TimeOffRepositoryInterface;
use App\Repository\Contract\TransactionManagerInterface;
use App\Repository\Contract\UserRepositoryInterface;
use App\Repository\Contract\WaitlistRepositoryInterface;
use App\Repository\Mysql\Database;
use App\Repository\Mysql\PdoAppointmentRepository;
use App\Repository\Mysql\PdoDepartmentRepository;
use App\Repository\Mysql\PdoDoctorRepository;
use App\Repository\Mysql\PdoPatientRepository;
use App\Repository\Mysql\PdoScheduleRepository;
use App\Repository\Mysql\PdoTimeOffRepository;
use App\Repository\Mysql\PdoTransactionManager;
use App\Repository\Mysql\PdoUserRepository;
use App\Repository\Mysql\PdoWaitlistRepository;
use App\Service\AppointmentService;
use App\Service\PasswordPolicy;
use App\Service\ProfilePhotoService;
use App\Service\SlotGenerator;
use App\Service\SlotService;
use App\Service\WaitlistService;

/*
 * DI konteyner bağlamaları.
 *
 * Repository arayüzleri burada MySQL uygulamasına (Pdo...) bağlanır. Servisler ve controller'lar yalnızca
 * arayüzleri tanır; veri kaynağı değişirse yalnızca bu dosyadaki bağlamalar değişir.
 *
 * Bağlanmayan somut sınıflar (controller'lar, çoğu servis) yapıcı tiplerinden otomatik üretilir.
 */

return static function (Container $c, Config $config): void {
    // --- Veritabanı ----------------------------------------------------------------------
    // Bağlantı ilk kullanımda kurulur; bir istekte tek bağlantı paylaşılır (transaction için şart)
    $c->singleton(PDO::class, static fn (): PDO => ConnectionFactory::create(
        $config->string('database.host'),
        $config->int('database.port', 3306),
        $config->string('database.name'),
        $config->string('database.user'),
        $config->string('database.password'),
    ));

    $c->singleton(Migrator::class, static fn (Container $c): Migrator => new Migrator(
        $c->get(PDO::class),
        dirname(__DIR__) . '/database/migrations',
    ));

    // --- Veri katmanı (MySQL) -----------------------------------------------------------
    $c->singleton(Database::class, static fn (Container $c): Database => new Database($c->get(PDO::class)));

    $c->singleton(
        TransactionManagerInterface::class,
        static fn (Container $c): TransactionManagerInterface => new PdoTransactionManager($c->get(PDO::class)),
    );

    // Kullanıcılar: MySQL uygulaması, yerleşik süper yöneticiyi ekleyen Decorator ile sarılır
    $c->singleton(UserRepositoryInterface::class, static fn (Container $c): UserRepositoryInterface => new SuperAdminUserRepository(
        new PdoUserRepository($c->get(Database::class)),
        $config->string('super_admin.username', 'admin'),
        $config->string('super_admin.name', 'Sistem Yöneticisi'),
        $config->string('super_admin.password_hash'),
    ));

    $repositories = [
        PatientRepositoryInterface::class => PdoPatientRepository::class,
        DoctorRepositoryInterface::class => PdoDoctorRepository::class,
        DepartmentRepositoryInterface::class => PdoDepartmentRepository::class,
        ScheduleRepositoryInterface::class => PdoScheduleRepository::class,
        TimeOffRepositoryInterface::class => PdoTimeOffRepository::class,
        AppointmentRepositoryInterface::class => PdoAppointmentRepository::class,
        WaitlistRepositoryInterface::class => PdoWaitlistRepository::class,
    ];

    foreach ($repositories as $contract => $implementation) {
        $c->singleton($contract, static fn (Container $c): object => new $implementation($c->get(Database::class)));
    }

    // --- Ayar değeri isteyen servisler ----------------------------------------------------
    $c->singleton(SlotService::class, static fn (Container $c): SlotService => new SlotService(
        $c->get(SlotGenerator::class),
        $c->get(ScheduleRepositoryInterface::class),
        $c->get(TimeOffRepositoryInterface::class),
        $c->get(AppointmentRepositoryInterface::class),
        $c->get(ClockInterface::class),
        $config->int('booking_horizon_weeks', 4),
    ));

    $c->singleton(AppointmentService::class, static fn (Container $c): AppointmentService => new AppointmentService(
        $c->get(AppointmentRepositoryInterface::class),
        $c->get(DoctorRepositoryInterface::class),
        $c->get(PatientRepositoryInterface::class),
        $c->get(SlotService::class),
        $c->get(TransactionManagerInterface::class),
        $c->get(EventDispatcher::class),
        $c->get(ClockInterface::class),
        $config->int('cancellation_notice_minutes', 60),
    ));

    $c->singleton(WaitlistService::class, static fn (Container $c): WaitlistService => new WaitlistService(
        $c->get(WaitlistRepositoryInterface::class),
        $c->get(DoctorRepositoryInterface::class),
        $c->get(AppointmentRepositoryInterface::class),
        $c->get(AppointmentService::class),
        $c->get(SlotService::class),
        $c->get(TransactionManagerInterface::class),
        $c->get(ClockInterface::class),
        $config->int('waitlist_offer_minutes', 30),
    ));

    $c->singleton(PasswordPolicy::class, static fn (Container $c): PasswordPolicy => new PasswordPolicy(
        $c->get(ClockInterface::class),
        $config->int('password_valid_months', 6),
        $config->int('password_warning_days', 14),
    ));

    $c->singleton(ProfilePhotoService::class, static function (Container $c) use ($config): ProfilePhotoService {
        /** @var array<string, string> $allowed */
        $allowed = $config->array('upload.allowed_mime');

        return new ProfilePhotoService(
            $c->get(UserRepositoryInterface::class),
            $config->string('paths.uploads'),
            $config->int('upload.max_bytes', 2 * 1024 * 1024),
            $allowed,
        );
    });
};
