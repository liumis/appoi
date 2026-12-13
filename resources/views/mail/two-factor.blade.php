@php
    $digits = str_split($code);
    $validFor = $minutes === 60
        ? '1 valandą'
        : $minutes.' min.';
@endphp
<!DOCTYPE html>
<html lang="lt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Prisijungimo kodas</title>
</head>
<body style="margin:0;padding:0;background:#f2f2f2;color:#222222;font-family:Inter,Helvetica,Arial,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">
        Prisijungimo kodas {{ $code }}. Galioja {{ $validFor }}.
    </div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f2f2;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border:1px solid #c9c9c9;">
                    <tr>
                        <td style="background:#222222;padding:28px 32px;">
                            <img src="{{ $message->embed(public_path('images/logo-white.png')) }}" alt="appoi" width="86" height="28" style="display:block;height:28px;width:86px;border:0;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px;">
                            <p style="margin:0 0 8px;font-size:12px;font-weight:500;letter-spacing:0.14em;text-transform:uppercase;color:#6b6b6b;">
                                Prisijungimo kodas
                            </p>
                            <p style="margin:0 0 24px;font-size:16px;line-height:1.5;color:#222222;">
                                Įveskite šį kodą, kad užbaigtumėte prisijungimą.
                            </p>
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 16px;">
                                <tr>
                                    @foreach ($digits as $digit)
                                        <td style="width:44px;height:52px;border:1px solid #222222;text-align:center;font-size:24px;font-weight:600;letter-spacing:0;color:#222222;font-family:Inter,Helvetica,Arial,sans-serif;">
                                            {{ $digit }}
                                        </td>
                                        @if (! $loop->last)
                                            <td style="width:8px;font-size:0;line-height:0;">&nbsp;</td>
                                        @endif
                                    @endforeach
                                </tr>
                            </table>
                            <p style="margin:0 0 24px;font-size:14px;line-height:1.5;color:#6b6b6b;">
                                Kodas galioja {{ $validFor }}.
                            </p>
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td bgcolor="#222222" style="background:#222222;">
                                        <a href="{{ $loginUrl }}" style="display:inline-block;padding:12px 18px;font-size:14px;font-weight:600;line-height:1;color:#ffffff;text-decoration:none;">Prisijungti</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 32px 28px;">
                            <p style="margin:0;border-top:1px solid #c9c9c9;padding-top:16px;font-size:12px;line-height:1.5;color:#6b6b6b;">
                                Jei jungtis bandėte ne jūs, šį laišką ignoruokite.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
