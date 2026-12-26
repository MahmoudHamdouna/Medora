<!doctype html>
<html lang="{{ $ar ? 'ar' : 'en' }}" dir="{{ $ar ? 'rtl' : 'ltr' }}">
<body style="margin:0;background:#f4f6ff;color:#121f43;font-family:Tahoma,Arial,sans-serif">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:32px 12px">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:540px;background:white;border-radius:20px;border-top:5px solid #3848dc">
<tr><td style="padding:32px;text-align:{{ $ar ? 'right' : 'left' }}">
    <div dir="ltr" style="color:#3848dc;font-weight:bold;font-size:25px">Medora</div>
    <h1 style="font-size:24px;line-height:1.55;margin:30px 0 12px">{{ $subject }}</h1>
    @if ($kind === 'verify')
        <p>{{ $ar ? 'أدخل هذا الرمز في صفحة تأكيد البريد خلال 10 دقائق.' : 'Enter this code on the verification page within 10 minutes.' }}</p>
        <div dir="ltr" style="font-size:32px;letter-spacing:7px;color:#293bc0;background:#eef1ff;padding:18px;text-align:center;border-radius:12px">{{ $action }}</div>
    @else
        <p style="line-height:1.75">{{ $kind === 'invite'
            ? ($ar ? 'أضافتك إدارة العيادة إلى فريقها. اختر كلمة مرور لتفعيل حسابك.' : 'Your clinic has added you to its team. Choose a password to activate your account.')
            : ($ar ? 'تلقّينا طلبًا لتغيير كلمة مرور حسابك في Medora.' : 'We received a request to change your Medora password.') }}</p>
        <p style="margin:28px 0"><a href="{{ $action }}" style="background:#3848dc;color:white;display:inline-block;padding:15px 28px;text-decoration:none;border-radius:28px">{{ $kind === 'invite' ? ($ar ? 'تفعيل حسابي' : 'Activate my account') : ($ar ? 'اختيار كلمة مرور جديدة' : 'Choose a new password') }}</a></p>
        <p>{{ $ar ? 'الرابط صالح لساعة واحدة ويُستخدم مرة واحدة.' : 'This one-time link expires in one hour.' }}</p>
    @endif
    <p style="color:#526184;line-height:1.7;font-size:14px;margin-top:28px;border-top:1px solid #dce2f7;padding-top:20px">{{ $ar ? 'لا تشارك هذه الرسالة مع أحد. إذا لم تتوقعها، تجاهلها.' : 'Keep this email private. If you did not expect it, you can ignore it.' }}</p>
</td></tr></table>
</td></tr></table>
</body></html>
