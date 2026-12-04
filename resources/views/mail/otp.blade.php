<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $appName }} verification code</title>
</head>
<body style="margin:0;padding:0;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:32px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="520" cellpadding="0" cellspacing="0"
                       style="background:#ffffff;border-radius:10px;padding:32px;text-align:center;">
                    <tr>
                        <td>
                            <h1 style="margin:0 0 12px;font-size:22px;color:#1a1a1a;">{{ $appName }}</h1>
                            <p style="margin:0 0 24px;font-size:15px;color:#555555;">
                                Use the code below to verify your account.
                            </p>
                            <div style="display:inline-block;padding:14px 28px;background:#f0c75e;border-radius:8px;
                                        font-size:30px;letter-spacing:8px;font-weight:bold;color:#1a1a1a;">
                                {{ $code }}
                            </div>
                            <p style="margin:24px 0 0;font-size:13px;color:#777777;">
                                This code expires in {{ $minutes }} minutes. If you did not request it, ignore this email.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
