<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>GCash QR Code</title>
</head>
<body>
    <p>Hello {{ $user->name ?? $user->email }},</p>
    <p>Thank you for your order. Please find the attached GCash QR code — scan it using your GCash app 
        to complete the payment. You have <strong>15 minutes</strong> to complete the payment before the order expires.</p>
    <p>If you have questions, reply to this email.</p>
    <p>Thanks,<br/>Mushketplace Team</p>
</body>
</html>
