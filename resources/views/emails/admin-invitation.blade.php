<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KNOWURLOCAL admin invitation</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f3f6fa;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #e5eaf2;border-radius:14px;">
        <tr>
            <td style="padding:18px 24px;background:#3568c8;border-radius:14px 14px 0 0;color:#fff;font-size:14px;font-weight:700;letter-spacing:.08em;">
                KNOWURLOCAL
            </td>
        </tr>
        <tr>
            <td style="padding:28px 24px 24px;">
                <p style="margin:0 0 8px;color:#3568c8;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;">
                    {{ $roleLabel ?? 'Administrator' }} invitation
                </p>
                <h1 style="margin:0 0 12px;color:#172033;font-size:22px;line-height:1.3;font-weight:700;">You're invited to KNOWURLOCAL</h1>
                <p style="margin:0 0 20px;color:#4b5563;font-size:14px;line-height:1.55;">
                    @if (!empty($agencyName))
                        You've been invited to manage {{ $agencyName }}. Your access is limited to this agency.
                    @else
                        Complete your administrator registration using the link below.
                    @endif
                </p>
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 18px;">
                    <tr>
                        <td align="center" bgcolor="#3568c8" style="border-radius:8px;">
                            <a href="{{ $link }}" style="display:inline-block;padding:12px 20px;color:#fff;font-size:14px;font-weight:700;text-decoration:none;">Complete registration</a>
                        </td>
                    </tr>
                </table>
                <p style="margin:0;color:#596579;font-size:13px;line-height:1.5;">
                    This invitation expires in 24 hours. If you weren't expecting it, ignore this email.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
