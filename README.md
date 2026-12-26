<div dir="rtl">

# نظام إدارة الصيدليات متعدد الفروع

نظام ويب عربي لإدارة أكثر من صيدلية من تركيب واحد: نقطة بيع، مخزون بالدفعات وتواريخ الصلاحية، ديون، خزائن وورديات، وتقارير مالية. كل صيدلية ترى بياناتها فقط، وكل فرع يرى مخزونه ومبيعاته.

**التقنيات:** Laravel 10 · PHP 8.1+ · MySQL · Blade · Sanctum · spatie/laravel-permission · PWA

**الاختبارات:** 218 اختباراً آلياً (987 تحققاً)

![الصفحة الرئيسية](docs/screenshots/dashboard.png)

## عزل بيانات كل صيدلية

الصورة لحسابين في النظام نفسه: كل صاحب صيدلية يرى منتجاته فقط.

![صيدليتان، ولكل منهما منتجاتها](docs/screenshots/tenant-isolation.png)

- الفلترة تتم تلقائياً على مستوى الموديل عبر Global Scope ‏(`app/Traits/BelongsToTenant.php`)، فلا تعتمد على تذكّر شرط في كل استعلام.
- عند الحفظ يُربط السجل بصيدلية المستخدم وفرعه من الخادم، لا من بيانات النموذج.
- فتح سجل صيدلية أخرى عبر الرابط المباشر مرفوض، ويغطي ذلك `tests/Feature/TenancyIsolationTest.php`.

| المستخدم | ما يراه |
|---|---|
| مدير النظام | كل الصيدليات |
| صاحب صيدلية | كل فروع صيدليته |
| مدير فرع | فرعه فقط |
| كاشير | نقطة البيع وفواتير فرعه |

## نقطة البيع

![نقطة البيع](docs/screenshots/pos.png)

- بحث بالاسم أو الباركود، وبيع بالحبة أو الشريط أو العلبة.
- تنبيهات دوائية أثناء البيع، ومنع صرف الأدوية الخاضعة للرقابة بدون وصفة.
- تعمل بدون إنترنت، وتُرسل الفواتير عند عودة الاتصال.
- بيع نقدي أو آجل، وحوالات بنكية ومحافظ مع شاشة لمطابقتها.

## بقية الوحدات

- **المخزون:** دفعات وتواريخ صلاحية، جرد، نقل بين الفروع، إتلاف، واقتراح طلبية للأصناف الناقصة.
- **المشتريات:** فواتير شراء، مرتجعات للموردين، وسداد يوزَّع على أقدم الفواتير.
- **المالية:** خزائن، ورديات، مصروفات، دفتر ديون، قيود محاسبية، قائمة دخل وميزانية.
- **التقارير:** المبيعات، الأرباح، الموظفون، والأصناف الراكدة، مع تصدير CSV يفتح في Excel.
- **الإدارة:** أدوار وصلاحيات، سجل عمليات، سلة محذوفات، استيراد منتجات من Excel، ونسخ احتياطي.

![التحليلات](docs/screenshots/analytics.png)

## التشغيل محلياً

</div>

```bash
git clone https://github.com/Yousef-Douhan/erp-system.git
cd erp-system
composer install
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

<div dir="rtl">

أنشئ قاعدة بيانات باسم `erp_system`، واضبط بيانات الاتصال و`ADMIN_PASSWORD` في `.env`، ثم:

</div>

```bash
php artisan migrate --seed
php artisan db:seed --class=PharmacyProductsSeeder   # optional: 100 demo products
php artisan serve
```

<div dir="rtl">

إذا تركت `ADMIN_PASSWORD` فارغة، تُولَّد كلمة مرور عشوائية وتظهر مرة واحدة في الطرفية.

للاختبارات، أنشئ قاعدة فارغة باسم `erp_system_testing` ثم شغّل `php artisan test`.

خطوات النشر على السيرفر في [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

البيانات في الصور تجريبية.

</div>

---

## In English

An Arabic (RTL) pharmacy management system where one installation serves several pharmacies and their branches. Built with Laravel 10, MySQL and Blade.

- **Tenant isolation:** a model-level global scope limits every user to their own pharmacy and branch, covered by dedicated tests.
- **Point of sale:** barcode search, unit conversions, drug alerts, prescription checks, and offline sales that sync later.
- **Operations:** batches and expiry dates, stock counts and transfers, purchases, returns, shifts, customer and supplier ledgers, and financial reports.
- **Tests:** 218 automated tests.

## Author

Yousef Douhan, Laravel backend developer · [LinkedIn](https://www.linkedin.com/in/yousefdouhan) · [GitHub](https://github.com/Yousef-Douhan)
