# نظام إدارة وأرشفة كوادر جامعة إب (UAS)

منظومة متكاملة لإدارة ملفات الكادر الجامعي (الأكاديمي، الإداري، المزدوج، والمتعاقدين)، والأرشفة الإلكترونية للوثائق، والقرارات الإدارية، ومسارات الاعتماد، والتقارير الإحصائية، مع واجهة تكامل برمجي REST API v1.

## المتطلبات الأساسية
- PHP 8.3 أو أعلى (مع إضافات `pdo_pgsql`, `pgsql`, `zip`, `mbstring`, `fileinfo`, `openssl`)
- Composer 2.x
- PostgreSQL 15+ (مع تفعيل إضافة `pg_trgm` للبحث العربي)
- Node.js 20+ و NPM (لبناء أصول Vite محلياً دون الحاجة للإنترنت)

## خطوات التثبيت والتشغيل
```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
npm install
npm run build
```

## المهام المجدولة والصيانة
- `php artisan uas:alerts-scan` — فحص التنبيهات التشغيلية (كل ساعة)
- `php artisan uas:backup --keep=14` — نسخ احتياطي دوري لقاعدة البيانات والملفات (يومياً 02:00)
- `php artisan uas:verify-archive` — التحقق من سلامة وبصمات ملفات الأرشيف (يومياً 03:00)

## قائمة التحقق قبل التسليم للإنتاج
1. تعيين `APP_ENV=production` و`APP_DEBUG=false` في ملف `.env` (يعطّل تلقائياً مسار الدخول السريع ويخفي تفاصيل الأخطاء).
2. ضبط الجلسات والشبكة خلف البروكسي العكسي في `.env`:
   - `SESSION_ENCRYPT=true` و`SESSION_SECURE_COOKIE=true` و`SESSION_HTTP_ONLY=true`
   - `TRUSTED_PROXIES=<proxy-ip-or-cidr>` (مثل `127.0.0.1`) لعدم قبول ترويسات `X-Forwarded-*` إلا من البروكسي الموثوق فقط.
3. تأمين الحساب الإداري والبذور قبل `php artisan db:seed --force`:
   - تعيين كلمة مرور قوية في `UAS_ADMIN_DEFAULT_PASSWORD` قبل تشغيل `SystemAuthSeeder` (وتغيير كلمة مرور `admin` فوراً إن كان قد أُنشئ مسبقاً).
   - عدم تشغيل `UasDemoDatasetSeeder` في بيئة الإنتاج (محظور تلقائياً عند `APP_ENV=production`).
4. التحقق من تشغيل المهام المجدولة وتدوير الملفات المؤقتة وحفظ نسخة احتياطية من `APP_KEY` في مخزن أسرار آمن (بما يدعم `APP_PREVIOUS_KEYS` عند تدوير المفاتيح لتجنب فقدان فك تشفير الملفات وبيانات PII).
5. تشغيل الأوامر:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
6. التحقق من تشغيل حزمة الاختبارات كاملة:
   ```bash
   php artisan test
   ```
