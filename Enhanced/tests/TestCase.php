<?php

namespace Tests;

use App\Http\Middleware\GuardSession;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A browser sends this with every form.
        $this->withHeader('Origin', 'http://localhost');
        config(['app.url' => 'http://localhost', 'security.upload.root' => storage_path('framework/testing/uploads')]);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
        foreach (['recipes', 'profiles'] as $folder) {
            \Illuminate\Support\Facades\File::ensureDirectoryExists(storage_path("framework/testing/uploads/$folder"));
        }
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Facades\File::deleteDirectory(storage_path('framework/testing/uploads'));
        parent::tearDown();
    }

    /** actingAs() skips the login, so the session data that a real login makes is added here. */
    public function be(Authenticatable $user, $guard = null)
    {
        $this->startSession();
        GuardSession::start($user);
        return parent::be($user, $guard);
    }

    /** Keep the same session ID between requests, like the cookie in a real browser does. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if (session()->isStarted()) {
            $this->withCookie(config('session.cookie'), session()->getId());
            $cookies = $this->prepareCookiesForRequest();
        }
        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /** The one-time token that the page would put in the form. */
    protected function actionToken(string $action, int $id): array
    {
        return ['action_token' => \App\Security\ActionToken::make($action, $id)];
    }
}
