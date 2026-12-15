<?php
/**
 * Randevu detayı (FR13). Hasta ve sekreter ortak kullanır.
 *
 * @var \App\Model\AppointmentDetails $details
 * @var bool                          $isPatient
 * @var bool                          $canChange Bu kullanıcı şu an iptal edebilir / tarih değiştirebilir mi?
 * @var string                        $csrfToken
 */

$a = $details->appointment;
?>
<a href="<?= $isPatient ? '/appointments' : '/secretary' ?>" class="small">‹ <?= $isPatient ? 'Randevularım' : 'Randevu Yönetimi' ?></a>
<div class="d-flex flex-wrap align-items-center gap-2 mt-1 mb-3">
    <h1 class="h3 mb-0">Randevu Detayı</h1>
    <span class="badge text-bg-<?= e($a->status->color()) ?>"><?= e($a->status->label()) ?></span>
</div>

<div class="row">
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Tarih</dt>
                    <dd class="col-sm-8"><?= e($a->startsAt->format('d.m.Y')) ?></dd>
                    <dt class="col-sm-4">Saat</dt>
                    <dd class="col-sm-8"><?= e($a->startsAt->format('H:i')) ?> - <?= e($a->endsAt->format('H:i')) ?></dd>
                    <dt class="col-sm-4">Doktor</dt>
                    <dd class="col-sm-8"><?= e($details->doctorName) ?></dd>
                    <dt class="col-sm-4">Poliklinik</dt>
                    <dd class="col-sm-8"><?= e($details->departmentName) ?></dd>
                    <?php if (!$isPatient): ?>
                        <dt class="col-sm-4">Hasta</dt>
                        <dd class="col-sm-8 text-break">
                            <?= e($details->patientName) ?>
                            <div class="small text-muted"><?= e($details->patientPhone) ?> &middot; <?= e($details->patientEmail) ?></div>
                        </dd>
                    <?php endif; ?>
                    <dt class="col-sm-4">Not</dt>
                    <dd class="col-sm-8 text-break"><?= e($a->patientNote ?? 'Not yok') ?></dd>
                    <dt class="col-sm-4">Oluşturulma</dt>
                    <dd class="col-sm-8"><?= e($a->createdAt->format('d.m.Y H:i')) ?></dd>
                    <?php if ($a->cancelledAt !== null): ?>
                        <dt class="col-sm-4">İptal zamanı</dt>
                        <dd class="col-sm-8"><?= e($a->cancelledAt->format('d.m.Y H:i')) ?></dd>
                    <?php endif; ?>
                </dl>

                <?php if ($canChange): ?>
                    <div class="d-flex flex-wrap gap-2 border-top pt-3 mt-2">
                        <a class="btn btn-outline-primary" href="/appointments/<?= e($a->id) ?>/reschedule">Tarihi Değiştir</a>
                        <form method="post" action="/appointments/<?= e($a->id) ?>/cancel"
                              onsubmit="return confirm('Randevuyu iptal etmek istediğinize emin misiniz?');">
                            <?php require __DIR__ . '/../partials/csrf.php'; ?>
                            <button class="btn btn-outline-danger">İptal Et</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
