<?php
/**
 * @var array<string, string> $errors
 * @var string                $csrfToken
 */
$fields = [
    ['current_password', 'Mevcut parola', 'current-password'],
    ['password', 'Yeni parola', 'new-password'],
    ['password_confirmation', 'Yeni parola (tekrar)', 'new-password'],
];
?>
<div class="row justify-content-center">
    <div class="col-12 col-sm-10 col-md-7 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-1">Parola Değiştir</h1>
                <p class="text-muted small mb-4">
                    Parolalar altı ay geçerlidir. En az 8 karakter olmalı, harf ve rakam içermeli
                    ve eski parolayla aynı olmamalıdır.
                </p>
                <form method="post" action="/profile/password" novalidate>
                    <?php require __DIR__ . '/../partials/csrf.php'; ?>
                    <?php foreach ($fields as [$field, $label, $autocomplete]): ?>
                        <div class="mb-3">
                            <label for="<?= e($field) ?>" class="form-label"><?= e($label) ?></label>
                            <input type="password" id="<?= e($field) ?>" name="<?= e($field) ?>" required
                                   autocomplete="<?= e($autocomplete) ?>"
                                   class="form-control<?= isset($errors[$field]) ? ' is-invalid' : '' ?>">
                            <?php require __DIR__ . '/../partials/field_error.php'; ?>
                        </div>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-primary w-100">Parolayı Değiştir</button>
                </form>
            </div>
        </div>
    </div>
</div>
