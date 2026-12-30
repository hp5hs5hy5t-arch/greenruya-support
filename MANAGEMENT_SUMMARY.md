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

## Sign-in PIN / الرقم السري للدخول

**EN:** After choosing an account (or after Microsoft sign-in), each person types a 4-digit PIN that Omar sets for them in Admin > Users. Five wrong tries lock the account for 15 minutes, and a new PIN unlocks it. PINs are stored only as hashes and never appear in the activity log. Omar can switch the PIN step off in System > Security. In the live demo the PIN is only a light barrier, because the demo runs in the visitor's browser.

**AR:** بعد اختيار الحساب (أو بعد الدخول بحساب مايكروسوفت) يكتب كل شخص رقمًا سريًا من 4 أرقام يحدده له عمر من الإدارة > المستخدمون. خمس محاولات خاطئة تقفل الحساب 15 دقيقة، ورقم جديد يفتحه. تُخزن الأرقام كبصمة مشفرة فقط ولا تظهر في سجل النشاط. يستطيع عمر إيقاف الخطوة من النظام > الأمان. في العرض الحي الرقم حاجز بسيط فقط، لأن العرض يعمل داخل متصفح الزائر.

## Try it live / جرّبه مباشرة

**EN:** Open the live demo. No account, nothing to install. It is the real portal with sample data, running inside your browser, with one-click sign-in for each role (Omar, Farah, Ahmed, Saud, an employee). Use Chrome or Edge. The first visit takes about 30 seconds. Your changes stay in your own browser and nobody else sees them.

`https://hp5hs5hy5t-arch.github.io/greenruya-support/demo/`

A screenshot tour is at `https://hp5hs5hy5t-arch.github.io/greenruya-support/`. Developers can also open the code in GitHub Codespaces (see `DEMO.md`).

**AR:** افتح العرض المباشر من الرابط أعلاه. لا يحتاج حسابًا ولا تثبيتًا. هي البوابة الحقيقية ببيانات تجريبية داخل متصفحك، وتدخل بضغطة واحدة بدور عمر أو فرح أو أحمد أو سعود أو موظف. استخدم Chrome أو Edge. أول زيارة تستغرق نحو 30 ثانية. تبقى تغييراتك في متصفحك فقط ولا يراها أحد غيرك.
