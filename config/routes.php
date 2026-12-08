<?php

declare(strict_types=1);

use Heretic\Idp\Controller\AccountController;
use Heretic\Idp\Controller\AccountPageController;
use Heretic\Idp\Controller\AuthController;
use Heretic\Idp\Controller\MetaController;
use Heretic\Idp\Controller\MinecraftServicesController;
use Heretic\Idp\Controller\ProfileController;
use Heretic\Idp\Controller\ProfileTextureController;
use Heretic\Idp\Controller\SessionController;
use Heretic\Idp\Controller\TextureController;
use Slim\App;

return static function (App $app): void {
    // API metadata (authlib-injector discovery)
    $app->get('/', [MetaController::class, 'index']);
    $app->get('/.well-known/jwks.json', [MetaController::class, 'jwks']);

    // Auth server
    $app->post('/authserver/authenticate', [AuthController::class, 'authenticate']);
    $app->post('/authserver/refresh', [AuthController::class, 'refresh']);
    $app->post('/authserver/validate', [AuthController::class, 'validate']);
    $app->post('/authserver/invalidate', [AuthController::class, 'invalidate']);
    $app->post('/authserver/signout', [AuthController::class, 'signout']);

    // Session server
    $app->post('/sessionserver/session/minecraft/join', [SessionController::class, 'join']);
    $app->get('/sessionserver/session/minecraft/hasJoined', [SessionController::class, 'hasJoined']);
    $app->get('/sessionserver/session/minecraft/profile/{uuid}', [SessionController::class, 'profile']);

    // Profile API
    $app->post('/api/profiles/minecraft', [ProfileController::class, 'lookupByNames']);
    $app->get('/api/users/profiles/minecraft/{name}', [ProfileController::class, 'lookupByName']);
    $app->get('/minecraftservices/minecraft/profile/lookup/name/{name}', [ProfileController::class, 'lookupByName']);
    $app->put('/api/user/profile/{uuid}/{type}', [ProfileTextureController::class, 'upload']);
    $app->delete('/api/user/profile/{uuid}/{type}', [ProfileTextureController::class, 'delete']);

    // api.minecraftservices.com subset (authlib-injector maps it to /minecraftservices)
    $app->post('/minecraftservices/player/certificates', [MinecraftServicesController::class, 'certificates']);
    $app->get('/minecraftservices/publickeys', [MinecraftServicesController::class, 'publicKeys']);
    $app->get('/minecraftservices/player/attributes', [MinecraftServicesController::class, 'attributes']);
    $app->get('/minecraftservices/privacy/blocklist', [MinecraftServicesController::class, 'blocklist']);
    $app->get('/minecraftservices/minecraft/profile', [MinecraftServicesController::class, 'profile']);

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
    $app->post('/api/account/website-token', [AccountController::class, 'websiteToken']);

    // Web account manager
    $app->get('/account', [AccountPageController::class, 'dashboard']);

    // Pages opened from email links
    $app->get('/account/verify-email', [AccountPageController::class, 'verifyEmail']);
    $app->get('/account/reset-password', [AccountPageController::class, 'resetPassword']);

    // Texture hosting
    $app->get('/textures/{hash}', [TextureController::class, 'show']);
};
