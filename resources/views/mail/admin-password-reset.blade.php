<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset your password</title>
</head>
<body style="margin:0;padding:24px;background:#fff;color:#181818;font-family:Arial,sans-serif;font-size:15px;line-height:1.55">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;border-collapse:collapse">
        <tr><td style="padding:0 0 16px;border-bottom:1px solid #dedede;font-size:13px;font-weight:bold;letter-spacing:1px;text-transform:uppercase">Lars Möller</td></tr>
        <tr><td style="padding:24px 0 0">
            <h1 style="margin:0 0 16px;font-size:24px;line-height:1.2;font-weight:600">Reset your password</h1>
            <p style="margin:0 0 20px">A password reset was requested for your administration account.</p>
            <p style="margin:0 0 20px"><a href="{{ $resetUrl }}" style="display:inline-block;padding:10px 18px;background:#181818;color:#fff;text-decoration:none">Reset password</a></p>
            <p style="margin:0 0 12px">This link expires in {{ $minutes }} minutes.</p>
            <p style="margin:0 0 24px">If you did not request this reset, no action is required.</p>
        </td></tr>
        <tr><td style="padding:16px 0 0;border-top:1px solid #dedede;color:#707070;font-size:12px">moeller-lars.de</td></tr>
    </table>
</body>
</html>
