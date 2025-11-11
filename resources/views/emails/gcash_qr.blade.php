<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>GCash QR Code</title>
</head>
<body>
    <p>Hello {{ $user->name ?? $user->email }},</p>
    <p>Thank you for your order. Please find attached the GCash QR code — scan it using your GCash app to complete the payment.</p>
    <p>If you have questions, reply to this email.</p>
    <p>Thanks,<br/>Mushketplace Team</p>
</body>
</html>
