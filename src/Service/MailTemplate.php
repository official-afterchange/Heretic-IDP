<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

/**
 * HTML body of the account mails, in the website's look: black, off-white, the site name in a large Didone,
 * small caps, hairlines and an outlined button. Mail clients ignore <style> blocks and most modern CSS, so the
 * layout is a table with inline styles, and the fonts fall back to Georgia / Times where Bodoni is missing.
 */
final class MailTemplate
{
    private const string BLACK = '#000000';
    private const string WHITE = '#f2efe9';
    private const string GREY = '#9a968f';
    private const string DIM = '#5f5c57';
    private const string HAIR = '#2b2a28';

    private const string DIDONE = "'Bodoni MT', 'Bodoni 72', Didot, Georgia, 'Times New Roman', serif";
    private const string SANS = "'Helvetica Neue', 'Segoe UI', Arial, sans-serif";

    /**
     * @param string $heading   the mail's title (e.g. "Vérifiez votre adresse email")
     * @param list<string> $paragraphs plain text, escaped here
     * @param string $note      small text under the button (e.g. "Si ce n’est pas vous…")
     */
    public static function render(
        string $siteName,
        string $siteUrl,
        string $heading,
        array $paragraphs,
        string $actionLabel,
        string $actionUrl,
        string $note,
    ): string {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $black = self::BLACK;
        $white = self::WHITE;
        $grey = self::GREY;
        $dim = self::DIM;
        $hair = self::HAIR;
        $didone = self::DIDONE;
        $sans = self::SANS;
        $smallCaps = "font-family: $sans; font-size: 11px; letter-spacing: 3px; text-transform: uppercase;";

        $body = '';
        foreach ($paragraphs as $paragraph) {
            $body .= "<p style=\"margin: 0 0 16px; font-family: $sans; font-size: 15px; line-height: 1.6; color: $grey;\">"
                . $e($paragraph) . '</p>';
        }

        $name = $e($siteName);
        $site = $e($siteUrl);
        $url = $e($actionUrl);

        return <<<HTML
            <!doctype html>
            <html lang="fr">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width, initial-scale=1">
              <meta name="color-scheme" content="dark">
              <meta name="supported-color-schemes" content="dark">
              <title>{$e($heading)}</title>
            </head>
            <body style="margin: 0; padding: 0; background: $black;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="$black" style="background: $black;">
                <tr>
                  <td align="center" style="padding: 48px 16px;">
                    <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width: 100%; max-width: 560px;">
                      <tr>
                        <td style="padding: 0 0 40px; $smallCaps color: $white; letter-spacing: 5px;">$name</td>
                      </tr>
                      <tr>
                        <td style="padding: 0 0 8px; font-family: $didone; font-size: 64px; line-height: 0.95; color: $white;">$name</td>
                      </tr>
                      <tr>
                        <td style="padding: 0 0 32px; border-bottom: 1px solid $hair;">&nbsp;</td>
                      </tr>
                      <tr>
                        <td style="padding: 32px 0 20px; font-family: $didone; font-size: 30px; line-height: 1.1; color: $white;">{$e($heading)}</td>
                      </tr>
                      <tr>
                        <td style="padding: 0 0 16px;">$body</td>
                      </tr>
                      <tr>
                        <td style="padding: 0 0 28px;">
                          <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                              <td style="border: 1px solid $white;">
                                <a href="$url" style="display: inline-block; padding: 14px 26px; $smallCaps color: $white; text-decoration: none;">{$e($actionLabel)}</a>
                              </td>
                            </tr>
                          </table>
                        </td>
                      </tr>
                      <tr>
                        <td style="padding: 0 0 8px; $smallCaps color: $dim;">Ou copiez ce lien</td>
                      </tr>
                      <tr>
                        <td style="padding: 0 0 32px; font-family: $sans; font-size: 12px; line-height: 1.5; word-break: break-all;"><a href="$url" style="color: $grey;">$url</a></td>
                      </tr>
                      <tr>
                        <td style="padding: 24px 0 0; border-top: 1px solid $hair; font-family: $sans; font-size: 13px; line-height: 1.6; color: $grey;">{$e($note)}</td>
                      </tr>
                      <tr>
                        <td style="padding: 40px 0 0; font-family: $sans; font-size: 12px; line-height: 1.6; color: $dim;">
                          <a href="$site" style="color: $dim;">$name</a> n’est pas affilié à Mojang Studios ni à Microsoft.
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>
              </table>
            </body>
            </html>
            HTML;
    }
}
