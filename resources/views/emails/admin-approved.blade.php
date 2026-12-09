<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KNOWURLOCAL account approved</title>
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
                <h1 style="margin:0 0 12px;color:#172033;font-size:22px;line-height:1.3;font-weight:700;">Your admin account is approved</h1>
                <p style="margin:0 0 20px;color:#4b5563;font-size:14px;line-height:1.55;">
                    Hello {{ $firstName }}, you can now sign in to KNOWURLOCAL using the credentials you created.
                </p>
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 18px;">
                    <tr>
                        <td align="center" bgcolor="#3568c8" style="border-radius:8px;">
                            <a href="{{ $loginLink }}" style="display:inline-block;padding:12px 20px;color:#fff;font-size:14px;font-weight:700;text-decoration:none;">Sign in</a>
                        </td>
                    </tr>
                </table>
                <p style="margin:0;color:#596579;font-size:13px;line-height:1.5;">
                    If you weren't expecting this approval, contact your system administrator.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
