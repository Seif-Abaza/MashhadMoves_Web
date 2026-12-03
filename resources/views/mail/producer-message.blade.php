<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $appName }}</title>
</head>
<body style="font-family:Arial,Helvetica,sans-serif;color:#222;">
    <h2>{{ $appName }}</h2>
    <p>You have a new message from the admin team.</p>
    <blockquote style="border-left:3px solid #c8ff00;padding-left:12px;color:#444;">
        {{ $body }}
    </blockquote>
    <p>
        <a href="{{ $link }}">View and reply to your message</a>
    </p>
    <p style="color:#888;font-size:12px;">This is an automated notification. Please do not reply to this email.</p>
</body>
</html>
