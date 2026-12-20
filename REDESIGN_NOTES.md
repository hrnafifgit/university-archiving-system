# «رِواق» 2.0 — ملاحظات إعادة تصميم واجهة نظام الأرشفة (جامعة إب)

## الاتجاه البصري
مساحة عمل هادئة كقاعة جامعية: خلفية ورقية دافئة، حبر زمرّدي عميق للهوية، ولمسات نحاسية ذهبية للتمييز فقط
(العنصر النشط، المؤشرات، الشارات). الخط يبقى Cairo المحلي، مع سلّم أحجام النظام كما هو.

## الرموز الأساسية (resources/css/app.css)
| الرمز | القيمة |
|---|---|
| --color-primary | #0e5638 |
| --color-primary-dark | #093d28 |
| --color-primary-light | #17804f |
| --color-primary-surface | #e7f3ec |
| --color-gold / gold-light | #b4842c / #dfb662 |
| --color-canvas | #f4f4ee |
| جديد: --color-paper / line / brass / mint | #fbfbf8 / #e6e6df / #8a6420 / #d9eee2 |
كل أسماء الرموز القديمة محفوظة، والزوايا والظلال أنعم قليلاً.

## ما تغيّر
- resources/css/theme.css: أعيدت كتابته كنظام مكوّنات كامل (أزرار بتدرّج، شريط جانبي عائم بنقش هندسي، شريط علوي زجاجي بمسار تنقّل، بطاقات بعمق متدرّج، نوافذ وتنبيهات، حالات فارغة، صفحات الدخول، حركة دخول متتابعة، احترام prefers-reduced-motion والطباعة).
- layouts/app + _subnav_header + _sidebar_nav: هيكل التطبيق، البحث الشامل كلوحة أوامر مع اختصار Ctrl K، شريط الحالة السفلي ومؤشر الاتصال اللحظي.
- components: button, modal, modal-footer, section-card, stat-card (أيقونة اختيارية)، empty-state, flash-messages, header-alerts, subnav-action.
- auth: login, register (خطوتان مرقّمتان)، two_factor، ولوحة الهوية.
- dashboard: بطاقة ترحيب، رؤوس لوحات بأيقونات، ألوان الرسوم البيانية بالهوية الجديدة.
- archive و master_data: لوحات الإحصاء، قائمة الجهات، الشجرة.
- JS: تعديل ألوان الرسوم فقط في dashboard.js و reports.js، وضبط خط Cairo لرسوم لوحة المؤشرات. لا تغيير في أي منطق.
- بدون تغيير: المتحكمات والخدمات والاختبار، وتقارير الطباعة الرسمية (decisions, contractors, contract_print, reports/index).

## ما حُفظ وكيف تم التحقق
- أداة مقارنة آلية بين النسخة الأصلية والجديدة لكل قالب: route() و url() و action و name و id و data-* و aria-controls
  وشروط الصلاحيات (@can و in_array و canCurrent و $can*/$is*) و nonce و onclick/onsubmit/onchange
  وتعليمات Blade (@if @foreach @php @include @yield @push @csrf @method @json) وكل تعابير {{ }}
  والأصناف غير التابعة لـ Tailwind (مثل sidebar-*, uas-*, archive-*, dashboard-*, hidden) والأصناف التي تستهدفها ملفات JS.
  النتيجة: صفر عناصر مفقودة.
- ترجمة جميع قوالب Blade الـ 29 بمترجم Blade الرسمي (illuminate/view) ثم php -l: لا أخطاء.
- node --check لكل ملفات JS المعدّلة: سليمة.
- npm run build (Vite 7 + Tailwind 4) في بيئة مطابقة: ينجح، مع التأكد من توليد كل الأصناف الجديدة.

## ما لم يمكن التحقق منه من هذه الحزمة
الحزمة جزئية؛ للبناء الكامل والفحص البصري داخل المشروع أرسل:
package.json و package-lock.json و vite.config.js، resources/js/app.js وبقية resources/js/modules،
resources/css/fontawesome.css، public/vendor/fonts/cairo/cairo.css، routes/web.php،
والقوالب الجزئية: archive/partials/_tabs_bar و _tree_content، reports/partials/*، dashboard/_balanced،
master_data/partials/_org_tree_list_content، وبقية components (university-logo, confirm-modal, document-viewer-modal, ai-assistant-widget).
