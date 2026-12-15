<?php
/**
 * @var \App\Model\Doctor        $doctor
 * @var list<\App\Model\Schedule> $rows
 * @var list<\App\Model\TimeOff>  $timeOffs
 * @var array<int, string>       $dayNames
 * @var array<string, mixed>     $old
 * @var array<string, string>    $errors
 * @var string                   $csrfToken
 */
$errors ??= [];
?>
<a href="/secretary/doctors" class="small">‹ Doktorlar</a>
<h1 class="h3 mt-1 mb-1"><?= e($doctor->displayName()) ?></h1>
<p class="text-muted"><?= e($doctor->departmentName) ?> &middot; <?= e($doctor->slotMinutes) ?> dakikalık randevular</p>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <?php
        $slotMinutesAction = '/secretary/doctors/' . $doctor->id . '/slot-minutes';
        $addRowAction = '/secretary/doctors/' . $doctor->id . '/schedules';
        $rowPath = '/secretary/schedules';
        require __DIR__ . '/../partials/schedule_editor.php';
        ?>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5">İzinler ve İstisnalar</h2>
                <p class="small text-muted">Tam gün izin için 00:00 - ertesi gün 00:00 girin; gün içi istisna için saat aralığı girin.</p>
                <?php if ($timeOffs === []): ?>
                    <p class="text-muted">Yaklaşan izin yok.</p>
                <?php else: ?>
                    <ul class="list-group mb-3">
                        <?php foreach ($timeOffs as $t): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <strong><?= e($t->startsAt->format('d.m.Y H:i')) ?></strong> → <?= e($t->endsAt->format('d.m.Y H:i')) ?>
                                    <?php if ($t->reason !== ''): ?><div class="small text-muted"><?= e($t->reason) ?></div><?php endif; ?>
                                </div>
                                <form method="post" action="/secretary/time-off/<?= e($t->id) ?>/delete"
                                      onsubmit="return confirm('İzin kaydı silinsin mi?');">
                                    <?php require __DIR__ . '/../partials/csrf.php'; ?>
                                    <button class="btn btn-sm btn-link text-danger p-0">Sil</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <form method="post" action="/secretary/doctors/<?= e($doctor->id) ?>/time-off" class="row g-2" novalidate>
                    <?php require __DIR__ . '/../partials/csrf.php'; ?>
                    <div class="col-12 col-sm-6">
                        <label for="starts_at" class="form-label small">Başlangıç</label>
                        <input type="datetime-local" id="starts_at" name="starts_at" class="form-control<?= isset($errors['starts_at']) ? ' is-invalid' : '' ?>"
                               value="<?= e($old['starts_at'] ?? '') ?>" required>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label for="ends_at" class="form-label small">Bitiş</label>
                        <input type="datetime-local" id="ends_at" name="ends_at" class="form-control<?= isset($errors['ends_at']) ? ' is-invalid' : '' ?>"
                               value="<?= e($old['ends_at'] ?? '') ?>" required>
                    </div>
                    <div class="col-12">
                        <label for="reason" class="form-label small">Açıklama</label>
                        <input type="text" id="reason" name="reason" maxlength="200" class="form-control" value="<?= e($old['reason'] ?? '') ?>"
                               placeholder="ör. Yıllık izin, kongre, kurul toplantısı">
                    </div>
                    <?php foreach (['starts_at', 'ends_at', 'reason'] as $field): ?>
                        <?php require __DIR__ . '/../partials/field_error.php'; ?>
                    <?php endforeach; ?>
                    <div class="col-12">
                        <button class="btn btn-warning">İzin Ekle</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
