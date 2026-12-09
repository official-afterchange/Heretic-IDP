<?php

declare(strict_types=1);

use Heretic\Idp\Controller\AccountController;
use Heretic\Idp\Controller\AccountPageController;
use Heretic\Idp\Controller\AuthController;
use Heretic\Idp\Controller\HomePageController;
use Heretic\Idp\Controller\LauncherController;
use Heretic\Idp\Controller\MetaController;
use Heretic\Idp\Controller\MinecraftServicesController;
use Heretic\Idp\Controller\ProfileController;
use Heretic\Idp\Controller\ProfileTextureController;
use Heretic\Idp\Controller\SessionController;
use Heretic\Idp\Controller\TextureController;
use Slim\App;
use Heretic\Idp\Config;
use Slim\Interfaces\RouteCollectorProxyInterface;

return static function (App $app): void {
    // Home page for players. Launchers and game servers that are given the bare domain land here too and
    // follow the API Location header to Config::YGGDRASIL_ROOT.
    $app->get('/', [HomePageController::class, 'show']);

    // The Yggdrasil API, under Config::YGGDRASIL_ROOT. Also kept at the root (but its metadata) for clients set up
    // with the bare domain before the home page existed.
    $yggdrasil = static function (RouteCollectorProxyInterface $r): void {
        // Auth server
        $r->post('/authserver/authenticate', [AuthController::class, 'authenticate']);
        $r->post('/authserver/refresh', [AuthController::class, 'refresh']);
        $r->post('/authserver/validate', [AuthController::class, 'validate']);
        $r->post('/authserver/invalidate', [AuthController::class, 'invalidate']);
        $r->post('/authserver/signout', [AuthController::class, 'signout']);

        // Session server
        $r->post('/sessionserver/session/minecraft/join', [SessionController::class, 'join']);
        $r->get('/sessionserver/session/minecraft/hasJoined', [SessionController::class, 'hasJoined']);
        $r->get('/sessionserver/session/minecraft/profile/{uuid}', [SessionController::class, 'profile']);

        // Profile API
        $r->post('/api/profiles/minecraft', [ProfileController::class, 'lookupByNames']);
        $r->get('/api/users/profiles/minecraft/{name}', [ProfileController::class, 'lookupByName']);
        $r->get('/minecraftservices/minecraft/profile/lookup/name/{name}', [ProfileController::class, 'lookupByName']);
        $r->put('/api/user/profile/{uuid}/{type}', [ProfileTextureController::class, 'upload']);
        $r->delete('/api/user/profile/{uuid}/{type}', [ProfileTextureController::class, 'delete']);

        // api.minecraftservices.com subset (authlib-injector maps it to /minecraftservices)
        $r->post('/minecraftservices/player/certificates', [MinecraftServicesController::class, 'certificates']);
        $r->get('/minecraftservices/publickeys', [MinecraftServicesController::class, 'publicKeys']);
        $r->get('/minecraftservices/player/attributes', [MinecraftServicesController::class, 'attributes']);
        $r->get('/minecraftservices/privacy/blocklist', [MinecraftServicesController::class, 'blocklist']);
        $r->get('/minecraftservices/minecraft/profile', [MinecraftServicesController::class, 'profile']);
    };
    $yggdrasil($app);
    // Not static: Slim binds group callbacks to its container.
    $app->group(Config::YGGDRASIL_ROOT, function (RouteCollectorProxyInterface $r) use ($yggdrasil): void {
        // API metadata (authlib-injector discovery), with or without the trailing slash.
        $r->get('', [MetaController::class, 'index']);
        $r->get('/', [MetaController::class, 'index']);
        $yggdrasil($r);
    });

    // Heretic account API
    $app->post('/api/account/register', [AccountController::class, 'register']);
    $app->get('/api/account', [AccountController::class, 'me']);
    $app->post('/api/account/password', [AccountController::class, 'changePassword']);
    $app->post('/api/account/email/resend', [AccountController::class, 'resendVerification']);
    $app->post('/api/account/email/verify', [AccountController::class, 'verifyEmail']);
    $app->post('/api/account/password/forgot', [AccountController::class, 'forgotPassword']);
    $app->post('/api/account/password/reset', [AccountController::class, 'resetPassword']);
    $app->post('/api/account/profiles', [AccountController::class, 'createProfile']);
    $app->put('/api/account/profiles/{uuid}/name', [AccountController::class, 'renameProfile']);

    // Launcher login through the website (account page #/launcher, then a heretic:// link)
    $app->post('/api/launcher/authorize', [LauncherController::class, 'authorize']);
    $app->post('/api/launcher/token', [LauncherController::class, 'token']);

    // Web account manager
    $app->get('/account', [AccountPageController::class, 'dashboard']);

    // Pages opened from email links
    $app->get('/account/verify-email', [AccountPageController::class, 'verifyEmail']);
    $app->get('/account/reset-password', [AccountPageController::class, 'resetPassword']);

    // Texture hosting
    $app->get('/textures/{hash}', [TextureController::class, 'show']);
};
