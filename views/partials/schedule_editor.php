<?php
/**
 * Randevu süresi ve haftalık çalışma satırları. Sekreter ve doktor ekranları ortak kullanır;
 * yalnızca formların gönderildiği adresler farklıdır.
 *
 * @var \App\Model\Doctor         $doctor
 * @var list<\App\Model\Schedule> $rows
 * @var array<int, string>        $dayNames
 * @var string                    $slotMinutesAction Randevu süresi formunun adresi
 * @var string                    $addRowAction      Satır ekleme formunun adresi
 * @var string                    $rowPath           Satır adresi öneki ("<rowPath>/<id>/delete")
 * @var array<string, mixed>      $old
 * @var array<string, string>     $errors
 * @var string                    $csrfToken
 */

use App\Model\Doctor;

$errors ??= [];
?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h5">Randevu Süresi</h2>
        <p class="small text-muted">Yeni süre bundan sonra gösterilen saatleri belirler. Alınmış randevular değişmez.</p>
        <form method="post" action="<?= e($slotMinutesAction) ?>" class="row g-2 align-items-end" novalidate>
            <?php require __DIR__ . '/csrf.php'; ?>
            <div class="col-7 col-sm-4">
                <label for="slot_minutes" class="form-label small">Süre (dakika)</label>
                <input type="number" id="slot_minutes" name="slot_minutes" min="<?= e(Doctor::MIN_SLOT_MINUTES) ?>" max="<?= e(Doctor::MAX_SLOT_MINUTES) ?>"
                       class="form-control<?= isset($errors['slot_minutes']) ? ' is-invalid' : '' ?>"
                       value="<?= e($old['slot_minutes'] ?? $doctor->slotMinutes) ?>">
            </div>
            <div class="col-5 col-sm-3">
                <button class="btn btn-primary w-100">Kaydet</button>
            </div>
            <?php $field = 'slot_minutes'; require __DIR__ . '/field_error.php'; ?>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5">Haftalık Çalışma Takvimi</h2>
        <p class="small text-muted">Öğle arası, aynı günün iki satırı arasındaki boşluktur (ör. 09:00-12:00 ve 13:00-17:00).</p>
        <?php if ($rows === []): ?>
            <p class="text-muted">Takvim tanımlı değil; bu doktor için slot üretilmez.</p>
        <?php else: ?>
            <table class="table table-sm align-middle">
                <thead><tr><th>Gün</th><th>Saat</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= e($row->dayName()) ?></td>
                        <td><?= e($row->startTime) ?> - <?= e($row->endTime) ?></td>
                        <td class="text-end">
                            <form method="post" action="<?= e($rowPath) ?>/<?= e($row->id) ?>/delete"
                                  onsubmit="return confirm('Bu çalışma satırı silinsin mi?');">
                                <?php require __DIR__ . '/csrf.php'; ?>
                                <button class="btn btn-sm btn-link text-danger p-0">Sil</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <form method="post" action="<?= e($addRowAction) ?>" class="row g-2 align-items-end" novalidate>
            <?php require __DIR__ . '/csrf.php'; ?>
            <div class="col-12 col-sm-4">
                <label for="day_of_week" class="form-label small">Gün</label>
                <select id="day_of_week" name="day_of_week" class="form-select<?= isset($errors['day_of_week']) ? ' is-invalid' : '' ?>">
                    <?php foreach ($dayNames as $num => $name): ?>
                        <option value="<?= e($num) ?>"<?= (string) ($old['day_of_week'] ?? '') === (string) $num ? ' selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-sm-3">
                <label for="start_time" class="form-label small">Başlangıç</label>
                <input type="time" id="start_time" name="start_time" class="form-control<?= isset($errors['start_time']) ? ' is-invalid' : '' ?>"
                       value="<?= e($old['start_time'] ?? '09:00') ?>">
            </div>
            <div class="col-6 col-sm-3">
                <label for="end_time" class="form-label small">Bitiş</label>
                <input type="time" id="end_time" name="end_time" class="form-control<?= isset($errors['end_time']) ? ' is-invalid' : '' ?>"
                       value="<?= e($old['end_time'] ?? '12:00') ?>">
            </div>
            <div class="col-12 col-sm-2">
                <button class="btn btn-primary w-100">Ekle</button>
            </div>
            <?php foreach (['day_of_week', 'start_time', 'end_time'] as $field): ?>
                <?php require __DIR__ . '/field_error.php'; ?>
            <?php endforeach; ?>
        </form>
    </div>
</div>
