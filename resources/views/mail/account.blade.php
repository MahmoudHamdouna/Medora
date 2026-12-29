@php
    $invite = $kind === 'invite';
    $direction = $ar ? 'rtl' : 'ltr';
    $instructions = match ($kind) {
        'reset' => $ar ? 'أدخل هذا الرمز في صفحة استعادة كلمة المرور، ثم اختر كلمة مرور جديدة.' : 'Enter this code on the password recovery page, then choose a new password.',
        'verify' => $ar ? 'أدخل هذا الرمز لتأكيد بريدك الإلكتروني ومتابعة إعداد حسابك.' : 'Enter this code to verify your email and continue setting up your account.',
        'invite' => $ar ? 'أضافتك إدارة العيادة إلى فريقها. اختر كلمة مرور لتفعيل حسابك.' : 'Your clinic has invited you to join the team. Choose a password to activate your account.',
    };
@endphp
<!doctype html>
<html lang="{{ $ar ? 'ar' : 'en' }}" dir="{{ $direction }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
    <style>
        @media screen and (max-width:480px) {
            .outer {padding:16px 8px!important}
            .body {padding:24px 16px!important}
            h1 {font-size:23px!important}
            .digits {font-size:32px!important;letter-spacing:6px!important}
        }
    </style>
</head>
<body style="margin:0;background:#f2f5fc;color:#132044;font-family:Tahoma,Arial,sans-serif">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">{{ $instructions }}</div>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#f2f5fc">
<tr><td align="center" class="outer" style="padding:36px 12px">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#ffffff" style="max-width:536px;border:1px solid #e0e6f5;border-radius:18px">
        <tr><td class="body" align="center" dir="{{ $direction }}" style="padding:36px 40px;text-align:center">
            <table role="presentation" cellspacing="0" cellpadding="0" dir="ltr" style="margin:0 auto">
                <tr>
                    <td><img src="{{ asset('favicon/apple-touch-icon.png') }}" alt="" width="36" height="36" style="display:block;border:0"></td>
                    <td style="padding-left:7px;font:bold 27px Arial,sans-serif;letter-spacing:-1px;color:#112049">Medora</td>
                </tr>
            </table>
            <h1 style="margin:28px 0 10px;font-size:27px;line-height:1.45;color:#121e42">{{ $subject }}</h1>
            <p dir="{{ $direction }}" style="margin:0;color:#485979;font-size:16px;line-height:1.8">{{ $instructions }}</p>
            @if ($invite)
                <p style="margin:24px 0 12px"><a href="{{ $action }}" style="display:inline-block;background:#3547df;color:#ffffff;padding:16px 32px;border-radius:12px;text-decoration:none;font-size:17px;font-weight:bold">{{ $ar ? 'تفعيل حسابي' : 'Activate my account' }}</a></p>
                <p style="margin:0;color:#455679;font-size:14px;line-height:1.7">{{ $ar ? 'رابط التفعيل صالح لساعة واحدة ولمرة واحدة.' : 'This one-time invitation expires in one hour.' }}</p>
            @else
                <div class="digits" dir="ltr" style="margin:24px 0 14px;padding:18px 0 18px 9px;background:#edf1ff;border-radius:12px;color:#293ec9;font:bold 40px/1.3 Arial,sans-serif;letter-spacing:9px;text-align:center">{{ $action }}</div>
                <p dir="{{ $direction }}" style="margin:0;color:#354777;font-size:15px;line-height:1.7">{{ $ar ? 'الرمز صالح لمدة 10 دقائق ولمرة واحدة.' : 'This one-time code expires in 10 minutes.' }}</p>
            @endif
            <p dir="{{ $direction }}" style="margin:26px 0 0;padding-top:20px;border-top:1px solid #e1e6f4;font-size:14px;color:#576681;line-height:1.8">
                @if ($invite)
                    {{ $ar ? 'لا تشارك رابط التفعيل. إذا لم تتوقّع هذه الدعوة، تجاهل الرسالة.' : 'Keep your activation link private. Ignore this email if you weren’t expecting an invitation.' }}
                @else
                    {{ $ar ? 'لا تشارك الرمز مع أحد، حتى مع فريق الدعم.' : 'Never share your code, even with our support team.' }}<br>
                    {{ $ar ? 'إذا لم تطلب هذا الرمز، يمكنك تجاهل الرسالة.' : 'If you didn’t request this code, you can ignore this email.' }}
                @endif
            </p>
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
