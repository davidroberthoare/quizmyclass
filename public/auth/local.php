<?php

declare(strict_types=1);

use QuizMyClass\Auth\LocalTestLogin;
use QuizMyClass\Auth\Session;
use QuizMyClass\Support\Csrf;
use QuizMyClass\Support\Http;
use QuizMyClass\Support\UserRepository;

$runtime = require dirname(__DIR__, 2) . '/app/bootstrap.php';
Http::securityHeaders();

// Behave like a missing page anywhere but local development.
if (!LocalTestLogin::isAvailable($runtime['config'], $_SERVER)) {
    http_response_code(404);
    exit('Not found');
}

Session::start($runtime['config']);

try {
    Http::requirePost();
    Csrf::validate();

    $account = $_POST['account'] ?? '';
    $profile = is_string($account) ? LocalTestLogin::profile($account) : null;
    if ($profile === null) {
        throw new RuntimeException('Unknown test account.');
    }
    $user = (new UserRepository($runtime['database']))->syncGoogleProfile($profile);
    if (!empty($user['blocked_at'])) {
        throw new RuntimeException('This account has been blocked. Contact your administrator.');
    }
    Session::login((int) $user['id']);
    Session::set('flash_success', 'Signed in as ' . $user['display_name'] . '.');
} catch (Throwable $exception) {
    Session::set('flash_error', Http::safeMessage($exception));
}

Http::redirect('/');
