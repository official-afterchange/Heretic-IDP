<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Http\Assets;
use Heretic\Idp\Service\AccountEmailService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The account manager page, and the pages behind the links sent by email.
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
            $ok ? 'Adresse vérifiée' : 'Lien invalide ou expiré',
            $ok
                ? '<p class="hint">Votre adresse email est vérifiée. Vous pouvez fermer cette page.</p>'
                : '<p class="hint">Ce lien est invalide ou a expiré. Demandez-en un nouveau depuis votre compte ou le launcher.</p>',
            $ok ? 200 : 400,
        );
    }

    /**
     * GET /account: single-page account manager (public/assets/account.js) on top of the JSON APIs.
     */
    public function dashboard(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $name = $this->e($this->config->siteName);
        $asset = Assets::url(...);
        $html = <<<HTML
            <!doctype html>
            <html lang="fr">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width, initial-scale=1">
              <title>Mon compte · {$name}</title>
              <link rel="icon" type="image/svg+xml" href="{$asset('favicon.svg')}">
              <link rel="icon" href="{$asset('favicon.ico')}" sizes="any">
              <link rel="apple-touch-icon" href="{$asset('apple-touch-icon.png')}">
              <link rel="stylesheet" href="{$asset('account.css')}">
              <script src="{$asset('player.js')}" defer></script>
              <script src="{$asset('account.js')}" defer></script>
            </head>
            <body data-site-name="{$name}" data-symbol="{$asset('symbol.svg')}">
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
            <p class="hint">Choisissez un nouveau mot de passe. Vous serez déconnecté partout.</p>
            <form id="reset">
              <input type="hidden" name="token" value="{$this->e(is_string($token) ? $token : '')}">
              <label>Nouveau mot de passe<input type="password" name="newPassword" minlength="8" required autocomplete="new-password"></label>
              <label>Confirmer le mot de passe<input type="password" name="confirm" minlength="8" required autocomplete="new-password"></label>
              <button type="submit">Changer le mot de passe</button>
              <p id="msg" class="msg error" role="status"></p>
            </form>
            <script nonce="{$nonce}">
              const form = document.getElementById('reset');
              const msg = document.getElementById('msg');
              form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const data = new FormData(form);
                if (data.get('newPassword') !== data.get('confirm')) {
                  msg.textContent = 'Les deux mots de passe ne correspondent pas.';
                  return;
                }
                const res = await fetch('/api/account/password/reset', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  body: JSON.stringify({ token: data.get('token'), newPassword: data.get('newPassword') }),
                });
                if (res.status === 204) {
                  form.replaceChildren(Object.assign(document.createElement('p'), {
                    className: 'msg ok',
                    textContent: 'Mot de passe changé. Connectez-vous avec dans le launcher ou sur votre compte.',
                  }));
                } else {
                  const err = await res.json().catch(() => ({}));
                  const min = /^Password must be at least (\d+) characters\.$/.exec(err.errorMessage || '');
                  msg.textContent = min
                    ? `Le mot de passe doit faire au moins \${min[1]} caractères.`
                    : err.errorMessage === 'Invalid or expired reset link.'
                      ? 'Ce lien est invalide ou a expiré. Demandez-en un nouveau depuis « Mot de passe oublié ? ».'
                      : 'Le mot de passe n’a pas été changé. Demandez un nouveau lien et réessayez.';
                }
              });
            </script>
            HTML;

        return $this->page($response, 'Nouveau mot de passe', $body, 200, $nonce);
    }

    private function page(
        ResponseInterface $response,
        string $title,
        string $body,
        int $status,
        ?string $nonce = null,
    ): ResponseInterface {
        $asset = Assets::url(...);
        $html = <<<HTML
            <!doctype html>
            <html lang="fr">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width, initial-scale=1">
              <title>{$this->e($title)} · {$this->e($this->config->siteName)}</title>
              <link rel="icon" type="image/svg+xml" href="{$asset('favicon.svg')}">
              <link rel="icon" href="{$asset('favicon.ico')}" sizes="any">
              <link rel="apple-touch-icon" href="{$asset('apple-touch-icon.png')}">
              <link rel="stylesheet" href="{$asset('account.css')}">
            </head>
            <body><main>
              <nav class="topnav" aria-label="Site">
                <div class="navcol"><span class="mark">{$this->e($this->config->siteName)}</span></div>
                <div class="navcol"><a href="/">Accueil</a></div>
                <div class="navcol"><a href="/account">Mon compte</a></div>
              </nav>
              <div class="auth">
                <p class="brand">{$this->e($this->config->siteName)}</p>
                <section class="card"><h1>{$this->e($title)}</h1>{$body}</section>
              </div>
            </main></body>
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
                "default-src 'none'; style-src 'self'; script-src {$scriptSrc}; connect-src 'self'; form-action 'none'; frame-ancestors 'none'",
            );
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
