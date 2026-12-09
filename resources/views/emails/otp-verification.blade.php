<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KNOWURLOCAL verification code</title>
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
                <h1 style="margin:0 0 12px;color:#172033;font-size:22px;line-height:1.3;font-weight:700;">
                    @if (!empty($isAdmin))
                        Verify your administrator account
                    @else
                        Verify your email
                    @endif
                </h1>
                <p style="margin:0 0 16px;color:#4b5563;font-size:14px;line-height:1.55;">
                    Your KNOWURLOCAL verification code is:
                </p>
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 16px;background:#f4f7fc;border:1px solid #dce5f2;border-radius:10px;">
                    <tr>
                        <td style="padding:14px 20px;color:#244d91;font-family:Consolas,'Courier New',monospace;font-size:28px;line-height:1.2;font-weight:700;letter-spacing:7px;white-space:nowrap;">
                            {{ $otp }}
                        </td>
                    </tr>
                </table>
                <p style="margin:0;color:#596579;font-size:13px;line-height:1.5;">
                    This code expires in 10 minutes. If you didn't request it, ignore this email.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
