<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Auth;

/**
 * Member sign-in through the real screens, one browser at a time: each browser
 * has its own User-Agent header and cookies, and a new browser starts with an
 * empty session.
 */
trait SignsInOnDevices
{
    public const string ANDROID_UA = 'Mozilla/5.0 (Linux; Android 13; TECNO KI5k Build/TP1A.220624.014; wv) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36';

    public const string SAMSUNG_UA = 'Mozilla/5.0 (Linux; Android 14; SM-A055F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36';

    /**
     * Signs in with a code on a browser with $ua and the given cookies (none: a
     * browser never used before). Returns the browser's cookies after sign-in.
     *
     * @param  array<string, string>  $cookies
     * @return array{device: string, device_token: string}
     */
    protected function signInOnDevice(string $ua = self::ANDROID_UA, array $cookies = [], string $phone = '0803 412 7756'): array
    {
        $this->newBrowser($ua, $cookies);
        $this->travel(61)->seconds();

        $this->post('/sign-in', ['phone' => $phone])->assertRedirect('/sign-in/code');
        $sent = $this->fakeSms()->sent();
        preg_match('/your code is (\d+)\./', (string) end($sent)->text, $matches);

        $response = $this->post('/sign-in/code', ['code' => $matches[1]])->assertRedirect('/app');

        return [
            'device' => $response->getCookie('device')?->getValue() ?? $cookies['device'],
            'device_token' => (string) $response->getCookie('device_token')?->getValue(),
        ];
    }

    /**
     * The cookie jar is shared by every request in a test; in the app it is new
     * for each request. Call before a request whose response cookies are checked.
     */
    protected function forgetQueuedCookies(): void
    {
        $jar = $this->app['cookie'];
        foreach ($jar->getQueuedCookies() as $cookie) {
            $jar->unqueue($cookie->getName(), $cookie->getPath());
        }
    }

    /**
     * Starts a new browser: nobody signed in, an empty session, only $cookies.
     *
     * @param  array<string, string>  $cookies
     */
    protected function newBrowser(string $ua = self::ANDROID_UA, array $cookies = []): void
    {
        $this->forgetQueuedCookies();
        Auth::forgetGuards();
        $this->app['session']->driver()->flush();
        $this->app['session']->driver()->regenerate();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withHeader('User-Agent', $ua);
        $this->withCookies($cookies);
    }
}
