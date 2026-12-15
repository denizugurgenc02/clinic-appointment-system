<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Exception\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware\MiddlewareInterface;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Service\AuthService;
use App\Service\PasswordPolicy;

/**
 * NFR5: parolası süresi dolmuş kullanıcıyı parola değiştirme ekranına yönlendirir; yalnızca o ekran ve çıkış açıktır.
 * Süre dolmaya yaklaşınca da bir uyarı için gün sayısı görünümlere paylaşılır. Her istekte, her rota için çalışır
 * (global middleware); bu yüzden yeni eklenen bir sayfa kuralı atlayamaz.
 */
final class EnforcePasswordExpiry implements MiddlewareInterface
{
    private const CHANGE_PATH = '/profile/password';
    private const ALLOWED = [self::CHANGE_PATH, '/logout'];

    public function __construct(
        private readonly AuthService $auth,
        private readonly PasswordPolicy $policy,
        private readonly Session $session,
        private readonly View $view,
    ) {
    }

    public function process(Request $request, callable $next): Response
    {
        $user = $this->auth->user();

        if ($user === null) {
            return $next($request);
        }

        if ($this->policy->isExpired($user) && !in_array($request->path(), self::ALLOWED, true)) {
            if ($request->wantsJson()) {
                throw HttpException::forbidden('Parolanızın süresi doldu. Devam etmek için yeni parola belirleyin.');
            }

            $this->session->flash('warning', 'Parolanızın süresi doldu. Devam etmek için yeni bir parola belirleyin.');

            return Response::redirect(self::CHANGE_PATH);
        }

        if ($this->policy->shouldWarn($user)) {
            $this->view->share('passwordDaysLeft', $this->policy->daysLeft($user));
        }

        return $next($request);
    }
}
