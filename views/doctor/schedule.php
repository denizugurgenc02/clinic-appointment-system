<?php
/**
 * Doktorun kendi takvimi (FR18).
 *
 * @var \App\Model\Doctor         $doctor
 * @var list<\App\Model\Schedule> $rows
 * @var list<\App\Model\TimeOff>  $timeOffs
 * @var array<int, string>        $dayNames
 * @var array<string, mixed>      $old
 * @var array<string, string>     $errors
 * @var string                    $csrfToken
 */
?>
<h1 class="h3 mb-1">Takvimim</h1>
<p class="text-muted"><?= e($doctor->departmentName) ?> &middot; <?= e($doctor->slotMinutes) ?> dakikalık randevular</p>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <?php
        $slotMinutesAction = '/doctor/schedule/slot-minutes';
        $addRowAction = '/doctor/schedule/rows';
        $rowPath = '/doctor/schedule/rows';
        require __DIR__ . '/../partials/schedule_editor.php';
        ?>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5">İzinler ve İstisnalar</h2>
                <p class="small text-muted">İzinleri sekreter tanımlar. Bu aralıklarda hastalara saat gösterilmez.</p>
                <?php if ($timeOffs === []): ?>
                    <p class="text-muted mb-0">Yaklaşan izin yok.</p>
                <?php else: ?>
                    <ul class="list-group">
                        <?php foreach ($timeOffs as $t): ?>
                            <li class="list-group-item">
                                <strong><?= e($t->startsAt->format('d.m.Y H:i')) ?></strong> → <?= e($t->endsAt->format('d.m.Y H:i')) ?>
                                <?php if ($t->reason !== ''): ?><div class="small text-muted"><?= e($t->reason) ?></div><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
