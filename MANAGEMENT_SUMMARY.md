# Green Ruya Support portal: summary for management

**Purpose.** One portal (`support.greenruya.com`) for IT requests, tickets, devices, subscriptions and payments across the Green Ruya group.

## What it gives the company
- Sign in with the company Microsoft account. Each person sees their own company logo.
- Every purchase or subscription request is approved in order: Omar (super admin), Farah (IT assets), Ahmed (Finance). Omar can change the order per category.
- Finance view for Ahmed, Omar and Saud: payments due, yearly run rate, charts by provider, company and payment method, reminders, and reports by screen, Excel, print or email.
- Devices with photos, subscriptions (including bulk licences and costs shared between companies), payment methods (never full card numbers), invoices attached and emailed on payment.
- Omar's control panel: alerts, numbers, settings, a trash with restore, and a full activity log.
- Arabic and English, phone friendly.

## Safety
- Roles limit what each person can see or do. Saud reads everything except tickets.
- Files are checked by content and kept outside the public web folder.
- Nothing is erased at once: deletes go to a trash that only Omar controls.
- Secrets (database, mail login, Microsoft keys) live in `config.php` on the server and are not in this repository.

## Not yet verified
Real Microsoft sign-in, MySQL, real phones, and live email delivery were not tested. The first deployment should check these.

---

# ملخص للإدارة (بالعربية)

**الغرض.** بوابة واحدة (`support.greenruya.com`) لطلبات تقنية المعلومات والتذاكر والأجهزة والاشتراكات والمدفوعات في مجموعة جرين رؤيا.

## ما تقدمه للشركة
- الدخول بحساب مايكروسوفت للشركة، وتظهر لكل شخص شعار شركته.
- كل طلب شراء أو اشتراك يمر بالموافقات بالترتيب: عمر، ثم فرح (الأصول)، ثم أحمد (المالية). يستطيع عمر تغيير الترتيب لكل تصنيف.
- شاشة مالية لأحمد وعمر وسعود: الدفعات المستحقة، والتكلفة السنوية، ورسوم حسب المزوّد والشركة وطريقة الدفع، وتذكيرات، وتقارير بالشاشة أو إكسل أو الطباعة أو البريد.
- أجهزة بصور، واشتراكات (منها الرخص بالجملة والتكلفة المشتركة بين الشركات)، وطرق دفع (دون أرقام بطاقات كاملة)، وفواتير تُرفق وتُرسل بالبريد عند الدفع.
- لوحة تحكم لعمر: تنبيهات وأرقام وإعدادات وسلة محذوفات مع إمكانية الإرجاع، وسجل نشاط كامل.
- عربي وإنجليزي ويعمل على الجوال.

## الأمان
- الأدوار تحدد ما يراه كل شخص وما يفعله. سعود يقرأ كل شيء عدا التذاكر.
- الملفات تُفحص بمحتواها وتُحفظ خارج المجلد العام.
- لا شيء يُمحى فورًا: الحذف ينقل إلى سلة يتحكم بها عمر فقط.
- الأسرار (قاعدة البيانات ودخول البريد ومفاتيح مايكروسوفت) في `config.php` على الخادم، وليست في هذا المستودع.

## لم يُتحقق منه بعد
لم يُختبر الدخول الحقيقي بمايكروسوفت، ولا MySQL، ولا الهواتف الحقيقية، ولا إرسال البريد الفعلي. يجب فحصها عند أول تشغيل.

---

## Try it live / جرّبه مباشرة

**EN:** Click the badge in `README.md`, or open `DEMO.md`. It opens a working copy of the portal in GitHub Codespaces with sample data and one-click sign-in for each role (Omar, Farah, Ahmed, Saud, an employee). You need a free GitHub account. Nothing real is stored and no email is sent.

**AR:** افتح `DEMO.md` ثم اضغط على `Code` ثم `Codespaces` ثم `Create codespace on main`. بعد دقيقتين تفتح البوابة بتجربة كاملة وبيانات تجريبية، وتدخل بضغطة واحدة بدور عمر أو فرح أو أحمد أو سعود أو موظف. تحتاج حساب GitHub مجاني.
