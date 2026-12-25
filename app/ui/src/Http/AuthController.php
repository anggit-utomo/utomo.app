<?php

declare(strict_types=1);

namespace App\Ui\Http;

use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Contract\EmailVerificationServiceInterface;
use App\Identity\Contract\SignupServiceInterface;
use App\Identity\Exception\AuthenticationException;
use App\Ui\Contract\UiViewModelBuilderInterface;
use App\Ui\Http\Middleware\CsrfMiddleware;
use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Inertia\Inertia;
use Marko\RateLimiter\Attributes\RateLimit;
use Marko\RateLimiter\Middleware\RateLimitMiddleware;
use Marko\Routing\Attributes\FromBody;
use Marko\Routing\Attributes\FromQuery;
use Marko\Routing\Attributes\Get;
use Marko\Routing\Attributes\Middleware;
use Marko\Routing\Attributes\Post;
use Marko\Routing\Http\Request;
use Marko\Routing\Http\Response;
use Marko\Routing\RedirectorInterface;
use Marko\Session\Contracts\SessionInterface;

#[Middleware(SecurityHeadersMiddleware::class, CsrfMiddleware::class, RateLimitMiddleware::class)]
class AuthController
{
    public const string SESSION_KEY = 'auth_session_id';

    public function __construct(
        private readonly AuthServiceInterface $auth,
        private readonly SignupServiceInterface $signup,
        private readonly EmailVerificationServiceInterface $emailVerification,
        private readonly UiViewModelBuilderInterface $viewModels,
        private readonly ConfigRepositoryInterface $config,
        private readonly Inertia $inertia,
        private readonly SessionInterface $session,
        private readonly RedirectorInterface $redirector,
    ) {}

    #[Get('/login', name: 'login')]
    public function showLogin(Request $request): Response
    {
        return $this->inertia->render($request, 'Auth/Login', $this->viewModels->authProps());
    }

    #[Post('/login', name: 'login.store')]
    #[RateLimit(maxAttempts: 10, decaySeconds: 60, name: 'auth.login')]
    public function login(
        #[FromBody] string $email,
        #[FromBody] string $password,
    ): Response {
        $principalId = $this->auth->verifyCredentials($email, $password);
        $sessionId = $this->auth->issueSession($principalId);

        $this->session->set('auth_session_id', $sessionId);
        $this->session->set('principal_id', $principalId);

        return $this->redirector->toRoute('dashboard');
    }

    #[Get('/register', name: 'register')]
    public function showRegister(Request $request): Response
    {
        return $this->inertia->render($request, 'Auth/Register', $this->viewModels->authProps());
    }

    #[Post('/register', name: 'register.store')]
    #[RateLimit(maxAttempts: 5, decaySeconds: 60, name: 'auth.register')]
    public function register(
        #[FromBody] string $email,
        #[FromBody] string $password,
        #[FromBody] string $tenantName = 'Personal',
    ): Response {
        $result = $this->signup->signup($email, $password, $tenantName);

        // Set session immediately so SMTP failure never leaves the new principal locked out.
        $this->session->set('auth_session_id', $result['session_id']);
        $this->session->set('principal_id', $result['principal_id']);
        $this->session->set('tenant_id', $result['tenant_id']);
        $this->session->set('project_id', $result['project_id']);

        // Always use canonical configured APP_URL (never untrusted Host/X-Forwarded-Proto headers).
        $baseUrl = rtrim($this->config->getString('app.url'), '/');

        $this->emailVerification->sendVerificationEmail(
            $result['principal_id'],
            $email,
            $baseUrl,
        );

        return $this->redirector->toRoute('dashboard');
    }

    #[Post('/logout', name: 'logout')]
    public function logout(): Response
    {
        $sessionId = $this->session->get('auth_session_id');
        if (is_string($sessionId) && $sessionId !== '') {
            $this->auth->revokeSession($sessionId);
        }

        $this->session->forget('auth_session_id');
        $this->session->forget('principal_id');
        $this->session->forget('tenant_id');
        $this->session->forget('project_id');

        return $this->redirector->toRoute('login');
    }

    #[Get('/verify-email', name: 'verify-email')]
    public function verifyEmail(
        #[FromQuery] string $token,
    ): Response {
        try {
            $this->emailVerification->verifyToken($token);
        } catch (AuthenticationException $exception) {
            return Response::json(['error' => $exception->getMessage()], 422);
        }

        return $this->redirector->toRoute('dashboard');
    }
}
