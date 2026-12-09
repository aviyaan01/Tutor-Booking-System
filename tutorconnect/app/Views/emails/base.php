<?php
/**
 * Shared HTML email layout template for TutorConnect.
 * Variables expected:
 * - string  $appName
 * - string  $heading
 * - string  $bodyText   Plain-text body (escaped & converted to paragraphs)
 * - ?string $ctaLabel   Optional button text
 * - ?string $ctaUrl     Optional button URL
 * - string  $year
 */
$appName = (string) ($appName ?? (defined('APP_NAME') ? APP_NAME : 'TutorConnect'));
$heading = (string) ($heading ?? $appName);
$bodyText = (string) ($bodyText ?? '');
$ctaLabel = isset($ctaLabel) && trim((string) $ctaLabel) !== '' ? trim((string) $ctaLabel) : null;
$ctaUrl = isset($ctaUrl) && trim((string) $ctaUrl) !== '' ? trim((string) $ctaUrl) : null;
$year = (string) ($year ?? date('Y'));

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$paragraphs = preg_split('/\R{2,}/', trim($bodyText)) ?: [];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $esc($heading) ?></title>
</head>
<body style="margin:0;padding:0;background-color:#FAF6EF;font-family:Inter,'Noto Sans Bengali','Nirmala UI',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#12343B;font-variant-numeric:tabular-nums;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#FAF6EF;padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;background-color:#FFFFFF;border:1px solid #E7DFD1;border-radius:16px;overflow:hidden;">
          <!-- Teal Header with Brand Mark -->
          <tr>
            <td style="background-color:#1F7A7A;padding:24px 28px;">
              <table role="presentation" cellspacing="0" cellpadding="0">
                <tr>
                  <td style="width:36px;height:36px;background-color:#FAF6EF;border-radius:10px;text-align:center;vertical-align:middle;font-weight:800;font-size:20px;color:#1F7A7A;">
                    T
                  </td>
                  <td style="padding-left:12px;font-size:20px;font-weight:700;color:#FFFFFF;letter-spacing:-0.01em;">
                    <?= $esc($appName) ?>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Main Content -->
          <tr>
            <td style="padding:32px 28px 24px 28px;">
              <h1 style="margin:0 0 16px 0;font-size:22px;line-height:1.3;color:#12343B;font-weight:700;">
                <?= $esc($heading) ?>
              </h1>

              <?php foreach ($paragraphs as $para): ?>
                <?php if (trim($para) === '') continue; ?>
                <p style="margin:0 0 14px 0;font-size:15px;line-height:1.6;color:#334E52;">
                  <?= nl2br($esc(trim($para))) ?>
                </p>
              <?php endforeach; ?>

              <?php if ($ctaLabel !== null && $ctaUrl !== null): ?>
                <table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px 0 8px 0;">
                  <tr>
                    <td style="border-radius:10px;background-color:#1F7A7A;">
                      <a href="<?= $esc($ctaUrl) ?>" style="display:inline-block;padding:12px 24px;font-size:15px;font-weight:600;color:#FFFFFF;text-decoration:none;border-radius:10px;">
                        <?= $esc($ctaLabel) ?>
                      </a>
                    </td>
                  </tr>
                </table>
                <p style="margin:12px 0 0 0;font-size:12px;line-height:1.5;color:#5F7173;word-break:break-all;">
                  If the button doesn't work, copy this link: <?= $esc($ctaUrl) ?>
                </p>
              <?php endif; ?>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="padding:18px 28px;background-color:#F5EFE4;border-top:1px solid #E7DFD1;font-size:12px;line-height:1.5;color:#5F7173;">
              &copy; <?= $esc($year) ?> <?= $esc($appName) ?> &middot; Verified University Tutors &amp; Monthly Plans.<br>
              This is an automated message from TutorConnect.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
