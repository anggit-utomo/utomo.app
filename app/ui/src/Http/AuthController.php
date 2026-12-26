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
use InvalidArgumentException;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Core\Exceptions\MarkoException;
use Marko\Database\Query\QueryBuilderFactoryInterface;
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
use Throwable;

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
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly Inertia $inertia,
        private readonly SessionInterface $session,
        private readonly RedirectorInterface $redirector,
    ) {}

    #[Get('/login', name: 'login')]
    public function showLogin(Request $request): Response
    {
        if ($this->resolvePrincipalId() !== null) {
            return $this->redirector->toRoute('dashboard');
        }

        return $this->inertia->render($request, 'Auth/Login', $this->viewModels->authProps());
    }

    #[Post('/login', name: 'login.store')]
    #[RateLimit(maxAttempts: 10, decaySeconds: 60, name: 'auth.login')]
    public function login(
        Request $request,
        #[FromBody] string $email,
        #[FromBody] string $password,
    ): Response {
        $trimmedEmail = trim($email);
        try {
            $principalId = $this->auth->verifyCredentials($trimmedEmail, $password);
            $sessionId = $this->auth->issueSession($principalId);
        } catch (AuthenticationException|MarkoException) {
            return $this->inertia->render($request, 'Auth/Login', [
                ...$this->viewModels->authProps(),
                'errors' => ['email' => 'Invalid email or password.'],
                'old' => ['email' => $trimmedEmail],
            ])->withStatus(422);
        }

        $this->session->set('auth_session_id', $sessionId);
        $this->session->set('principal_id', $principalId);

        return $this->redirector->toRoute('dashboard');
    }

    #[Get('/register', name: 'register')]
    public function showRegister(Request $request): Response
    {
        if ($this->resolvePrincipalId() !== null) {
            return $this->redirector->toRoute('dashboard');
        }

        return $this->inertia->render($request, 'Auth/Register', $this->viewModels->authProps());
    }

    #[Post('/register', name: 'register.store')]
    #[RateLimit(maxAttempts: 5, decaySeconds: 60, name: 'auth.register')]
    public function register(
        Request $request,
        #[FromBody] string $email,
        #[FromBody] string $password,
        #[FromBody] string $tenantName = 'Personal',
        #[FromBody] ?string $passwordConfirmation = null,
    ): Response {
        $trimmedEmail = trim($email);
        $trimmedTenant = trim($tenantName);

        $errors = [];
        if ($trimmedTenant === '') {
            $errors['tenantName'] = 'Workspace name is required.';
        }
        if ($trimmedEmail === '' || filter_var($trimmedEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (strlen($password) < 12) {
            $errors['password'] = 'Password must be at least 12 characters.';
        }
        if ($passwordConfirmation !== null && $passwordConfirmation !== $password) {
            $errors['passwordConfirmation'] = 'Passwords do not match.';
        }

        if ($errors !== []) {
            return $this->inertia->render($request, 'Auth/Register', [
                ...$this->viewModels->authProps(),
                'errors' => $errors,
                'old' => ['email' => $trimmedEmail, 'tenantName' => $trimmedTenant],
            ])->withStatus(422);
        }

        try {
            $result = $this->signup->signup($trimmedEmail, $password, $trimmedTenant);
        } catch (AuthenticationException|MarkoException|InvalidArgumentException $exception) {
            $message = $exception->getMessage();
            $lower = strtolower($message);
            $field = str_contains($lower, 'password')
                ? 'password'
                : (str_contains($lower, 'tenant') || str_contains($lower, 'workspace') ? 'tenantName' : 'email');

            return $this->inertia->render($request, 'Auth/Register', [
                ...$this->viewModels->authProps(),
                'errors' => [$field => $message],
                'old' => ['email' => $trimmedEmail, 'tenantName' => $trimmedTenant],
            ])->withStatus(422);
        }

        // Set session immediately so SMTP failure never leaves the new principal locked out.
        $this->session->set('auth_session_id', $result['session_id']);
        $this->session->set('principal_id', $result['principal_id']);
        $this->session->set('tenant_id', $result['tenant_id']);
        $this->session->set('project_id', $result['project_id']);

        // Always use canonical configured APP_URL (never untrusted Host/X-Forwarded-Proto headers).
        $baseUrl = rtrim($this->config->getString('app.url'), '/');

        try {
            $this->emailVerification->sendVerificationEmail(
                $result['principal_id'],
                $trimmedEmail,
                $baseUrl,
            );
        } catch (Throwable) {
            // Do not block registration if mail transport is temporarily unavailable.
        }

        return $this->redirector->toRoute('dashboard');
    }

    #[Post('/logout', name: 'logout')]
    public function logout(): Response
    {
        $sessionId = $this->session->get('auth_session_id');
        if (is_string($sessionId) && $sessionId !== '') {
            $this->auth->revokeSession($sessionId);
        }

        $this->session->remove('auth_session_id');
        $this->session->remove('principal_id');
        $this->session->remove('tenant_id');
        $this->session->remove('project_id');

        return $this->redirector->toRoute('login');
    }

    #[Get('/verify-email', name: 'verify-email')]
    public function verifyEmail(
        Request $request,
        #[FromQuery] string $token = '',
    ): Response {
        $isAuthenticated = $this->resolvePrincipalId() !== null;

        if ($token === '') {
            return $this->inertia->render($request, 'Auth/VerifyEmail', [
                'verified' => false,
                'error' => 'Verification token is missing.',
                'authenticated' => $isAuthenticated,
            ])->withStatus(422);
        }

        try {
            $this->emailVerification->verifyToken($token);
        } catch (AuthenticationException|MarkoException) {
            return $this->inertia->render($request, 'Auth/VerifyEmail', [
                'verified' => false,
                'error' => 'This verification link is invalid or has expired.',
                'authenticated' => $isAuthenticated,
            ])->withStatus(422);
        }

        return $this->inertia->render($request, 'Auth/VerifyEmail', [
            'verified' => true,
            'error' => null,
            'authenticated' => $isAuthenticated,
        ]);
    }

    #[Post('/email/verification/resend', name: 'verify-email.resend')]
    #[RateLimit(maxAttempts: 3, decaySeconds: 60, name: 'auth.verify_resend')]
    public function resendVerification(): Response
    {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $principal = $this->queryBuilder->create()
            ->table('principals')
            ->select('email', 'email_verified_at')
            ->where('id', '=', $principalId)
            ->first();

        if ($principal === null) {
            return Response::json(['error' => 'Principal not found.'], 404);
        }

        if (($principal['email_verified_at'] ?? null) !== null) {
            return Response::json(['status' => 'already_verified', 'message' => 'Your email address is already verified.']);
        }

        $baseUrl = rtrim($this->config->getString('app.url'), '/');

        try {
            $this->emailVerification->sendVerificationEmail(
                $principalId,
                (string) $principal['email'],
                $baseUrl,
            );
        } catch (Throwable) {
            return Response::json(['error' => 'Unable to send verification email right now. Please try again shortly.'], 503);
        }

        return Response::json(['status' => 'sent', 'message' => 'Verification email sent. Check your inbox.']);
    }

    private function resolvePrincipalId(): ?string
    {
        $sessionId = $this->session->get('auth_session_id');
        if (!is_string($sessionId) || $sessionId === '') {
            return null;
        }

        return $this->auth->resolveActiveSession($sessionId);
    }
}
