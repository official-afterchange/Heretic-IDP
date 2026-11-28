<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Service\AccountEmailService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Minimal HTML pages behind the links sent by email, until a website exists.
 */
final readonly class AccountPageController
{
    public function __construct(
        private Config $config,
        private AccountEmailService $emails,
    ) {
    }

    public function verifyEmail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $request->getQueryParams()['token'] ?? null;
        $ok = is_string($token) && $token !== '' && $this->emails->verify($token);

        return $this->page(
            $response,
            $ok ? 'Email verified' : 'Link invalid or expired',
            $ok
                ? '<p>Your email address is verified. You can close this page.</p>'
                : '<p>This verification link is invalid or has expired. Request a new one from the launcher.</p>',
            $ok ? 200 : 400,
        );
    }

    /**
     * GET /account: single-page account manager (public/assets/account.js) on top of the JSON APIs.
     */
    public function dashboard(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $name = $this->e($this->config->serverName);
        $html = <<<HTML
            <!doctype html>
            <html lang="en">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width, initial-scale=1">
              <title>Account · {$name}</title>
              <link rel="stylesheet" href="/assets/account.css">
              <script src="/assets/account.js" defer></script>
            </head>
            <body data-server-name="{$name}">
              <main id="app"><noscript>JavaScript is required to manage your account.</noscript></main>
            </body>
            </html>
            HTML;

        // Skins may be served from another origin (TEXTURES_BASE_URL).
        $textures = parse_url($this->config->texturesBaseUrl);
        $textureOrigin = isset($textures['scheme'], $textures['host'])
            ? $textures['scheme'] . '://' . $textures['host'] . (isset($textures['port']) ? ':' . $textures['port'] : '')
            : '';

        $response->getBody()->write($html);

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader(
                'Content-Security-Policy',
                "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' {$textureOrigin}; "
                . "connect-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'",
            );
    }

    public function resetPassword(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $request->getQueryParams()['token'] ?? '';
        $nonce = base64_encode(random_bytes(16));

        $body = <<<HTML
            <form id="reset">
              <input type="hidden" name="token" value="{$this->e(is_string($token) ? $token : '')}">
              <label>New password<input type="password" name="newPassword" minlength="8" required autocomplete="new-password"></label>
              <label>Confirm<input type="password" name="confirm" minlength="8" required autocomplete="new-password"></label>
              <button type="submit">Change password</button>
              <p id="msg" role="status"></p>
            </form>
            <script nonce="{$nonce}">
              const form = document.getElementById('reset');
              const msg = document.getElementById('msg');
              form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const data = new FormData(form);
                if (data.get('newPassword') !== data.get('confirm')) {
                  msg.textContent = 'Passwords do not match.';
                  return;
                }
                const res = await fetch('/api/account/password/reset', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  body: JSON.stringify({ token: data.get('token'), newPassword: data.get('newPassword') }),
                });
                if (res.status === 204) {
                  form.replaceChildren(Object.assign(document.createElement('p'), {
                    textContent: 'Password changed. You can log in from the launcher.',
                  }));
                } else {
                  const err = await res.json().catch(() => ({}));
                  msg.textContent = err.errorMessage || 'Something went wrong.';
                }
              });
            </script>
            HTML;

        return $this->page($response, 'Reset your password', $body, 200, $nonce);
    }

    private function page(
        ResponseInterface $response,
        string $title,
        string $body,
        int $status,
        ?string $nonce = null,
    ): ResponseInterface {
        $html = <<<HTML
            <!doctype html>
            <html lang="en">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width, initial-scale=1">
              <title>{$this->e($title)} · {$this->e($this->config->serverName)}</title>
              <style>
                body { font-family: system-ui, sans-serif; background: #111; color: #eee; margin: 0;
                       min-height: 100vh; display: grid; place-items: center; padding: 16px; box-sizing: border-box; }
                main { max-width: 360px; width: 100%; }
                label { display: block; margin: 12px 0; }
                input { display: block; width: 100%; box-sizing: border-box; margin-top: 4px; padding: 8px;
                        border-radius: 6px; border: 1px solid #444; background: #1c1c1c; color: inherit; }
                button { padding: 10px 16px; border: 0; border-radius: 6px; background: #b3261e; color: #fff; cursor: pointer; }
              </style>
            </head>
            <body><main><h1>{$this->e($title)}</h1>{$body}</main></body>
            </html>
            HTML;

        $scriptSrc = $nonce === null ? "'none'" : "'nonce-{$nonce}'";
        $response->getBody()->write($html);

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            // The token is in the URL: never leak it through the Referer header.
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader(
                'Content-Security-Policy',
                "default-src 'none'; style-src 'unsafe-inline'; script-src {$scriptSrc}; connect-src 'self'; form-action 'none'; frame-ancestors 'none'",
            );
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
