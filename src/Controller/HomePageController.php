<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Config;
use Heretic\Idp\Http\Assets;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /: the players' home page (public/assets/home.{js,css}). Launchers and game servers given the bare
 * domain land here too: AuthlibInjectorHeaderMiddleware sends them on to the Yggdrasil API root.
 */
final readonly class HomePageController
{
    public function __construct(private Config $config)
    {
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $name = $this->e($this->config->siteName);
        $address = $this->e($this->config->serverAddress);

        $addressBlock = $address === '' ? '' : <<<HTML
            <div class="address">
                      <p class="small-caps">Adresse du serveur</p>
                      <code id="server-address">{$address}</code>
                      <button type="button" class="secondary" data-copy="server-address">Copier l’adresse</button>
                    </div>
            HTML;
        $discord = $this->config->discordServerId;
        $joinLink = $discord === '' ? '' : '<a href="#rejoindre">Rejoindre</a>';
        // Filled by home.js from Discord's public widget data (the widget must be enabled in the server settings).
        $discordWidget = $discord === '' ? '' : <<<HTML
            <section class="join" id="rejoindre" data-discord="{$discord}">
                      <h2>Rejoindre le serveur</h2>
                      <div class="discord" aria-live="polite"><p class="muted">Chargement du Discord…</p></div>
                    </section>
            HTML;

        $asset = Assets::url(...);
        $html = <<<HTML
            <!doctype html>
            <html lang="fr">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width, initial-scale=1">
              <title>{$name} · Serveur Minecraft</title>
              <meta name="description" content="{$name}, un serveur Minecraft. Créez votre compte, choisissez votre skin et rejoignez le serveur.">
              <link rel="icon" type="image/svg+xml" href="{$asset('favicon.svg')}">
              <link rel="icon" href="{$asset('favicon.ico')}" sizes="any">
              <link rel="apple-touch-icon" href="{$asset('apple-touch-icon.png')}">
              <link rel="stylesheet" href="{$asset('account.css')}">
              <link rel="stylesheet" href="{$asset('home.css')}">
              <script src="{$asset('player.js')}" defer></script>
              <script src="{$asset('home.js')}" defer></script>
            </head>
            <body class="home">
              <main>
                <div class="stage">
                  <nav class="topnav" aria-label="Site">
                    <div class="navcol"><span class="mark"><img class="symbol" src="{$asset('symbol.svg')}" alt="">{$name}</span></div>
                    <div class="navcol"><a href="/" aria-current="page">Accueil</a></div>
                    <div class="navcol">{$joinLink}</div>
                    <div class="navcol end">
                      <a href="/account#/login" data-guest>Connexion</a>
                      <a href="/account" data-member hidden>Mon compte</a>
                    </div>
                  </nav>

                  <div class="hero">
                    <div id="player" data-label="Un joueur encapuchonné, en 3D"></div>
                    <h1 class="title">{$name}</h1>
                  </div>

                  <section class="intro" aria-label="Le serveur">
                    <p class="lede">
                      <strong>Un serveur Minecraft.</strong>
                      Créez votre compte {$name}, choisissez votre skin, puis rejoignez-nous avec le launcher.
                    </p>
                    {$addressBlock}
                    <div class="actions">
                      <a class="button" href="/account#/register" data-guest>Créer un compte</a>
                    </div>
                  </section>
                </div>

                {$discordWidget}

                <footer>
                  <p>{$name} n’est pas affilié à Mojang Studios ni à Microsoft.</p>
                </footer>
              </main>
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
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader(
                'Content-Security-Policy',
                "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' {$textureOrigin} https://cdn.discordapp.com; "
                . "connect-src 'self' https://discord.com; form-action 'none'; base-uri 'none'; frame-ancestors 'none'",
            );
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
