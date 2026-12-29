<h1 align="center"><img src="public/favicon/mark.svg" width="34" height="34" alt=""> Medora</h1>

<p align="center" dir="rtl">
  منصة لإدارة العيادات وحجز المواعيد بالعربية والإنجليزية<br>
  <strong><a href="https://medora-care.onrender.com/">افتح الموقع</a></strong> ·
  <a href="#التشغيل-المحلي">التشغيل المحلي</a> ·
  <a href="docs/demo-ar.md">جولة في الحسابات</a> ·
  <a href="README.md" lang="en">English</a>
</p>

[![الصفحة الرئيسية بالعربية مع خيارات استكشاف التخصصات والحجز](docs/images/home-ar.jpg)](https://medora-care.onrender.com/)

<div dir="rtl">

يختار المريض أقرب موعد يناسبه، ويسجّل موظف الاستقبال وصوله إلى العيادة. بعد الزيارة ينشر الطبيب التقرير والوصفة، ويقرّر المريض في كل موعد إن كان يريد مشاركة بقية سجله الطبي مع الطبيب. تربط Medora هذه الخطوات بين فروع العيادة.

**عند زيارة [الموقع](https://medora-care.onrender.com/)** استخدم بريدًا تستقبل عليه رمز التفعيل واسمًا مستعارًا. تُحفظ بيانات الحساب والحجوزات، لذلك استخدم بيانات طبية وهمية فقط وتجنّب رفع أي وثائق حقيقية. تبقى المواعيد داخل المنصة ولا تُرسل إلى عيادة فعلية.

## زيارة واحدة من ثلاث زوايا

| المريض | موظف الاستقبال | الطبيب |
|:---:|:---:|:---:|
| ![حالة وصول المريض وآخر تقرير منشور](docs/images/patient.jpg) | ![جدول الاستقبال وحالات وصول المرضى](docs/images/reception.jpg) | ![جدول الطبيب وساعات العمل والإجازات](docs/images/doctor.jpg) |
| يتابع الموعد وتقاريره وإشعاراته. | يسجّل وصول المريض دون الاطلاع على الملاحظات الطبية. | يحدّد دوامه ويوثّق الزيارات. |

يدير مدير الفرع صلاحيات فريقه ويراجع سجل الإجراءات. يراجع مدير المنصة طلبات اعتماد الأطباء ويدير المؤسسات والفروع من لوحة Filament. يشرح [دليل الأدوار بالإنجليزية](docs/workflows.md) صلاحيات كل حساب.

## كيف تعمل المنصة؟

- **تعارض الحجوزات** يحسب [جدول الطبيب](app/Services/DoctorSchedule.php) الأوقات المتاحة حسب الدوام والإجازات والحجوزات. عند الحفظ يقفل [نموذج الموعد](app/Models/Appointment.php) سجل الطبيب مؤقتًا ويعيد التحقق من الوقت قبل تثبيت الحجز. [اختبارات الجدولة](tests/Feature/DoctorScheduleTest.php)
- **مشاركة السجل الطبي** تخصّ [الموافقة](app/Http/Controllers/ClinicalController.php) موعدًا واحدًا. يبدأ الوصول في وقت الموعد وينتهي عند سحب الموافقة أو تغيير الموعد أو إلغائه أو إكمال الزيارة، وبحد أقصى ٢٤ ساعة من بدايتها. [اختبارات السجل الطبي](tests/Feature/ClinicalRecordTest.php)
- **صلاحيات الفروع** تتحقق [شاشة الاستقبال](app/Http/Controllers/DeskController.php) من عضوية الموظف في الفرع المختار. يمكن للموظف نفسه أن يكون مديرًا في فرع وموظف استقبال في آخر. [اختبارات الصلاحيات](tests/Feature/ClinicDeskTest.php)

يعمل الخادم باستخدام Laravel 13 وPHP 8.4، وتستخدم لوحة الإدارة Filament 5. تربط Inertia 3 الخادم بواجهة Vue 3 وTypeScript، ويُبنى المشروع باستخدام Vite وTailwind CSS 4.

يعمل الموقع على Render داخل حاوية Docker، وتُحفظ البيانات في PostgreSQL على Neon. ترسل Brevo رموز التفعيل والاستعادة ودعوات الفريق. يستخدم التشغيل المحلي SQLite افتراضيًا.

## التشغيل المحلي

ابدأ بنسخة جديدة مع PHP 8.4 وإضافات Intl وZip وMbstring وPDO SQLite، وComposer 2 وNode.js 24 وnpm. تأكد أن متغيرات النظام لا تشير إلى قاعدة بيانات خارجية. إذا منع PowerShell تشغيل npm استخدم `npm.cmd` مكانه.

</div>

```sh
git clone https://github.com/MahmoudHamdouna/Medora.git
cd Medora
composer install --no-interaction --prefer-dist
php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
php artisan key:generate
php -r "if (!file_exists('database/database.sqlite')) touch('database/database.sqlite');"
php artisan migrate
npm ci
npm run build
php artisan db:seed
php artisan serve
```

<div dir="rtl">

افتح [تسجيل الدخول المحلي](http://127.0.0.1:8000/login). ينشئ أمر تعبئة البيانات ٤٥ حسابًا وهميًا و٤ عيادات و٢١٦ موعدًا. يطبع الأمر مسار ملف خاص داخل `storage/app/private` يبدأ اسمه بـ `medora-demo-` ويحتوي على كلمة مرور مختلفة لكل حساب. احتفظ بالملف محليًا ولا ترفعه إلى Git.

**جرّب تعديل موعد** من حساب المريض `patient@demo.medora.test`. احجز موعدًا، ثم افتح حساب الطبيب المقابل في جلسة متصفح منفصلة. غيّر وقت الزيارة من حساب المريض وحدّث جدول الطبيب لترى التغيير. راجع [دليل الحسابات والسيناريوهات](docs/demo-ar.md) لتجربة بقية الأدوار.

- إذا أردت قاعدة فارغة، استبدل أمر تعبئة البيانات بالأمر `php artisan medora:init-admin` لإنشاء أول مدير. تتضمن البيانات الوهمية حساب مدير بالفعل.
- أنشئ مفتاح التطبيق مرة واحدة فقط. تحتاج إلى المفتاح الأصلي لقراءة التقارير المشفّرة بعد استعادة النسخة الاحتياطية.
- لا تحتاج حسابات العرض المحلية إلى بريد خارجي. لاختبار التسجيل والاستعادة، شغّل خادم SMTP محليًا على `127.0.0.1:1025` واترك `BREVO_API_KEY` فارغًا. راجع [إعداد البريد](docs/account-mail-ar.md).
- لتحديث الواجهة أثناء التطوير، شغّل `npm run dev` في نافذة ثانية مع إبقاء خادم PHP قيد التشغيل.

## الاختبارات والنشر

| الأمر | ما الذي يفحصه؟ |
| --- | --- |
| `composer test` | اختبارات Laravel على قاعدة SQLite منفصلة في الذاكرة. |
| `npm run test:browser` | تسجيل الدخول والتنقل واتجاه اللغة وأبعاد الشاشات للأدوار الخمسة عبر Playwright. أوقف Vite ونفّذ `npm run build` أولًا. يستخدم الفحص Edge على ويندوز وChrome على الأنظمة الأخرى، ويمكن تحديد المتصفح عبر `BROWSER_PATH`. |
| `composer audit --locked` و`npm audit` | التنبيهات الأمنية المتعلقة بالحزم. |

تبني [GitHub Actions](.github/workflows/medora.yml) الواجهة وتشغّل الاختبارات وتفحص حاوية Docker مع قاعدة PostgreSQL مؤقتة. يتحدّث موقع الاختبار بعد نجاح فحوصات `develop`، ويُنشر الموقع العام يدويًا من `main`. تعرض [صفحة الحالة](https://medora-care.onrender.com/up) معرّف الإصدار المنشور.

[دليل النشر](deploy/README.md) · [مصادر الصور والخطوط](docs/visual-assets.md) · [فحوصات المتصفح](tests/browser/smoke.mjs) · [اختبارات التطبيق](tests/Feature) · [محمود حمدونة](https://github.com/MahmoudHamdouna)

</div>
