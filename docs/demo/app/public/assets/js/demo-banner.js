// Demo only. A small "Demo" pill with a reset link, and friendlier role names on the sign-in page.
const css = document.createElement('link');
css.rel = 'stylesheet'; css.href = new URL('../css/demo-banner.css', import.meta.url).href;
document.head.append(css);

const pill = document.createElement('a');
pill.className = 'demo-pill';
pill.href = new URL('../../../?reset=1', import.meta.url).href;     // php/assets/js/ is three levels below the demo root
pill.title = 'Sample data, saved only in this browser. Click to reset the demo. · بيانات تجريبية تُحفظ في هذا المتصفح فقط. اضغط لإعادة ضبط العرض.';
pill.textContent = 'Demo · Reset · إعادة ضبط';
document.body.append(pill);

const roles = { admin: 'Super admin · مدير النظام', assets: 'IT assets · الأصول', finance: 'Finance · المالية', gm: 'General manager · المدير العام', employee: 'Employee · موظف' };
document.querySelectorAll('.dev-box button small').forEach(el => { el.textContent = roles[el.textContent.trim()] || el.textContent; });

// PIN page, account without a PIN: say how the demo gets one.
document.querySelectorAll('.pin-nopin.l-en').forEach(el => { el.textContent += ' Demo tip: sign in as Omar first and set the PIN in Admin > Users.'; });
document.querySelectorAll('.pin-nopin.l-ar').forEach(el => { el.textContent += ' تلميح للعرض: ادخل أولًا باسم عمر وحدد الرقم من الإدارة > المستخدمون.'; });
