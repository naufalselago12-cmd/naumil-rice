@php
  $logoFile = public_path('images' . DIRECTORY_SEPARATOR . 'logo-email.png');
  if (!is_file($logoFile)) {
      $logoFile = public_path('images' . DIRECTORY_SEPARATOR . 'logo-round.png');
  }
  $logoSrc = asset('images/' . basename($logoFile));
  $shouldEmbedLogo = $embedLogo ?? true;
  if ($shouldEmbedLogo && isset($message) && is_file($logoFile)) {
      try {
          $logoBytes = @file_get_contents($logoFile);
          if ($logoBytes !== false && $logoBytes !== '') {
              $logoSrc = $message->embedData($logoBytes, 'naumil-logo.png', 'image/png');
          }
      } catch (\Throwable $e) {
          // Fallback to public asset URL
      }
  }
@endphp
<!DOCTYPE html>
<html lang="id" xmlns="http://www.w3.org/1999/xhtml">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="x-apple-disable-message-reformatting">
  <title>@yield('title', 'Naumil Store')</title>
  <style>
    body, table, td, a {
      -webkit-text-size-adjust: 100%;
      -ms-text-size-adjust: 100%;
    }
    table, td {
      mso-table-lspace: 0pt;
      mso-table-rspace: 0pt;
    }
    img {
      -ms-interpolation-mode: bicubic;
      border: 0;
      outline: none;
      text-decoration: none;
    }
    body {
      margin: 0 !important;
      padding: 0 !important;
      width: 100% !important;
      background-color: #f8fafc;
      font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      color: #1e293b;
      line-height: 1.6;
    }
    @media only screen and (max-width: 600px) {
      .email-shell {
        padding: 16px 10px !important;
      }
      .email-card {
        border-radius: 16px !important;
      }
      .email-header {
        padding: 24px 18px 22px 18px !important;
      }
      .email-body {
        padding: 24px 18px !important;
      }
      .email-footer {
        padding: 18px 16px !important;
      }
      .otp-code-text {
        font-size: 30px !important;
        letter-spacing: 6px !important;
      }
    }
  </style>
</head>
<body style="margin: 0; padding: 0; background-color: #f8fafc; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1e293b;">
  <!-- Hidden Preheader Text -->
  <div style="display: none; font-size: 1px; color: #f8fafc; line-height: 1px; max-height: 0px; max-width: 0px; opacity: 0; overflow: hidden;">
    @yield('preheader', 'Informasi resmi dari Naumil Store - Kuliner Nusantara & Open PO')
  </div>

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8fafc;">
    <tr>
      <td align="center" class="email-shell" style="padding: 28px 14px;">
        <!-- Main Email Card -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="email-card" style="max-width: 580px; background-color: #ffffff; border-radius: 20px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 10px 30px rgba(76, 5, 25, 0.08);">
          <!-- Gold Top Accent Bar -->
          <tr>
            <td style="height: 4px; background-color: #f59e0b; background-image: linear-gradient(90deg, #f59e0b 0%, #fbbf24 50%, #e11d48 100%); font-size: 0; line-height: 0;">&nbsp;</td>
          </tr>

          <!-- Brand Header (Matches Web Naumil Store VIP Burgundy/Crimson Gradient) -->
          <tr>
            <td align="center" class="email-header" style="background-color: #881337; background-image: linear-gradient(135deg, #3b071e 0%, #881337 52%, #be123c 100%); padding: 30px 24px 26px 24px; text-align: center;">
              <!-- Circular Logo -->
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin: 0 auto 12px auto;">
                <tr>
                  <td align="center" style="background-color: #ffffff; border-radius: 50%; padding: 3px; border: 2px solid #fde68a; box-shadow: 0 6px 18px rgba(0, 0, 0, 0.25);">
                    <img
                      src="{{ $logoSrc }}"
                      alt="Naumil Rice Bowl Logo"
                      width="76"
                      height="76"
                      style="display: block; width: 76px; height: 76px; border-radius: 50%; object-fit: cover;"
                    />
                  </td>
                </tr>
              </table>

              <h1 style="margin: 0; font-size: 22px; font-weight: 800; letter-spacing: -0.3px; color: #ffffff; line-height: 1.2;">
                Naumil Store
              </h1>
              <p style="margin: 5px 0 0 0; font-size: 11px; font-weight: 700; letter-spacing: 1.4px; text-transform: uppercase; color: #fde68a;">
                @yield('header_subtitle', 'KULINER NUSANTARA & OPEN PO')
              </p>
            </td>
          </tr>

          <!-- Main Body -->
          <tr>
            <td class="email-body" style="padding: 32px 28px; background-color: #ffffff;">
              @hasSection('badge')
                <div style="margin-bottom: 14px;">
                  @yield('badge')
                </div>
              @endif

              @yield('content')
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td align="center" class="email-footer" style="background-color: #f8fafc; padding: 20px 24px; border-top: 1px solid #e2e8f0; text-align: center;">
              <p style="margin: 0 0 6px 0; font-size: 12px; font-weight: 700; color: #334155;">
                Naumil Store &bull; Kuliner Nusantara &amp; Open PO
              </p>
              <p style="margin: 0 0 6px 0; font-size: 11.5px; color: #64748b; line-height: 1.5;">
                @yield('footer_note', 'Email ini dikirim secara otomatis oleh sistem Naumil Store. Mohon tidak membalas email ini secara langsung.')
              </p>
              <p style="margin: 0; font-size: 11px; color: #94a3b8;">
                &copy; {{ date('Y') }} Naumil Store. Seluruh hak cipta dilindungi.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
