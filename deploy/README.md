# نشر Medora

هذا الإعداد مخصّص للعرض ببيانات وهمية فقط. تبقى بيانات العرض المحلية وحساباتها خارج صورة Docker. تنفّذ الحاوية الترقيات المعلّقة عند التشغيل بدون استدعاء seeders. استخدم قاعدة منفصلة لكل بيئة. لا تعتمد على ملفات الخدمة المجانية لحفظ المرفقات، وتذكّر أن ساعات التشغيل المجانية مشتركة بين خدمات مساحة العمل.

## اختبار محلي مع PostgreSQL مؤقّتة

شغّل Docker ثم نفّذ من جذر المشروع باستخدام PowerShell 7.

```powershell
$env:TEST_KEY_BASE64 = [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:TEST_REVISION = git rev-parse HEAD
$env:COMPOSE_FILE = 'deploy/compose.test.yml'
$env:COMPOSE_PROJECT_NAME = 'medora_release_test'
try {
    docker compose up --build --wait --wait-timeout 120
    if ($LASTEXITCODE) { throw 'Startup failed' }
    $server = docker compose port app 8080
    Invoke-RestMethod "http://$server/up"
} finally {
    docker compose down
    Remove-Item Env:TEST_KEY_BASE64, Env:TEST_REVISION, Env:COMPOSE_FILE, Env:COMPOSE_PROJECT_NAME
}
```

يتوقّع الفحص حالة `ok` ورقم النسخة الحالية في `revision`. قاعدة الاختبار مؤقتة وتُزال عند إيقاف الحاوية. يستخدم الاختبار اتصالًا محليًا معزولًا وتفرض صورة النشر SSL افتراضيًا.

## بيئة التجربة

1. افتح طلب دمج إلى `develop`. يفحص GitHub Actions التبعيات والبناء واختبارات Laravel والمتصفح ثم يشغّل صورة الإصدار مع PostgreSQL. راجع نتيجة الفحص قبل الدمج.
2. عند التأسيس، اربط Render بالمستودع واختر Blueprint من `render.yaml` في `develop`. راجع الخطة وتأكد أن فيها خدمة ويب مجانية واحدة في فرانكفورت. عطّل المزامنة التلقائية لتعديلات البنية وراجعها يدويًا عند تغيير الملف.
3. أدخل رابط PostgreSQL المباشر لقاعدة Neon التجريبية مع SSL في `DATABASE_URL` داخل Render. يولّد Render قيمة ثابتة لـ `MEDORA_KEY_BASE64`. يضيف سكربت التشغيل بادئة Laravel ويقرأ رابط الخدمة من `RENDER_EXTERNAL_URL`. حافظ على ثبات المفتاح ولا تضع الأسرار في المستودع أو سجل البناء.
4. بعد الإعداد الأول، ينتظر Render نجاح فحوصات `develop` عبر `checksPass` قبل نشر تغييرات التطبيق. افحص `/up` وقارن `revision` مع رقم الدمج على GitHub. جرّب الرئيسية و`/login` و`/admin/login` أيضًا. فحص الصحة وحده لا يختبر تسجيل الدخول.

## الإنتاج بإجراء يدوي

ملف Blueprint يخصّ التجربة وحدها. بعد قرار إطلاق مستقل، راجع الترحيلات والنسخ الاحتياطية وتكلفة الاستضافة ثم انقل الإصدار المختبر إلى `main`. يلزم وجود ملف سير العمل على الفرع الافتراضي لتشغيله يدويًا.

- عند الموافقة على أول إطلاق، أنشئ خدمة Docker مستقلة على `main` مع إيقاف النشر التلقائي، ومنفذ 8080 ومسار صحة `/up`. قد تبدأ أول عملية نشر عند إنشاء الخدمة.
- اضبط `APP_ENV=production` و`APP_DEBUG=false` و`SESSION_COOKIE=medora_prod_session` ومفتاح Laravel ثابتًا خاصًا بالإنتاج في `APP_KEY` ورابط قاعدة الإنتاج في `DATABASE_URL`. لا تشارك المفتاح أو قاعدة البيانات مع التجربة.
- في إعدادات GitHub Actions احفظ رابط نشر الخدمة ضمن السر `PRODUCTION_RENDER_HOOK`، واضبط متغيّر `PRODUCTION_URL` على رابط HTTPS دون شرطة نهائية. فعّل `PRODUCTION_ENABLED=true` فقط عندما يصبح النشر جاهزًا.
- من Actions اختر Medora ثم Run workflow على `main`. القيمة الافتراضية `CHECK` تشغّل الفحوصات فقط. اكتب `DEPLOY` للموافقة على نشر النسخة المختبرة. يتحقق سير العمل من رأس الفرع قبل النشر ومن تطابق النسخة في `/up` بعده. هذا إجراء يدوي من مشغّل سير العمل ويمكن إضافة مراجعة مستقلة حسب إعدادات المستودع.
- عند الفشل راجع سجل النشر قبل إعادة المحاولة. تأكد من توافق قاعدة البيانات مع أي إصدار سابق قبل الرجوع إليه، إذ لا يعكس الرجوع إلى صورة قديمة ترحيلات قاعدة البيانات.

راجع [مواصفات Render](https://render.com/docs/blueprint-spec) و[النشر بعد نجاح الاختبارات](https://render.com/docs/deploys) و[قيود الخطة المجانية](https://render.com/docs/free).
